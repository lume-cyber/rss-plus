"""Manual one-shot administrator driver. No imports from the staged package."""
import fcntl
import hashlib
import io
import json
import os
from pathlib import Path
import platform
import re
import shutil
import signal
import stat
import subprocess
import sys
import tarfile
import tempfile
import time

RC = '6dc7807a43734482a3cbe62b63d0e1fde1373e0d'
IMAGE = 'sha256:b9ffef2818f9c314308808f2695370fb007a3ead2be922be3020643fdb75659a'
PILOT = 'ae57e551031af66e1379e164e2f2dd150f7516b5270747e478eee6a582cffa5f'
ARCHIVE = 'adfc99140d07797918723acb2c3e1489dc32bdedf6d6fc5c66bf01e29f659fbe'
USER = 65534
ACK = ['--run-100', '--accept-no-container-memory-limit', '--accept-no-power-telemetry']
ENV = {'PATH': '/usr/bin:/bin', 'HOME': '/nonexistent', 'LC_ALL': 'C'}
DOCKER = ['/usr/bin/docker', '--host', 'unix:///run/docker.sock']


def require(condition, why):
    if not condition:
        raise RuntimeError(why)


def stage_check(stage):
    require(os.getuid() == os.geteuid() == os.getgid() == os.getegid() == 0,
            'Administrator shell required')
    require(sys.flags.isolated and sys.flags.no_site and sys.dont_write_bytecode,
            'Use /usr/bin/python3 -I -S -B')
    require(re.fullmatch(r'/root/rssplus-pilot-6dc7807\.[A-Za-z0-9]{6}', str(stage))
            and stage == stage.resolve() and Path(__file__) == stage/'admin.py', 'Invalid stage')
    for path in (Path('/root'), stage):
        st = path.lstat()
        require(stat.S_ISDIR(st.st_mode) and st.st_uid == st.st_gid == 0
                and not st.st_mode & 0o022, 'Untrusted parent')
    require(stat.S_IMODE(stage.stat().st_mode) == 0o700, 'Stage must be 0700')
    trusted(stage/'admin.py', 65536)


def trusted(path, limit):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, 'rb') as file:
        st = os.fstat(fd)
        require(stat.S_ISREG(st.st_mode) and st.st_uid == st.st_gid == 0
                and stat.S_IMODE(st.st_mode) == 0o600 and st.st_nlink == 1
                and 0 < st.st_size <= limit, 'Unsafe input '+path.name)
        return file.read(limit+1)


def bundle(stage):
    raw = trusted(stage/'pilot.tar', 1024**2)
    require(hashlib.sha256(raw).hexdigest() == PILOT, 'Wrong pilot archive')
    with tarfile.open(fileobj=io.BytesIO(raw), mode='r:') as tar:
        files = {}
        for name in ('guard.php', 'workload.php'):
            item = tar.getmember('pilot-6dc7807/'+name)
            require(item.isfile() and item.size < 65536, 'Invalid pilot file')
            files[name] = tar.extractfile(item).read()
    return files


def verify_archive(stage):
    data = trusted(stage/'rssplus-6dc7807-arm64.tar.gz', 61000000)
    require(hashlib.sha256(data).hexdigest() == ARCHIVE, 'Wrong image archive')
    with tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as tar:
        entry, = json.load(tar.extractfile('manifest.json'))
        config = tar.extractfile(entry['Config']).read()
        require('sha256:'+hashlib.sha256(config).hexdigest() == IMAGE, 'Wrong image config')
        obj = json.loads(config)
        require(obj['architecture']=='arm64' and obj['os']=='linux'
                and obj['config']['Labels']['org.opencontainers.image.revision']==RC,
                'Incorrect archive platform or source')


def docker(*args):
    return subprocess.check_output(DOCKER+list(args), env=ENV, stdin=subprocess.DEVNULL,
                                   text=True, timeout=8).strip()


def verify_image(meta):
    require(meta['Id']==IMAGE and meta['Os']=='linux' and meta['Architecture']=='arm64'
            and (meta['Config'].get('Labels') or {}).get('org.opencontainers.image.revision')==RC
            and not meta['Config']['Volumes'], 'Unapproved image')


def board():
    require(platform.machine()=='aarch64' and Path('/boot/dietpi').is_dir()
            and Path('/proc/device-tree/model').read_text().startswith('Raspberry Pi 4 Model B'),
            'Expected DietPi ARM64 Pi 4')


def counters():
    ticks = list(map(int, Path('/proc/stat').read_text().splitlines()[0].split()[1:9]))
    require(len(ticks)==8, 'CPU sensor')
    return sum(ticks), ticks[3]


def system_readings():
    mem = {x.split(':')[0]: int(x.split()[1]) for x in Path('/proc/meminfo').read_text().splitlines()}
    require(6900000 <= mem['MemTotal'] <= 8700000, 'Expected 8 GB')
    temp = int(Path('/sys/class/thermal/thermal_zone0/temp').read_text())/1000
    return mem['MemAvailable'], temp, os.getloadavg()[0]


def observe(previous, initial=False):
    now = counters()
    require(now[0] > previous[0], 'CPU sample failed')
    cpu = 100*(1-(now[1]-previous[1])/(now[0]-previous[0]))
    available, temp, load = system_readings()
    free = shutil.disk_usage('.').free
    require(available >= (5 if initial else 4)*1024**2, 'Memory guard')
    require(0 <= cpu < (50 if initial else 75), 'CPU guard')
    require(0 < temp < (65 if initial else 70), 'Temperature guard')
    require(0 <= load < (1.5 if initial else 2.5), 'Load guard')
    require(free >= 4*1024**3, 'Disk guard')
    return now, dict(epoch=time.time(), cpu=cpu, available_kib=available, celsius=temp,
                     load=load, free_bytes=free)


def prepare(folder, files):
    # Only these two new, empty directories belong to the container user.
    for name in ('trace','storage'):
        path = folder/name
        path.mkdir(mode=0o700)
        os.chown(path, USER, USER, follow_symlinks=False)
    # Readable through read-only mounts. Ancestors remain private to root.
    old = os.umask(0o022)
    try:
        for name in ('code','pulse'):
            (folder/name).mkdir(mode=0o755)
        for name in ('guard.php','workload.php'):
            with (folder/'code'/name).open('xb') as file:
                file.write(files[name])
    finally:
        os.umask(old)
    return {(str(folder/src), dst, writable) for src,dst,writable in (
        ('storage','/app/storage',True), ('trace','/trace',True),
        ('pulse','/pulse',False), ('code','/pilot',False))}


def pulse(folder):
    old = os.umask(0o022)
    try:
        path = folder/'pulse/next'
        with path.open('x') as file:
            file.write(str(time.monotonic_ns()))
        path.replace(folder/'pulse/tick')
    finally:
        os.umask(old)


def create(token, mounts):
    options = ['--name', token, '--label', 'rssplus.admin-pilot='+token, '--pull=never',
               '--user', f'{USER}:{USER}', '--network=none', '--read-only', '--no-healthcheck',
               '--tmpfs', '/tmp:rw,nosuid,nodev,noexec,size=16m', '--restart=no',
               '--cap-drop=ALL', '--security-opt=no-new-privileges', '--cgroupns=private',
               '--cpus=1', '--cpu-shares=128', '--pids-limit=8', '--log-driver=none',
               '--entrypoint', 'php85']
    for src,dst,rw in sorted(mounts):
        options += ['--mount', f'type=bind,src={src},dst={dst},bind-recursive=disabled'
                    + ('' if rw else ',readonly')]
    cid = docker('create',*options,IMAGE,'-d','memory_limit=32M','/pilot/guard.php')
    require(re.fullmatch('[0-9a-f]{64}',cid), 'Container creation failed')
    return cid


def validate(meta, cid, token, mounts):
    h,c = meta['HostConfig'],meta['Config']
    require(meta['Id']==cid and meta['Name']=='/'+token and meta['Image']==IMAGE
            and c['Labels']['rssplus.admin-pilot']==token and c['User']==f'{USER}:{USER}'
            and meta['Path']=='php85' and meta['Args']==['-d','memory_limit=32M','/pilot/guard.php']
            and h['NetworkMode']=='none' and not h['PortBindings'] and not h['PublishAllPorts']
            and not h['PidMode'] and h['IpcMode'] in ('private','none') and not h['UTSMode']
            and h['CgroupnsMode']=='private' and not h['Privileged'] and h['ReadonlyRootfs']
            and h['PidsLimit']==8 and h['NanoCpus']==1000000000 and h['CpuShares']==128
            and not h['CapAdd'] and 'ALL' in h['CapDrop'] and 'no-new-privileges' in h['SecurityOpt']
            and not h['Devices'] and not h['DeviceRequests'] and not h['VolumesFrom']
            and not h['GroupAdd'] and h['RestartPolicy']['Name']=='no', 'Isolation mismatch')
    binds = {(m['Source'],m['Destination'],m['RW']) for m in meta['Mounts'] if m['Type']=='bind'}
    require(binds==mounts and len(binds)==4 and all(m['Type']=='bind' or
            (m['Type']=='tmpfs' and m['Destination']=='/tmp') for m in meta['Mounts']),
            'Unexpected volume')


def read_output(path, limit):
    # Container output is untrusted. Parent is a fixed mountpoint in a private run.
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, 'rb') as file:
        st = os.fstat(fd)
        require(stat.S_ISREG(st.st_mode) and st.st_uid==USER and st.st_nlink==1
                and 0 < st.st_size <= limit, 'Unsafe output')
        return file.read(limit+1)


def supervise(folder, cid, previous, waiter, deadline):
    trace = folder/'trace/guard.jsonl'
    last = time.monotonic()
    size = 0
    seen = 0
    with (folder/'host.jsonl').open('x') as log:
        while waiter.poll() is None:
            now = time.monotonic()
            require(now < deadline,'Deadline')
            previous,record = observe(previous)
            print(json.dumps(record), file=log, flush=True)
            try:
                st = trace.lstat()
            except FileNotFoundError:
                st = None
            if st:
                require(stat.S_ISREG(st.st_mode) and st.st_uid==USER and st.st_nlink==1
                        and size <= st.st_size <= 2097152, 'Unsafe trace')
                if st.st_size > size:
                    size,last = st.st_size,now
            require(now-last < 4,'Lost guard heartbeat')
            if seen < 3:
                rows = docker('top',cid,'-eo','uid,gid,pid,comm').splitlines()[1:]
                require(rows and all(line.split()[:2]==[str(USER),str(USER)] for line in rows),
                        'Unexpected process identity')
                seen = max(seen,len(rows))
            pulse(folder)
            time.sleep(.5)
    status = waiter.stdout.read().strip()
    require(waiter.returncode==0 and status=='0' and seen>=3,'Incomplete worker, exit '+status)
    print('Observed non-root guard, client and server', USER)


def run(stage, files):
    folder = Path(tempfile.mkdtemp(prefix='rssplus-admin-', dir=stage))
    token = folder.name
    print('Private trial',folder,flush=True)
    mounts = prepare(folder, files)
    cid = create(token,mounts)
    waiter = None
    try:
        validate(json.loads(docker('inspect','--type=container',cid))[0],cid,token,mounts)
        previous = counters()
        time.sleep(.5)
        previous,record = observe(previous,True)
        print('Starting',cid,record,flush=True)
        pulse(folder)
        deadline = time.monotonic()+600
        docker('start',cid)
        waiter = subprocess.Popen(DOCKER+['wait',cid], env=ENV, stdin=subprocess.DEVNULL,
                                  stdout=subprocess.PIPE,text=True)
        time.sleep(.5)
        supervise(folder,cid,previous,waiter,deadline)
    finally:
        for sig in (signal.SIGHUP,signal.SIGTERM,signal.SIGINT):
            signal.signal(sig,signal.SIG_IGN)
        try:
            require(docker('rm','-f',cid)==cid,'Check cleanup of '+token)
            print('Removed',cid)
        finally:
            if waiter and waiter.poll() is None:
                waiter.kill()
                waiter.wait()
    report = json.loads(read_output(folder/'storage/result.json',1048576))
    rows = read_output(folder/'trace/guard.jsonl',2097152).splitlines()
    require(report['complete'] is True and report['feeds']==100 and rows,'Incomplete run')
    report.update(image=IMAGE, candidate=RC, hard_memory_limit=False, power_telemetry=False,
                  peak_sampled_rss_kib=max(json.loads(row)['rss_kib'] for row in rows))
    with (folder/'summary.json').open('x') as file:
        json.dump(report,file,indent=2)
    print('Completed',report['feeds'],report['peak_sampled_rss_kib'],report['p95_targets'])


def stop(sig, frame):
    raise SystemExit(128+sig)


def main(args):
    os.umask(0o077)
    stage = Path.cwd()
    stage_check(stage)
    require(args in (['--verify-bundle'], ['--check-only'], ACK), 'Explicit approval flags required')
    files = bundle(stage)
    verify_archive(stage)
    print('Verified archives',RC,IMAGE,flush=True)
    if args==['--verify-bundle']:
        return
    board()
    for field in ('cgroup.controllers','cgroup.subtree_control'):
        require({'cpu','pids'} <= set((Path('/sys/fs/cgroup')/field).read_text().split()), 'Controllers')
    sock = Path('/run/docker.sock').lstat()
    require(stat.S_ISSOCK(sock.st_mode) and sock.st_uid==0 and not sock.st_mode & 0o002,'Local socket')
    verify_image(json.loads(docker('image','inspect',IMAGE))[0])
    before = counters()
    time.sleep(.5)
    print('Preflight',observe(before,True)[1])
    if args==['--check-only']:
        return
    for sig in (signal.SIGHUP,signal.SIGTERM,signal.SIGINT):
        signal.signal(sig,stop)
    # Serialize across all pilot stages without creating a shared writable lock file.
    fd = os.open('/root',os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX | fcntl.LOCK_NB)
        run(stage,files)
    finally:
        os.close(fd)


if __name__=='__main__':
    main(sys.argv[1:])
