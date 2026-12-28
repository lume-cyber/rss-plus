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
CONFIG = 'sha256:b9ffef2818f9c314308808f2695370fb007a3ead2be922be3020643fdb75659a'
PILOT = 'ae57e551031af66e1379e164e2f2dd150f7516b5270747e478eee6a582cffa5f'
WORKLOAD = 'c396c2a5b9c93cad5f62455c933656ca5af541256b90af350d3dd33b93e3c0dd'
ARCHIVE = 'adfc99140d07797918723acb2c3e1489dc32bdedf6d6fc5c66bf01e29f659fbe'
MANIFEST = 'sha256:2722bea53b0592a78e534d16b5b4148f0a6e3c964319998fd67681b48824b3fb'
OCI = 'application/vnd.oci.image.'
REVISION = 'org.opencontainers.image.revision'
SOCKET = Path('/run/docker.sock')
USER = 65534
ACK = ['--run-100', '--accept-no-container-memory-limit', '--accept-no-power-telemetry']
ENV = {'PATH': '/usr/bin:/bin', 'HOME': '/nonexistent', 'LC_ALL': 'C'}
DOCKER = ['/usr/bin/docker', '--host', 'unix://'+str(SOCKET)]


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
    # Keep the approved guard and image. Only the measured script changes.
    workload = trusted(stage/'workload.php', 65536)
    require(hashlib.sha256(workload).hexdigest() == WORKLOAD, 'Wrong Phase 6D workload')
    files['workload.php'] = workload
    return files


def sha(data):
    return 'sha256:'+hashlib.sha256(data).hexdigest()


def blob(value):
    return 'blobs/'+value.replace(':','/')


def descriptor(desc, digest, size, kind):
    require(isinstance(desc,dict) and desc.get('digest')==digest and desc.get('size')==size
            and desc.get('mediaType')==OCI+kind, 'Invalid '+kind+' descriptor')


def checked_config(config):
    # Docker 29 omits empty image Config fields. Older APIs can report null.
    require(isinstance(config, dict), 'Missing or malformed Config')
    volumes = config.get('Volumes')
    require(volumes is None or (isinstance(volumes, dict) and not volumes),
            'Declared volumes or malformed Config.Volumes')
    labels = config.get('Labels')
    require(isinstance(labels, dict) and labels.get(REVISION)==RC,
            'Missing or incorrect revision')
    return config


def verify_archive(stage):
    data = trusted(stage/'rssplus-6dc7807-arm64.tar.gz', 61000000)
    require(hashlib.sha256(data).hexdigest()==ARCHIVE, 'Wrong image archive')
    # Stream the approved tar without extracting paths or holding layers in memory.
    documents = {'index.json','manifest.json',blob(CONFIG),blob(MANIFEST)}
    docs, sizes = {}, {}
    with tarfile.open(fileobj=io.BytesIO(data), mode='r|gz') as tar:
        for member in tar:
            if member.isdir():
                continue
            name = member.name
            require(member.isfile() and name not in sizes, 'Invalid archive member')
            sizes[name] = member.size
            stream = tar.extractfile(member)
            if name in documents:
                require(member.size < 65536, 'Oversized metadata')
                raw = stream.read()
                docs[name] = json.loads(raw)
                got = sha(raw)
            elif name.startswith('blobs/'):
                h = hashlib.sha256()
                for block in iter(lambda:stream.read(1024*1024),b''):
                    h.update(block)
                got = 'sha256:'+h.hexdigest()
            if name.startswith('blobs/'):
                require(name==blob(got), 'Content digest mismatch')
    index = docs['index.json']
    require(index['schemaVersion']==2 and index['mediaType']==OCI+'index.v1+json'
            and len(index['manifests'])==1, 'Unexpected index')
    entry = index['manifests'][0]
    descriptor(entry,MANIFEST,sizes[blob(MANIFEST)],'manifest.v1+json')
    manifest = docs[blob(MANIFEST)]
    require(manifest['schemaVersion']==2 and manifest['mediaType']==entry['mediaType'],
            'Wrong OCI manifest')
    descriptor(manifest['config'],CONFIG,sizes[blob(CONFIG)],'config.v1+json')
    image = docs[blob(CONFIG)]
    checked_config(image.get('config'))
    require(image['os']=='linux' and image['architecture']=='arm64', 'Incorrect archive platform')
    diffs = image['rootfs']['diff_ids']
    require(image['rootfs']['type']=='layers' and len(diffs)==len(manifest['layers'])==17,
            'Unexpected layer count')
    # These 17 descriptors are uncompressed tar. Never equate compressed digests with DiffIDs.
    for layer,diff in zip(manifest['layers'],diffs):
        descriptor(layer,diff,sizes[blob(diff)],'layer.v1.tar')
    legacy, = docs['manifest.json']
    require(legacy['Config']==blob(CONFIG) and legacy['Layers']==list(map(blob,diffs)),
            'Docker and OCI records disagree')
    return tuple(diffs), entry['size']


def docker(*args):
    return subprocess.check_output(DOCKER+list(args), env=ENV, stdin=subprocess.DEVNULL,
                                   text=True, timeout=8).strip()


def classify(driver, status):
    require(isinstance(status,list) and all(isinstance(r,list) and len(r)==2 for r in status),
            'Malformed store metadata')
    markers = [v for k,v in status if k=='driver-type']
    if driver=='overlayfs' and markers==['io.containerd.snapshotter.v1']:
        return 'containerd'
    if driver=='overlay2' and not markers and any(k=='Backing Filesystem' for k,v in status):
        return 'classic'
    raise RuntimeError('Unsupported or ambiguous Docker storage backend')


def backend():
    data = docker('info','--format','[{{json .Driver}},{{json .DriverStatus}}]')
    return classify(*json.loads(data))


def identity(store):
    require(store in ('classic','containerd'), 'Unknown image store')
    return CONFIG if store=='classic' else MANIFEST


def live_descriptor(desc,store,proof):
    if store=='containerd' or desc is not None:
        descriptor(desc,MANIFEST,proof[1],'manifest.v1+json')


def verify_image(meta,store,proof):
    require(isinstance(meta,dict), 'Malformed image inspection')
    checked_config(meta.get('Config'))
    require(meta.get('Id')==identity(store) and meta.get('Os')=='linux'
            and meta.get('Architecture')=='arm64', 'Unapproved image')
    live_descriptor(meta.get('Descriptor'),store,proof)
    rootfs = meta.get('RootFS')
    require(isinstance(rootfs,dict) and rootfs.get('Type')=='layers'
            and rootfs.get('Layers')==list(proof[0]), 'Live layer identities do not match archive')


def inspect_image(ref,store,proof):
    require(ref==identity(store), 'Image reference mismatch')
    meta, = json.loads(docker('image','inspect',ref))
    verify_image(meta,store,proof)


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
        for name in ('guard.php','workload.php','mode'):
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


def create(token, mounts, store):
    options = ['--name', token, '--label', 'rssplus.admin-pilot='+token, '--pull=never',
               '--user', f'{USER}:{USER}', '--network=none', '--read-only', '--no-healthcheck',
               '--tmpfs', '/tmp:rw,nosuid,nodev,noexec,size=16m', '--restart=no',
               '--cap-drop=ALL', '--security-opt=no-new-privileges', '--cgroupns=private',
               '--cpus=1', '--cpu-shares=128', '--pids-limit=8', '--log-driver=none',
               '--entrypoint', 'php85']
    for src,dst,rw in sorted(mounts):
        options += ['--mount', f'type=bind,src={src},dst={dst},bind-recursive=disabled'
                    + ('' if rw else ',readonly')]
    cid = docker('create',*options,identity(store),'-d','memory_limit=32M','/pilot/guard.php')
    require(re.fullmatch('[0-9a-f]{64}',cid), 'Container creation failed')
    return cid


def validate(meta, cid, token, mounts, store, proof):
    require(isinstance(meta,dict), 'Malformed container inspection')
    h = meta.get('HostConfig')
    c = checked_config(meta.get('Config'))
    require(isinstance(h,dict), 'Missing or malformed HostConfig')
    # Only optional empty collections default to no requests. A wrong type
    # (even a falsey value) is not proof that an isolation control is set.
    for field in ('CapAdd','Devices','DeviceRequests','VolumesFrom','GroupAdd',
                  'Binds','DeviceCgroupRules'):
        value = h.get(field)
        require(value is None or (isinstance(value,list) and not value), 'Unexpected '+field)
    ports = h.get('PortBindings')
    require(ports is None or (isinstance(ports,dict) and not ports), 'Unexpected PortBindings')
    state, restart = meta.get('State'), h.get('RestartPolicy')
    require(meta.get('Id')==cid and meta.get('Name')=='/'+token and meta.get('Image')==identity(store)
            and isinstance(state,dict) and state.get('Status')=='created' and meta.get('Platform')=='linux'
            and c.get('Image')==identity(store) and c['Labels'].get('rssplus.admin-pilot')==token
            and c.get('User')==f'{USER}:{USER}' and meta.get('Path')=='php85'
            and meta.get('Args')==['-d','memory_limit=32M','/pilot/guard.php']
            and h.get('NetworkMode')=='none' and h.get('PublishAllPorts') is False
            and h.get('PidMode')=='' and h.get('IpcMode') in ('private','none') and h.get('UTSMode')==''
            and h.get('CgroupnsMode')=='private' and h.get('Privileged') is False
            and h.get('ReadonlyRootfs') is True and h.get('PidsLimit')==8
            and h.get('NanoCpus')==1000000000 and h.get('CpuShares')==128
            and h.get('CapDrop')==['ALL'] and h.get('SecurityOpt')==['no-new-privileges']
            and isinstance(restart,dict) and restart.get('Name')=='no', 'Isolation mismatch')
    live_descriptor(meta.get('ImageManifestDescriptor'),store,proof)
    entries = meta.get('Mounts')
    require(isinstance(entries,list), 'Missing mount evidence')
    binds = []
    for m in entries:
        require(isinstance(m,dict), 'Malformed mount')
        if m.get('Type')=='tmpfs' and m.get('Destination')=='/tmp':
            continue
        require(m.get('Type')=='bind' and isinstance(m.get('Source'),str)
                and isinstance(m.get('Destination'),str) and isinstance(m.get('RW'),bool),
                'Unexpected volume')
        binds.append((m['Source'],m['Destination'],m['RW']))
    require(len(binds)==4 and set(binds)==mounts, 'Unexpected bind mounts')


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


def run(stage, files, store, proof):
    folder = Path(tempfile.mkdtemp(prefix='rssplus-admin-', dir=stage))
    token = folder.name
    print('Private trial',folder,flush=True)
    mounts = prepare(folder, files)
    cid = create(token,mounts,store)
    waiter = None
    try:
        # Inspect the image actually bound to the stopped container. Never use a tag.
        require(backend()==store and verify_archive(stage)==proof, 'Store or archive changed')
        meta, = json.loads(docker('inspect','--type=container',cid))
        validate(meta,cid,token,mounts,store,proof)
        inspect_image(meta['Image'],store,proof)
        print('Verified stopped container and 17 ordered layers',store,meta['Image'],flush=True)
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
    require(report['sqlite_settings']==dict(journal=files['mode'].decode('ascii'),sync=2)
            and report['backup']['integrity']=='ok' and report['backup']['jobs']==0
            and report['backup']['restored'] and report['backup']['restored_mode']=='delete'
            and report['recovery']['interrupted_rolled_back'] and report['recovery']['acknowledged_survived']
            and report['recovery']['revision']==225, 'Journal qualification failed')
    print('Verified journal, recovery and restored backup',report['sqlite_settings'],flush=True)
    report.update(image=identity(store), backend=store, candidate=RC, hard_memory_limit=False, power_telemetry=False,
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
    trial = args[:-1]==ACK and args[-1] in ('delete','wal')
    require(args in (['--verify-bundle'], ['--check-only']) or trial, 'Explicit approval flags required')
    files = bundle(stage)
    proof = verify_archive(stage)
    print('Verified archives',RC,CONFIG,MANIFEST,flush=True)
    if args==['--verify-bundle']:
        return
    board()
    for field in ('cgroup.controllers','cgroup.subtree_control'):
        require({'cpu','pids'} <= set((Path('/sys/fs/cgroup')/field).read_text().split()), 'Controllers')
    sock = SOCKET.lstat()
    require(stat.S_ISSOCK(sock.st_mode) and sock.st_uid==0 and not sock.st_mode & 0o002,'Local socket')
    store = backend()
    inspect_image(identity(store),store,proof)
    print('Verified loaded image',store,identity(store))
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
        files['mode']=args[-1].encode('ascii')
        run(stage,files,store,proof)
    finally:
        os.close(fd)


if __name__=='__main__':
    main(sys.argv[1:])
