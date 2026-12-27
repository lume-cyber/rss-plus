"""Local failure tests. No Docker, SSH, Laravel, network or benchmark."""
import io
import os
from pathlib import Path
import signal
import subprocess
import tempfile
import time
import unittest
from unittest.mock import patch
import pilot

PHP = r'''
require 'guard.php';
$dir=$argv[1];
$mode=$argv[2];
$sample=static function () use ($dir,$mode) {
    if (is_file("$dir/pid")) {
        if ($mode==='rss') return 384*1024;
        if ($mode==='lost-sensor') return 0;
    }
    return 100;
};
file_put_contents("$dir/ready","1");
exit(supervise([PHP_BINARY,'-d','memory_limit=160M','-r',
    'file_put_contents($argv[1],getmypid());sleep(30);',"$dir/pid"],
    "$dir/tick",$sample,$mode==='deadline'?2:10,$mode==='lost-host'?2:4));
'''


class TestGuard(unittest.TestCase):
    def worker(self, mode, code):
        with tempfile.TemporaryDirectory(dir=pilot.HERE) as tmp:
            d = Path(tmp)
            pilot.pulse(d)
            proc = subprocess.Popen(['php','-d','memory_limit=32M','-r',PHP,tmp,mode], cwd=pilot.HERE)
            start = time.monotonic()
            pid = None
            try:
                while proc.poll() is None:
                    self.assertLess(time.monotonic()-start, 7)
                    if (d/'pid').exists() and not pid:
                        pid = int((d/'pid').read_text())
                        self.assertGreater(pid, 1)
                        if mode == 'lost-host':
                            os.kill(pid, signal.SIGSTOP)
                    if (d/'ready').exists() and (not pid or mode != 'lost-host'):
                        pilot.pulse(d)
                    time.sleep(0.05)
                self.assertEqual(proc.returncode, code)
                self.assertIsNotNone(pid)
                with self.assertRaises(ProcessLookupError):
                    os.kill(pid, 0)
            finally:
                if proc.poll() is None:
                    if pid and pid > 1:
                        try:
                            os.kill(pid, signal.SIGKILL)
                        except ProcessLookupError:
                            pass
                    proc.kill()
                    proc.wait()

    def test_stalled_worker_lost_host(self):
        self.worker('lost-host',125)

    def test_deadline_even_with_heartbeat(self):
        self.worker('deadline',124)

    def test_excess_rss(self):
        self.worker('rss',126)

    def test_unreadable_rss(self):
        self.worker('lost-sensor',126)

    def test_host_thresholds(self):
        base = dict(available=6*1024**2, cpu=10, temp=54, load=.1, free=18*1024**3, initial=False)
        pilot.guard(**base)
        for k,v in dict(available=4*1024**2-1,cpu=75,temp=70,load=2.5,free=0).items():
            with self.assertRaises(RuntimeError):
                pilot.guard(**{**base,k:v})

    def test_cpu_and_mount_metadata(self):
        cid = 'b'*64
        host = dict(Privileged=False,ReadonlyRootfs=True,NetworkMode='none',PortBindings={},
                    PublishAllPorts=False,PidMode='',CgroupnsMode='private',PidsLimit=8,
                    NanoCpus=10**9,CapAdd=[],CapDrop=['ALL'],SecurityOpt=['no-new-privileges'],
                    VolumesFrom=[],Devices=[])
        meta = dict(HostConfig=host, Config=dict(Labels={'rssplus.pilot':'test'},
                    User=f'{os.getuid()}:{os.getgid()}'),Image=cid,Mounts=[])
        pilot.validate(meta,'test',cid,set())
        for field, bad in dict(NetworkMode='bridge',NanoCpus=0,PidsLimit=0,Privileged=True).items():
            with self.assertRaises(RuntimeError):
                pilot.validate(dict(meta,HostConfig={**host,field:bad}),'test',cid,set())
        with self.assertRaises(RuntimeError):
            pilot.validate(dict(meta,Mounts=[{'Type':'volume'}]),'test',cid,set())

    def test_guard_freeze(self):
        with tempfile.TemporaryDirectory(dir=pilot.HERE) as tmp:
            d = Path(tmp)
            dummy = subprocess.Popen(['php','-r','sleep(30);'])
            try:
                os.kill(dummy.pid, signal.SIGSTOP)
                with patch.object(pilot,'observe',return_value=(None,{})):
                    with self.assertRaisesRegex(RuntimeError,"watchdog stopped"):
                        pilot.supervise(dummy,d,d/'trace',io.StringIO(),None,time.monotonic()+8)
            finally:
                with patch.object(pilot, 'docker',return_value='a'*64) as remove:
                    pilot.cleanup('a'*64,'synthetic',dummy)
                    remove.assert_called_once_with('rm','-f','a'*64)
            self.assertEqual(dummy.returncode,-signal.SIGKILL)


if __name__ == '__main__':
    unittest.main(verbosity=2)
