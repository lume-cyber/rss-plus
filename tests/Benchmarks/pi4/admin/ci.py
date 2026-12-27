"""GitHub fixture only. This file is excluded from the operator package."""
import json
import os
from pathlib import Path
import runpy
import subprocess
import sys
import time
from unittest.mock import patch

if os.getuid()!=0 or os.uname().machine!='aarch64' or not sys.flags.isolated:
    raise SystemExit('Requires isolated ARM64 runner administrator')
stage = Path.cwd()
main = runpy.run_path(str(stage/'admin.py'))['main']
ns = main.__globals__
require, docker, ack = ns['require'],ns['docker'],ns['ACK']
exact = ns['IMAGE']
rebuilt = sys.argv[1]
meta = json.loads(docker('image','inspect',rebuilt))[0]
require(meta['Id']==rebuilt and meta['Architecture']=='arm64' and meta['Os']=='linux'
        and meta['Config']['Labels']['org.opencontainers.image.revision']==ns['RC'], 'CI source')


def reject(label, fn):
    try:
        fn()
    except (RuntimeError, OSError) as exc:
        print('Expected rejection',label,str(exc))
        return
    raise RuntimeError('Accepted '+label)


main(['--verify-bundle'])
reject('no acknowledgement',lambda:main(['--run-100']))
reject('image override',lambda:main(ack+['--image',rebuilt]))
reject('wrong revision',lambda:ns['verify_image']({**meta,'Id':exact,'Config':{'Labels':{}}}))
reject('other ID',lambda:ns['verify_image']({**meta,'Id':'sha256:'+'0'*64}))
if rebuilt!=exact:
    reject('fresh build by shipped policy',lambda:ns['verify_image'](meta))
(stage/'link').symlink_to('pilot.tar')
reject('link input',lambda:ns['trusted'](stage/'link',1048576))
reject('link output',lambda:ns['read_output'](stage/'link',1048576))
(stage/'untrusted').write_bytes(b'wrong')
os.chown(stage/'untrusted',65534,65534)
reject('worker-owned input',lambda:ns['trusted'](stage/'untrusted',100))
reject('wrong stage',lambda:ns['stage_check'](stage/'link'))
print('Host UID',os.getuid(),'approved config',exact,'fresh CI build',rebuilt)


def ci_board():
    # In-memory substitute only after the real pinned archive check.
    ns['IMAGE'] = rebuilt


def readings():
    kib = int(Path('/proc/meminfo').read_text().split('MemAvailable:')[1].split()[0])
    return kib, 50.0, 0.2


def fault(mode):
    def inject(folder, cid, previous, waiter, deadline):
        end = time.monotonic()+12
        while not (folder/'trace/guard.jsonl').exists() or len(docker('top',cid).splitlines()) < 3:
            require(time.monotonic()<end and waiter.poll() is None,'No live worker')
            ns['pulse'](folder)
            time.sleep(.25)
        if mode=='lost-host':
            require(waiter.communicate(timeout=10)[0].strip()=='125','Host lost exit')
            raise RuntimeError('Host lost')
        if mode=='lost-guard':
            docker('kill','--signal=STOP',cid)
        if mode=='deadline':
            deadline = time.monotonic()-1
        with patch.dict(ns,{'system_readings': (lambda:(1024,50,0.2)) if mode=='memory' else readings}):
            real_supervise(folder,cid,previous,waiter,deadline)
    return inject


real_supervise = ns['supervise']
real_validate = ns['validate']


def validate(meta,cid,token,mounts):
    real_validate(meta,cid,token,mounts)
    reject('root container',lambda:real_validate({**meta,'Config':{**meta['Config'],'User':'0:0'}},cid,token,mounts))
    reject('extra bind',lambda:real_validate({**meta,'Mounts':meta['Mounts']+[
        dict(Type='bind',Source='/synthetic',Destination='/unexpected',RW=True)]},cid,token,mounts))
    reject('host networking',lambda:real_validate({**meta,'HostConfig':{**meta['HostConfig'],
        'NetworkMode':'host'}},cid,token,mounts))
    print('Validated four isolated binds, no network, one CPU, eight tasks, UID 65534')


for case,expected in [('lost-host','Host lost'),('lost-guard','Lost guard heartbeat'),
                      ('deadline','Deadline'),('memory','Memory guard'),('full',None)]:
    print('Trial',case,flush=True)
    # Each main call starts with the exact approved ID. No fixture is in admin.py.
    with patch.dict(ns,{'IMAGE':exact,'board':ci_board,'system_readings':readings,
                        'validate':validate,'supervise':fault(case) if expected else real_supervise}):
        try:
            main(ack)
        except RuntimeError as exc:
            if str(exc)!=expected:
                raise
            print('Guard fired',case,exc)
        else:
            require(expected is None,'Missing guard failure')
    require(not docker('ps','-aq','--filter','label=rssplus.admin-pilot'),'Cleanup failed')

summary, = stage.glob('rssplus-admin-*/summary.json')
data = json.loads(summary.read_text())
require(data['feeds']==100 and data['complete'] and data['image']==rebuilt
        and all(data['p95_targets'].values()),'Incomplete trial')
print('VERIFIED root host, fresh build',data['image'],'sampled RSS KiB',data['peak_sampled_rss_kib'],
      'bulk',data['cases']['bulk']['marked'],'repeat',data['cases']['repeat']['marked'])
