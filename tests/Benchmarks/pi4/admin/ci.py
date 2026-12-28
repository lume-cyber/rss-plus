"""GitHub fixture only. This file is excluded from the operator package."""
import json
import os
from pathlib import Path
import runpy
from copy import deepcopy
import sys
import time
from unittest.mock import patch

if os.getuid()!=0 or os.uname().machine!='aarch64' or not sys.flags.isolated:
    raise SystemExit('Requires isolated ARM64 runner administrator')
stage = Path.cwd()
main = runpy.run_path(str(stage/'admin.py'))['main']
ns = main.__globals__
require, docker, ack = ns['require'],ns['docker'],ns['ACK']
# Only the CI endpoint and unavailable board readings are fixtures. Never patch identity.
ns['SOCKET'] = Path(sys.argv[1])
ns['DOCKER'] = ['/usr/bin/docker','--host','unix://'+str(ns['SOCKET'])]
store = ns['backend']()
require(store==sys.argv[2], 'Wrong actual Docker backend')
exact = ns['identity'](store)
proof = ns['verify_archive'](stage)
meta, = json.loads(docker('image','inspect',exact))
ns['verify_image'](meta,store,proof)
print('Host UID',os.getuid(),'backend',store,'approved archive image',exact)


def reject(label, fn):
    try:
        fn()
    except (RuntimeError, OSError) as exc:
        print('Expected rejection',label,str(exc))
        return
    raise RuntimeError('Accepted '+label)


main(['--verify-bundle'])
reject('no acknowledgement',lambda:main(['--run-100']))
reject('image override',lambda:main(ack+['--image',exact]))
for driver,status in [('unknown',[]), ('overlayfs',[]),('overlay2',[['driver-type','unknown']]),
                      ('overlayfs',[['driver-type','unknown']]),
                      ('overlay2',[['Backing Filesystem','extfs'],['driver-type','io.containerd.snapshotter.v1']])]:
    reject('unsupported store '+driver,lambda:ns['classify'](driver,status))
reject('unsupported ID selection',lambda:ns['identity']('other'))
other = ns['CONFIG'] if store=='containerd' else ns['MANIFEST']
invalid = 'sha256:'+'0'*64
desc = dict(digest=ns['MANIFEST'],size=proof[1],mediaType=ns['OCI']+'manifest.v1+json')


def altered(data, key, value):
    obj = deepcopy(data)
    dest = obj
    parts = key.split('/')
    for part in parts[:-1]:
        dest = dest[part]
    dest[parts[-1]] = value
    return obj


layers = list(proof[0])
for key,value in [
    ('Id',other), ('Id',invalid), ('Architecture','amd64'), ('Os','windows'),
    ('Config/Labels/'+ns['REVISION'],'wrong'), ('RootFS/Type','other'),
    ('RootFS/Layers',layers[::-1]), ('RootFS/Layers',layers[:-1]),
    ('RootFS/Layers',[invalid]+layers[1:]), ('RootFS/Layers',layers+[layers[-1]]),
    ('Descriptor',dict(desc,digest=invalid)), ('Descriptor',dict(desc,size=1)),
    ('Descriptor',dict(desc,mediaType='other'))]:
    reject('image '+key,lambda:ns['verify_image'](altered(meta,key,value),store,proof))
if store=='containerd':
    reject('absent descriptor',lambda:ns['verify_image'](dict(meta,Descriptor=None),store,proof))
with patch.dict(ns,{'trusted':lambda *_:b'altered archive'}):
    reject('archive digest',lambda:ns['verify_archive'](stage))
(stage/'link').symlink_to('pilot.tar')
reject('link input',lambda:ns['trusted'](stage/'link',1048576))
reject('link output',lambda:ns['read_output'](stage/'link',1048576))
(stage/'untrusted').write_bytes(b'wrong')
os.chown(stage/'untrusted',65534,65534)
reject('worker-owned input',lambda:ns['trusted'](stage/'untrusted',100))
reject('wrong stage',lambda:ns['stage_check'](stage/'link'))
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


def validate(container,cid,token,mounts,actual,checked):
    def check(obj):
        real_validate(obj,cid,token,mounts,actual,checked)
    check(container)
    for key,value in [('Config/User','0:0'),('HostConfig/NetworkMode','host'),
                      ('Image',other),('Config/Image',invalid),
                      ('Config/Labels/'+ns['REVISION'],'altered'), ('Platform','windows'),
                      ('ImageManifestDescriptor',dict(desc,digest=invalid)),
                      ('ImageManifestDescriptor',dict(desc,size=7)),
                      ('Mounts',container['Mounts']+[dict(Type='bind',Source='/synthetic',
                                                       Destination='/unexpected',RW=True)])]:
        reject('container '+key,lambda:check(altered(container,key,value)))
    if store=='containerd':
        reject('missing container descriptor',lambda:check(dict(container,ImageManifestDescriptor=None)))


for case,expected in [('lost-host','Host lost'),('lost-guard','Lost guard heartbeat'),
                      ('deadline','Deadline'),('memory','Memory guard'),('full',None)]:
    print('Trial',case,flush=True)

    with patch.dict(ns,{'board':lambda:None,'system_readings':readings,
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
require(data['feeds']==100 and data['complete'] and data['image']==exact and data['backend']==store
        and all(data['p95_targets'].values()),'Incomplete trial')
print('VERIFIED root host, approved archive',store,data['image'],'sampled RSS KiB',data['peak_sampled_rss_kib'],
      'bulk',data['cases']['bulk']['marked'],'repeat',data['cases']['repeat']['marked'])
