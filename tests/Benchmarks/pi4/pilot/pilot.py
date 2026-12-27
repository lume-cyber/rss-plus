"""Explicit opt-in pilot. No build, pull, permission or service operations."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import platform
import pwd
import re
import shutil
import signal
import subprocess
import tempfile
import time

RC = "6dc7807a43734482a3cbe62b63d0e1fde1373e0d"
ROOT = Path("/home/rssdev/rss-plus-dev")
QA = ROOT / ".qa"
HERE = Path(__file__).resolve().parent
DOCKER = ["/usr/bin/docker", "--host", "unix:///var/run/docker.sock"]
ENV = {"PATH": "/usr/bin:/bin", "HOME": str(ROOT)}


def require(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def docker(*args):
    return subprocess.check_output(DOCKER + list(args), env=ENV, text=True, timeout=8).strip()


def counters():
    ticks = list(map(int, Path('/proc/stat').read_text().splitlines()[0].split()[1:9]))
    require(len(ticks) == 8, "CPU telemetry missing")
    return sum(ticks), ticks[3]


def guard(available, cpu, temp, load, free, initial):
    require(available >= (5 if initial else 4)*1024**2, "Low host memory")
    require(0 <= cpu < (50 if initial else 75), "High host CPU or invalid sample")
    require(0 < temp < (65 if initial else 70), "Temperature guard")
    require(0 <= load < (1.5 if initial else 2.5), "Load guard")
    require(free >= 4*1024**3, "Low disk space")


def observe(previous, initial=False):
    now = counters()
    elapsed = now[0]-previous[0]
    require(elapsed > 0, "Missing CPU sample")
    cpu = 100*(1-(now[1]-previous[1])/elapsed)
    temp = int(Path("/sys/class/thermal/thermal_zone0/temp").read_text())/1000
    mem = {x.split(':')[0]: int(x.split()[1]) for x in Path("/proc/meminfo").read_text().splitlines()}
    require(6900000 <= mem["MemTotal"] <= 8700000, "Expected 8 GB board")
    sample = dict(available=mem["MemAvailable"], cpu=cpu, temp=temp,
                  load=os.getloadavg()[0], free=shutil.disk_usage(ROOT).free)
    guard(**sample, initial=initial)
    return now, dict(epoch=time.time(), **sample)


def pulse(folder):
    tmp = folder / "next"
    tmp.write_text(str(time.monotonic_ns()))
    tmp.replace(folder / "tick")


def supervise(waiter, tick, trace, log, previous, deadline, sampler=None):
    last = time.monotonic()
    size = 0
    while waiter.poll() is None:
        now = time.monotonic()
        require(now < deadline, "Host deadline")
        previous, record = (sampler or observe)(previous)
        print(json.dumps(record), file=log, flush=True)
        if trace.exists() and trace.stat().st_size > size:
            size = trace.stat().st_size
            last = now
        require(now-last < 4, "Independent watchdog stopped reporting")
        pulse(tick)
        time.sleep(0.5)
    require(waiter.returncode == 0 and waiter.stdout.read().strip() == "0", "Container failed")


def validate(meta, token, image, mounts):
    h, c = meta["HostConfig"], meta["Config"]
    require(meta["Image"] == image and c["Labels"]["rssplus.pilot"] == token
            and c["User"] == f"{os.getuid()}:{os.getgid()}" and not h["Privileged"]
            and h["ReadonlyRootfs"] and h["NetworkMode"] == "none"
            and not h["PortBindings"] and not h["PublishAllPorts"] and not h["PidMode"]
            and h["CgroupnsMode"] == "private" and h["PidsLimit"] == 8
            and h["NanoCpus"] == 1000000000 and not h["CapAdd"]
            and "ALL" in h["CapDrop"] and "no-new-privileges" in h["SecurityOpt"]
            and not h["VolumesFrom"] and not h["Devices"], "Isolation mismatch")
    actual = {(m["Source"], m["Destination"], m["RW"]) for m in meta["Mounts"] if m["Type"] == "bind"}
    require(actual == mounts and all(m["Type"] == "bind" or
            (m["Type"] == "tmpfs" and m["Destination"] == "/tmp") for m in meta["Mounts"]),
            "Unexpected mount")


def cleanup(cid, token, waiter):
    try:
        require(docker("rm", "-f", cid) == cid, "Check cleanup of "+token)
    finally:
        if waiter and waiter.poll() is None:
            waiter.kill()
            waiter.wait()


def create(folder, image, extra=()):
    token = folder.name
    print("Only test container and storage", token, folder, flush=True)
    for name in ("code", "pulse", "trace", "storage"):
        (folder / name).mkdir()
    for name in ("guard.php", "workload.php"):
        shutil.copyfile(HERE / name, folder / "code" / name)
    mounts = {(str(folder / source), target, writable) for source, target, writable in (
        ("storage", "/app/storage", True), ("code", "/pilot", False),
        ("pulse", "/pulse", False), ("trace", "/trace", True))}
    options = ["--name", token, "--label", "rssplus.pilot="+token, "--pull=never",
               "--user", f"{os.getuid()}:{os.getgid()}", "--network=none", "--read-only",
               "--tmpfs", "/tmp:rw,nosuid,nodev,noexec,size=16m", "--no-healthcheck",
               "--restart=no", "--cap-drop=ALL", "--security-opt=no-new-privileges",
               "--cgroupns=private", "--cpus=1", "--cpu-shares=128", "--pids-limit=8",
               "--log-driver=none", "--entrypoint", "php85"]
    for source, target, writable in sorted(mounts):
        options.extend(["--mount", f"type=bind,src={source},dst={target}" + ("" if writable else ",readonly")])
    cid = docker("create", *options, *extra, image, "-d", "memory_limit=32M", "/pilot/guard.php")
    require(re.fullmatch("[a-f0-9]{64}", cid), "Creation failed")
    return cid, mounts


def run(folder, image):
    token = folder.name
    cid, mounts = create(folder, image)
    waiter = None
    try:
        validate(json.loads(docker("inspect", "--type=container", cid))[0], token, image, mounts)
        with (folder / "host.jsonl").open("x") as log:
            previous = counters()
            time.sleep(0.5)
            previous, sample = observe(previous, True)
            print(json.dumps(sample), file=log, flush=True)
            pulse(folder / "pulse")
            deadline = time.monotonic()+600
            docker("start", cid)
            waiter = subprocess.Popen(DOCKER+["wait", cid], stdout=subprocess.PIPE, text=True, env=ENV)
            time.sleep(0.5)
            supervise(waiter, folder / "pulse", folder / "trace/guard.jsonl", log, previous, deadline)
    finally:
        for sig in (signal.SIGHUP, signal.SIGTERM, signal.SIGINT):
            signal.signal(sig, signal.SIG_IGN)
        cleanup(cid, token, waiter)
    report = json.loads((folder / "storage/result.json").read_text())
    require(report["complete"] and report["feeds"] == 100, "Invalid workload")
    report.update(image=image, commit=RC, hard_memory_limit=False, power_telemetry=False,
                  peak_sampled_rss_kib=max(json.loads(line)["rss_kib"] for line in
                  (folder / "trace/guard.jsonl").read_text().splitlines()))
    (folder / "summary.json").write_text(json.dumps(report, indent=2))


def stop(sig, frame):
    raise SystemExit(128+sig)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--check-only", action="store_true")
    parser.add_argument("--image")
    parser.add_argument("--approve-monitored-100", choices=[RC])
    parser.add_argument("--accept-missing-power-telemetry", action="store_true")
    args = parser.parse_args()
    require(os.getuid() == os.geteuid() != 0 and os.getgid() == os.getegid() != 0
            and pwd.getpwuid(os.getuid()).pw_name == "rssdev", "Existing non-root rssdev account only")
    require(ROOT == Path.cwd() == ROOT.resolve() and QA.resolve() == QA and QA in HERE.parents
            and HERE.is_dir(), "Use reviewed bundle in development .qa")
    require(platform.machine() == "aarch64" and Path("/boot/dietpi").is_dir()
            and Path("/proc/device-tree/model").read_text().startswith("Raspberry Pi 4 Model B"),
            "Wrong host type")
    if not args.check_only:
        require(args.approve_monitored_100 == RC and args.accept_missing_power_telemetry,
                "Explicit pilot and power telemetry approval required")
        require(re.fullmatch("sha256:[0-9a-f]{64}", args.image or ""), "Immutable image ID required")
    for field in ("cgroup.controllers", "cgroup.subtree_control"):
        require({"cpu", "pids"} <= set((Path("/sys/fs/cgroup") / field).read_text().split()),
                "Missing CPU or PID controller")
    sock = Path("/var/run/docker.sock")
    previous = counters()
    time.sleep(0.5)
    _, sample = observe(previous, True)
    print("Initial host sample", sample, flush=True)
    require(sock.is_socket() and os.access(sock, os.W_OK), "STOP. No existing Docker authorization")
    if args.check_only:
        print("Basic host checks passed. Docker and actual container limits remain untested.")
        return
    meta = json.loads(docker("image", "inspect", args.image))[0]
    require(meta["Id"] == args.image and meta["Architecture"] == "arm64" and meta["Os"] == "linux"
            and meta["Config"]["Labels"].get("org.opencontainers.image.revision") == RC
            and not meta["Config"]["Volumes"], "Image mismatch")
    os.umask(0o077)
    for sig in (signal.SIGHUP, signal.SIGTERM, signal.SIGINT):
        signal.signal(sig, stop)
    with os.fdopen(os.open(QA / "pilot.lock", os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600), "r+") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        run(Path(tempfile.mkdtemp(prefix="rssplus-pilot-", dir=QA)), args.image)


if __name__ == "__main__":
    main()
