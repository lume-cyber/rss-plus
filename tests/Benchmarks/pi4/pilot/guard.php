<?php
// PID 1 in a private PID namespace. No Laravel bootstrap in this process.
const CG = '/sys/fs/cgroup/';

function verifyLimits(): void {
    $limits = preg_split('/\s+/', trim(file_get_contents(CG.'cpu.max')));
    if (count($limits)!==2 || !ctype_digit($limits[0]) || (int)$limits[0]<=0 ||
        $limits[0]!==$limits[1] || trim(file_get_contents(CG.'pids.max'))!=='8' ||
        array_map('basename', glob('/sys/class/net/*'))!==['lo'] ||
        !preg_match('/^Uid:\s+[1-9]\d*\s+[1-9]\d*\s/m', file_get_contents('/proc/self/status'))) {
        throw new RuntimeException('CPU, PID, UID or network controls missing');
    }
}

function rssKiB(): int {
    $sum = 0;
    $files = glob('/proc/[0-9]*/status');
    if (!$files || count($files)>8) throw new RuntimeException('Invalid PID sample');
    foreach ($files as $path) {
        $status = @file_get_contents($path);
        // Children that exited during enumeration no longer have resident memory.
        if ($status===false && !is_dir(dirname($path))) continue;
        if (preg_match('/^State:\s+Z/m', (string)$status)) continue;
        if (!preg_match('/^VmRSS:\s+(\d+)\s+kB/m', $status, $m) || (int)$m[1]<=0) {
            throw new RuntimeException('Missing RSS reading');
        }
        $sum += (int)$m[1];
    }
    return $sum;
}

// Heartbeats contain host monotonic timestamps. Check progress on our own clock.
function supervise(array $command, string $pulse, callable $sample, int $seconds, int $timeout): int {
    $start = $progress = hrtime(true);
    $initial = trim(file_get_contents($pulse));
    if (!ctype_digit($initial)) return 123;
    $previous = (int)$initial;
    $child = null;
    try {
        while (true) {
            $now = hrtime(true);
            if ($now-$start >= $seconds*1000000000) return 124;
            if ($now-$progress >= $timeout*1000000000) return 125;
            $stamp = trim(file_get_contents($pulse));
            if (!ctype_digit($stamp) || (int)$stamp < $previous) return 123;
            if ((int)$stamp > $previous) {
                $progress = $now;
                $previous = (int)$stamp;
            }
            if ($child) {
                $state = proc_get_status($child);
                if (!$state['running']) return $state['exitcode']===0 ? 0 : 122;
            }
            $rss = $sample();
            if (!is_int($rss) || $rss<=0 || $rss>=384*1024) return 126;
            // Require a fresh sample from the host after container start.
            if (!$child && $progress>$start) {
                $child = proc_open($command, [], $pipes);
                if (!$child) return 121;
            }
            usleep(200000);
        }
    } finally {
        if (is_resource($child)) {
            if (proc_get_status($child)['running']) proc_terminate($child, 9);
            proc_close($child);
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    if (getmypid()!==1 || ini_get('memory_limit')!=='32M' || !is_file('/.dockerenv')) exit(120);
    $out = fopen('/trace/guard.jsonl','x');
    if (!$out) exit(120);
    $sample = static function () use ($out) {
        verifyLimits();
        $rss = rssKiB();
        $line = json_encode(['epoch'=>microtime(true),'rss_kib'=>$rss,
            'cpu_max'=>trim(file_get_contents(CG.'cpu.max')),
            'pids'=>trim(file_get_contents(CG.'pids.current')),
            'memory_max'=>is_readable(CG.'memory.max') ? trim(file_get_contents(CG.'memory.max')) : null,
            'memory_peak'=>is_readable(CG.'memory.peak') ? (int)file_get_contents(CG.'memory.peak') : null],JSON_THROW_ON_ERROR)."\n";
        if (fwrite($out,$line)!==strlen($line) || !fflush($out)) throw new RuntimeException('trace');
        return $rss;
    };
    exit(supervise([PHP_BINARY,'-d','memory_limit=160M','/pilot/workload.php'],
        '/pulse/tick',$sample,getenv('PILOT_SHORT_DEADLINE')==='1' ? 4 : 600,4));
}
