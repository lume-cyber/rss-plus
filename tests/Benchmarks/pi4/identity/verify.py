"""Read-only identity audit for artifact 18008395492. No Docker or tar extraction."""
import hashlib
import json
import sys
import tarfile

ARCHIVE = 'adfc99140d07797918723acb2c3e1489dc32bdedf6d6fc5c66bf01e29f659fbe'
CONFIG = 'sha256:b9ffef2818f9c314308808f2695370fb007a3ead2be922be3020643fdb75659a'
REVISION = '6dc7807a43734482a3cbe62b63d0e1fde1373e0d'
OCI = 'application/vnd.oci.image.'


def require(ok, why):
    if not ok:
        raise ValueError(why)


def digest(stream):
    h = hashlib.sha256()
    for block in iter(lambda: stream.read(1024*1024), b''):
        h.update(block)
    return h.hexdigest()


def path(desc):
    return 'blobs/' + desc['digest'].replace(':', '/')


def verify(file):
    require(digest(file) == ARCHIVE, 'Unapproved archive')
    file.seek(0)
    blobs, documents = {}, {}
    with tarfile.open(fileobj=file, mode='r|gz') as tar:
        for member in tar:
            if member.isdir():
                continue
            name = member.name
            require(member.isfile() and name not in blobs, 'Invalid member')
            stream = tar.extractfile(member)
            if member.size < 65536:
                data = stream.read()
                if data.startswith(b'{') or name == 'manifest.json':
                    documents[name] = json.loads(data)
                sha = hashlib.sha256(data).hexdigest()
            else:
                sha = digest(stream)
            blobs[name] = (member.size, 'sha256:' + sha)
            if name.startswith('blobs/'):
                require(name == 'blobs/sha256/' + sha, 'Blob name mismatch')

    def check(desc, media):
        require(desc['mediaType'] == OCI + media, 'Unexpected encoding')
        require(blobs[path(desc)] == (desc['size'], desc['digest']), 'Descriptor mismatch')
        return desc['digest']

    index = documents['index.json']
    require(index['schemaVersion'] == 2 and index['mediaType'] == OCI+'index.v1+json', 'Index')
    entry, = index['manifests']
    manifest_id = check(entry, 'manifest.v1+json')
    manifest = documents[path(entry)]
    require(manifest['schemaVersion'] == 2, 'Manifest')
    config = manifest['config']
    require(check(config, 'config.v1+json') == CONFIG, 'Configuration')
    image = documents[path(config)]
    require((image['os'],image['architecture']) == ('linux','arm64'), 'Platform')
    require(image['config']['Labels']['org.opencontainers.image.revision'] == REVISION, 'Revision')
    # The outer archive is gzip. Every inner layer in this pinned artifact is plain tar.
    layers = [check(layer, 'layer.v1.tar') for layer in manifest['layers']]
    require(image['rootfs']['type'] == 'layers' and image['rootfs']['diff_ids'] == layers, 'DiffIDs')
    legacy, = documents['manifest.json']
    require(legacy['Config'] == path(config) and
            legacy['Layers'] == [path(layer) for layer in manifest['layers']], 'Docker manifest')
    return dict(archive=ARCHIVE, index=blobs['index.json'][1], manifest=manifest_id,
                manifest_size=entry['size'], config=CONFIG, config_size=config['size'],
                revision=REVISION, layers=layers, layer_bytes=[d['size'] for d in manifest['layers']])


def compare(proof, live, backend):
    require(backend in ('classic','containerd'), 'Unknown store')
    key = 'config' if backend=='classic' else 'manifest'
    require(live['Id'] == proof[key], 'Wrong object ID for store')
    desc = live.get('Descriptor')
    if backend == 'containerd' or desc:
        require(desc and desc['digest']==proof['manifest'] and desc['size']==proof['manifest_size']
                and desc['mediaType']==OCI+'manifest.v1+json', 'Descriptor')
    require(live['RootFS']['Type']=='layers' and live['RootFS']['Layers']==proof['layers'], 'Live DiffIDs')
    require(live['Os']=='linux' and live['Architecture']=='arm64', 'Live platform')
    require(live['Config']['Labels']['org.opencontainers.image.revision']==REVISION, 'Live revision')


if __name__=='__main__':
    with open(sys.argv[1],'rb') as file:
        evidence = verify(file)
    if len(sys.argv)>2:
        with open(sys.argv[3]) as inspection:
            live, = json.load(inspection)
        compare(evidence, live, sys.argv[2])
        evidence.update(backend=sys.argv[2], inspected=live['Id'])
    print(json.dumps(evidence, indent=2))
