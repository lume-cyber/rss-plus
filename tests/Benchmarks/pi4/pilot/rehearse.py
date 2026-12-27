"""Native GitHub-hosted ARM64 rehearsal. No Pi environment or credentials."""
import json
import os
from pathlib import Path
import platform
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time

import pilot
from pilot import docker, require


def sample(previous):
    # Hosted VM. No board temperature or firmware readings available.
    current = pilot.counters()
    busy = 100*(1-(current[1]-previous[1])/(current[0]-previous[0]))
    available = int(Path('/proc/meminfo').read_text().split('MemAvailable:')[1].split()[0])
    require(available > 4*1024**2, "Low runner memory")
    return current, dict(epoch=time.time(), cpu=busy, available=available)


def read_database(folder):
    db = folder/'storage/database/database.sqlite'
    with sqlite3.connect(db.as_uri()+'?mode=ro', uri=True) as con:
        require(con.execute('PRAGMA integrity_check').fetchall() == [('ok',)], 'Integrity')
        require(not con.execute('PRAGMA foreign_key_check').fetchall(), 'Foreign keys')
        expected = dict(feeds=100, posts=10000, reader_reads=10000, reader_saves=200,
                        reader_folders=4, post_content=1000, jobs=0)
        for table, count in expected.items():
            require(con.execute(f'SELECT count(*) FROM {table}').fetchone()[0] == count, table)
    return dict(integrity='ok', foreign_key_errors=0, bytes=db.stat().st_size, **expected)


def ready(folder, waiter):
    end = time.monotonic()+10
    while not (folder/'trace/ready').exists():
        require(waiter.poll() is None and time.monotonic()<end, 'Probe failed to start')
        pilot.pulse(folder/'pulse')
        time.sleep(.15)


def trial(case, image, root):
    print("Starting", case)
    capped = case != 'monitored'
    full = case in ('capped', 'monitored')
    folder = Path(tempfile.mkdtemp(dir=root, prefix='rssplus-'+case+'-'))
    extra = ['--memory=512m','--memory-swap=512m'] if capped else []
    if not full:
        extra += ['-e','PILOT_PROBE='+case]
    if case == 'deadline':
        extra += ['-e','PILOT_SHORT_DEADLINE=1']
    cid, mounts = pilot.create(folder, image, extra)
    waiter = None
    trace = folder/'trace/guard.jsonl'
    start = time.monotonic()
    try:
        meta = json.loads(docker('inspect', cid))[0]
        pilot.validate(meta, folder.name, image, mounts)
        require(meta['HostConfig']['Memory']==(536870912 if capped else 0), 'Memory mode')
        if not full:
            shutil.copyfile(pilot.HERE/'probe.php',folder/'code/workload.php')
        pilot.pulse(folder/'pulse')
        docker('start',cid)
        waiter = subprocess.Popen(pilot.DOCKER+['wait',cid], stdout=subprocess.PIPE,
                                  text=True,env=pilot.ENV)
        if not full:
            ready(folder,waiter)
        if case == 'lost-host':
            # No further host pulses. PID 1 must kill the still-live sleeper.
            require(waiter.communicate(timeout=10)[0].strip()=='125','Host heartbeat')
        elif case == 'deadline':
            while waiter.poll() is None:
                require(time.monotonic()-start<10,'Deadline ignored')
                pilot.pulse(folder/'pulse')
                time.sleep(.25)
            require(waiter.stdout.read().strip()=='124','Deadline exit code')
        else:
            if case == 'lost-guard':
                docker('kill','--signal=STOP',cid)
            prev=pilot.counters()
            time.sleep(.3)
            with (folder/'host.jsonl').open('x') as log:
                try:
                    pilot.supervise(waiter,folder/'pulse',trace,log,prev,
                                    start+(600 if full else 18),sample)
                    require(case!='lost-guard','No watchdog timeout')
                except RuntimeError as err:
                    if case!='lost-guard' or str(err)!='Independent watchdog stopped reporting':
                        raise
                    require(docker('inspect','-f','{{.State.Running}}',cid)=='true','Expected live task')
        rows=[json.loads(line) for line in trace.read_text().splitlines()]
        require(rows and all(row['memory_max']==('536870912' if capped else 'max')
                             for row in rows),'Unexpected effective memory limit')
    except BaseException:
        print('Failure state',docker('inspect','-f','{{json .State}}',cid))
        if trace.exists():
            print('Last guard observation',trace.read_text().splitlines()[-1:])
        raise
    finally:
        pilot.cleanup(cid,folder.name,waiter)
        require(not docker('ps','-aq','--filter','id='+cid),'Container remained')
    result=dict(case=case,seconds=round(time.monotonic()-start,2),removed=True,
                peak_rss_kib=max(r['rss_kib'] for r in rows),memory_max=rows[-1]['memory_max'],
                peak_cgroup_bytes=rows[-1]['memory_peak'],cpu_max=rows[-1]['cpu_max'])
    if case=='limits':
        result.update(json.loads((folder/'trace/probe.json').read_text()))
    if full:
        report=json.loads((folder/'storage/result.json').read_text())
        require(report['complete'] and report['feeds']==100,'Workload')
        result.update(database=read_database(folder), idle_rss_kib=report['idle']['end']['process_rss_kib'],
                      cpu_pct=report['overall']['cpu_percent'], targets=report['p95_targets'],
                      p95_ms={k:round(v['p95_ms'],3) for k,v in report['cases'].items() if 'p95_ms' in v},
                      bulk_ms=report['cases']['bulk']['ms'])
        (root/f'{case}.json').write_text(json.dumps(report))
    print('VERIFIED',json.dumps(result))
    return result


if __name__=='__main__':
    require(os.getenv('GITHUB_ACTIONS')=='true' and os.getenv('RUNNER_ENVIRONMENT')=='github-hosted'
            and platform.machine()=='aarch64' and os.getuid()!=0, 'Hosted ARM64 only')
    img=sys.argv[1]
    data=json.loads(docker('image','inspect',img))[0]
    require(data['Id']==img and data['Architecture']=='arm64' and data['Os']=='linux'
            and data['Config']['Labels']['org.opencontainers.image.revision']==pilot.RC
            and not data['Config']['Volumes'],'Candidate identity')
    print('IMAGE',img,pilot.RC)
    root=Path(os.environ['RUNNER_TEMP'])/'qualification'
    root.mkdir(mode=0o700)
    results=[trial(case,img,root) for case in ('limits','lost-host','lost-guard','deadline','capped','monitored')]
    (root/'results.json').write_text(json.dumps(dict(image=img,rc=pilot.RC,results=results),indent=2))
