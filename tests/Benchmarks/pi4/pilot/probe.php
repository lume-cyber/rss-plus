<?php
// CI only. No application bootstrap, requests or writes to the database.
require __DIR__.'/guard.php';
verifyLimits();
file_put_contents('/trace/ready','ready');
if (getenv('PILOT_PROBE')!=='limits') {
    sleep(45);
    exit(10);
}
function cpuStats(): array {
    preg_match_all('/^(\w+) (\d+)/m',file_get_contents(CG.'cpu.stat'),$m);
    return array_combine($m[1],array_map('intval',$m[2]));
}
function hits(): int {
    if (!preg_match('/^max (\d+)/m',file_get_contents(CG.'pids.events'),$m)) exit(11);
    return (int)$m[1];
}
$before = hits();
$children = [];
for ($i=0; $i<7; $i++) {
    $pid = @pcntl_fork();
    if ($pid===-1) break;
    if ($pid===0) {usleep(800000);exit;}
    $children[]=$pid;
}
$tasks = (int)file_get_contents(CG.'pids.current');
$blocked = hits()-$before;
foreach ($children as $pid) pcntl_waitpid($pid,$status);
if ($tasks!==8 || $blocked<1) exit(12);
$base=cpuStats();
$start=hrtime(true);
for ($i=0; $i<2; ++$i) {
    $pid=pcntl_fork();
    if ($pid<0) exit(13);
    if (!$pid) {
        while (hrtime(true)-$start < 2500000000) {}
        exit;
    }
}
while (pcntl_wait($status)>0) {}
$end=cpuStats();
$cores=($end['usage_usec']-$base['usage_usec'])*1000/(hrtime(true)-$start);
$throttles=$end['nr_throttled']-$base['nr_throttled'];
file_put_contents('/trace/probe.json',json_encode(compact('tasks','blocked','cores','throttles')));
if ($cores>1.12 || $throttles<=0) exit(14);
