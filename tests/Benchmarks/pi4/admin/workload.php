<?php
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Hash, Http};

const STORE = '/app/storage';
require_once __DIR__.'/guard.php';
verifyLimits();
check(ini_get('memory_limit')==='160M','PHP limit');
const BODY = 'RSS+ synthetic reading paragraph. ';

function check($ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
function bootApp(): Kernel {
    $app = require '/app/bootstrap/app.php';
    if (PHP_SAPI==='cli-server') $app->instance('request', Illuminate\Http\Request::capture());
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    check(config('database.default') === 'sqlite' &&
        config('database.connections.sqlite.database') === STORE.'/database/database.sqlite' &&
        config('app.config_file') === STORE.'/feeds.txt' && config('queue.default') === 'database'
        && config('cache.default') === 'file', 'configuration');
    Http::preventStrayRequests();
    return $kernel;
}
require '/app/vendor/autoload.php';
final class TimedSession extends Illuminate\Session\FileSessionHandler {
    public function write($sessionId, $data): bool {
        $start = hrtime(true);
        try {
            return parent::write($sessionId, $data);
        } finally {
            $GLOBALS['spans']['session_ms'] += (hrtime(true)-$start)/1e6;
        }
    }
}

function resourceStats(): array {
    $values = [];
    foreach (file(CG.'cpu.stat', FILE_IGNORE_NEW_LINES) as $line) {
        [$key,$value] = explode(' ', $line);
        if (in_array($key, ['usage_usec','nr_throttled','throttled_usec'], true)) {
            check(ctype_digit($value), 'CPU statistic');
            $values[$key] = (int)$value;
        }
    }
    check(count($values)===3, 'Missing CPU statistics');
    // PSI is optional on DietPi. Missing measurements must never look like zero stalls.
    $pressure = @file_get_contents(CG.'io.pressure');
    $values['io_wait_usec'] = is_string($pressure) && preg_match('/^some .*total=(\d+)/m',$pressure,$m)
        ? (int)$m[1] : null;
    return $values;
}

if (PHP_SAPI === 'cli-server') {
    $started = hrtime(true);
    $kernel = bootApp();
    $spans = ['boot_ms'=>(hrtime(true)-$started)/1e6,'session_ms'=>0,'sql_ms'=>0,
        'reserve_ms'=>0,'commit_ms'=>0,'revision'=>0,'queries'=>0];
    $status = opcache_get_status(false);
    check(($status['opcache_enabled']??false) && app()->configurationIsCached() && app()->routesAreCached()
        && config('inertia.devtools.enabled')===false && !Inertia\DevTools\DevTools::enabled(),
        'OPcache, config cache or DevTools');
    $runtime = ['sapi'=>PHP_SAPI,'opcache'=>true,'enable_cli'=>ini_get('opcache.enable_cli'),
        'config_cache'=>true,'devtools'=>false,'routes_cached'=>app()->routesAreCached()];
    $store = app('session')->driver();
    check(get_class($store->getHandler())===Illuminate\Session\FileSessionHandler::class, 'File session');
    $store->setHandler(new TimedSession(app('files'),config('session.files'),config('session.lifetime')));
    $sql = [];
    DB::listen(static function ($event) use (&$sql,&$spans) {
        $spans['queries']++;
        $spans['sql_ms'] += $event->time;
        if (str_contains($event->sql,'WHERE 0')) $spans['reserve_ms'] += $event->time;
        if (str_contains($event->sql,'library_version') && str_contains($event->sql,'+ 1')) $spans['revision']++;
        if (str_contains($event->sql, 'as today')) $sql[] = $event->time;
    });
    $commit = null;
    Illuminate\Support\Facades\Event::listen(Illuminate\Database\Events\TransactionCommitting::class,
        static function () use (&$commit) { $commit = hrtime(true); });
    Illuminate\Support\Facades\Event::listen(Illuminate\Database\Events\TransactionCommitted::class,
        static function () use (&$commit,&$spans) {
            check(is_int($commit),'Commit clock');
            $spans['commit_ms'] += (hrtime(true)-$commit)/1e6;
        });
    $request = Illuminate\Http\Request::capture();
    $response = $kernel->handle($request);
    $spans['server_ms'] = (hrtime(true)-$started)/1e6;
    $spans['bytes'] = strlen($response->getContent());
    $response->headers->set('X-Probe',json_encode([$runtime,$spans],JSON_THROW_ON_ERROR));
    $response->headers->set('X-Grouped', implode(',', $sql) ?: (count($sql) ? '0' : 'none'));
    $response->send();
    $kernel->terminate($request, $response);
    return;
}

function metrics(): array {
    $cpu = file_get_contents(CG.'cpu.stat');
    check(preg_match('/^usage_usec (\d+)/m', $cpu, $use), 'CPU accounting');
    return ['epoch'=>microtime(true), 'ns'=>hrtime(true), 'cpu_us'=>(int)$use[1],
        'process_rss_kib'=>rssKiB()];
}
function interval(array $start): array {
    $end = metrics();
    return ['start'=>$start, 'end'=>$end,
        'cpu_percent'=>1e5 * ($end['cpu_us']-$start['cpu_us']) / ($end['ns']-$start['ns'])];
}
function dbSize(): int {
    return DB::scalar('PRAGMA page_size') * DB::scalar('PRAGMA page_count');
}
function seed(int $n, string $password): array {
    $now = time();
    for ($id=1; $id <= $n; ++$id) {
        $url = "https://example.invalid/$id";
        file_put_contents(STORE.'/feeds.txt', "$url Source_$id #Group".intdiv($id-1,25)."\n", FILE_APPEND);
        DB::table('feeds')->insert(['id'=>$id,'url'=>$url,'last_accessed_at'=>0,'last_fetched_at'=>$now]);
        $rows = [];
        for ($i=0; $i<100; ++$i) {
            $rows[] = ['feed_id'=>$id, 'url'=>"$url/$i", 'guid'=>"post-$i",
                'title'=>"Story $id $i".($i===50?' needle':''), 'description'=>str_repeat('Reading. ',20),
                'published_at'=>$now-intdiv($i*$n+$id-1,10)];
        }
        DB::table('posts')->insert($rows);
    }
    $base = dbSize();
    DB::table('readers')->insert(['id'=>1,'username'=>'bench','password_hash'=>Hash::make($password)]);
    DB::statement('INSERT INTO reader_reads SELECT 1,id,? - id FROM posts WHERE id % 2 = 0', [$now]);
    DB::statement("INSERT INTO reader_saves (reader_id,post_id,source_feed_id,source_name,title,excerpt,url,
        published_at,published_at_is_estimated,bookmarked_at,later_at)
        SELECT 1,id,feed_id,'Fixture',title,description,url,published_at,0,?,
        CASE WHEN id % 100 = 1 THEN ? ELSE NULL END FROM posts WHERE id % 100 IN (1,50)", [$now,$now]);
    foreach (array_chunk(range(1,$n),25) as $i=>$feeds) {
        $folder = DB::table('reader_folders')->insertGetId(['reader_id'=>1,'name'=>"Folder $i",'position'=>$i]);
        DB::table('reader_folder_feeds')->insert(array_map(fn($f)=>['folder_id'=>$folder,'feed_id'=>$f],$feeds));
    }
    $personal = dbSize();
    DB::statement("INSERT INTO post_content SELECT id, ?, 'content', 0, ? FROM posts WHERE id % 10 = 1",
        [str_repeat(BODY,128), $now]);
    check(DB::table('posts')->count()===$n*100 && DB::table('reader_saves')->count()===$n*2
        && DB::table('reader_reads')->count()===$n*50, 'seed');
    return ['base_bytes'=>$base,'personal_bytes'=>$personal,'content_db_bytes'=>dbSize(),
        'text_bytes'=>DB::scalar('SELECT bytes FROM reading_storage'),'seed_epoch'=>$now];
}
function stats(array $values): array {
    sort($values);
    $n = count($values);
    return ['median_ms'=>($values[intdiv($n-1,2)]+$values[intdiv($n,2)])/2,
        'p95_ms'=>$values[(int)ceil(.95*$n)-1], 'samples_ms'=>$values];
}
function requestPage(string $path, string $method='GET', array $data=[]): array {
    global $runtime, $sample, $client, $origin, $csrf, $elapsed, $grouped;
    $grouped = $probe = null;
    $headers = ['Accept: application/json','X-Inertia: true','X-CSRF-TOKEN: '.$csrf];
    $login = $method==='POST' && $path==='/reader/login';
    if ($method!=='GET') {
        $headers[] = 'Content-Type: '.($login?'application/x-www-form-urlencoded':'application/json');
        curl_setopt($client, CURLOPT_POSTFIELDS, $login?http_build_query($data):json_encode($data));
    } else curl_setopt($client, CURLOPT_HTTPGET, true);
    curl_setopt_array($client,[CURLOPT_URL=>$origin.$path,CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_HTTPHEADER=>$headers, CURLOPT_HEADERFUNCTION=>static function ($ch,$line) use (&$grouped,&$probe) {
            if (stripos($line,'X-Probe:')===0) $probe = json_decode(trim(substr($line,8)),true,flags:JSON_THROW_ON_ERROR);
            if (stripos($line,'X-Grouped:')===0) $grouped = trim(substr($line,10));
            return strlen($line);
        }]);
    $cpu = resourceStats();
    $epoch = microtime(true);
    $start = hrtime(true);
    $raw = curl_exec($client);
    $elapsed = (hrtime(true)-$start)/1e6;
    $delta = resourceStats();
    foreach ($delta as $k=>$v) {
        $delta[$k] = isset($cpu[$k],$v) ? $v-$cpu[$k] : null;
    }
    check(isset($probe[0],$probe[1]),'Server probe');
    $runtime ??= $probe[0];
    check($runtime===$probe[0],'Runtime drift');
    $sample = $probe[1]+$delta+['start_ns'=>$start,'epoch'=>$epoch,'wall_ms'=>$elapsed,'grouped'=>$grouped];
    $status = curl_getinfo($client,CURLINFO_RESPONSE_CODE);
    check($raw!==false && $status===($login?303:200), strtok($path,'?')." HTTP $status");
    return $login ? [] : json_decode($raw,true,flags:JSON_THROW_ON_ERROR);
}

function recordSample(string $case, int $i): void {
    global $sample, $ordered;
    if (!$i) return;
    if ($case==='toggle') {
        check($sample['commit_ms']>0 && $sample['revision']===1 && $sample['grouped']==='none', 'Toggle trace');
        $sample['read'] = $i%2===1;
    }
    check($sample['session_ms']>0,'Session trace');
    $ordered[$case][] = $sample;
}

function exercise(int $n, string $password): array {
    global $elapsed, $grouped, $csrf;
    $result = [];
    $times = [];
    $start = metrics();
    for ($i=0; $i<=100; ++$i) {
        check(count(requestPage('/')['props']['posts'])===100, 'anonymous homepage');
        recordSample('homepage',$i);
        if ($i) $times[] = $elapsed;
        usleep(250000);
    }
    $result['homepage'] = stats($times) + interval($start);
    $csrf = requestPage('/reader/login')['props']['csrf'];
    requestPage('/reader/login','POST',['username'=>'bench','password'=>$password]);
    $home = requestPage('/reader')['props'];
    $csrf = $home['reader']['csrf'];
    check($home['navigation']['counts']['unread']===$n*50 && count($home['navigation']['folders'])===$n/25, 'counts');
    check(requestPage('/reader/folder/1')['props']['navigation']['counts']['unread']===1250, 'folder');
    $page = intdiv($n*4,5);
    $prev = requestPage('/reader?page='.($page-1))['props'];
    check(!empty($prev['next']), 'cursor');
    $deep = "/reader?page=$page&cursor=".rawurlencode($prev['next']);
    foreach (['reader'=>'/reader','miss'=>'/reader','folder'=>'/reader/folder/1',
              'search'=>'/reader?query=needle','cursor'=>$deep,'article'=>'/reader/article/posts/1',
              'toggle'=>'/reader/posts/3/state'] as $case=>$path) {
        $times = $sql = [];
        $start = metrics();
        for ($i=0; $i<=100; ++$i) {
            if ($case==='miss') Cache::forget('reader:counts:v1:1');
            if ($case==='toggle') {
                $read = $i%2===1;
                check(requestPage($path,'PATCH',['read'=>$read])['read']===$read,'toggle');
            } elseif ($case==='article') {
                check(requestPage($path)['text']===str_repeat(BODY,128),'text');
            } else {
                $props = requestPage($path)['props'];
                check(count($props['posts'])===100,$case);
                if ($case==='search') foreach ($props['posts'] as $post) check(str_contains($post['title'],'needle'),'search');
                if ($case==='cursor') check(!array_intersect(array_column($props['posts'],'id'),
                    array_column($prev['posts'],'id')), 'cursor overlap');
                if ($case==='reader' && $i) check($grouped==='none','unexpected miss');
                if ($case==='miss') {
                    check(is_numeric($grouped) && $props['navigation']['counts']['unread']===$n*50,'aggregate');
                    if ($i) $sql[] = (float)$grouped;
                }
            }
            recordSample($case,$i);
            if ($i) $times[] = $elapsed;
            usleep(250000);
        }
        $result[$case] = stats($times) + interval($start);
        if ($sql) $result['grouped'] = stats($sql);
    }
    check(requestPage('/reader')['props']['navigation']['counts']['unread']===5000
        && is_numeric($grouped), 'Expected revision invalidation');
    recordSample('after_change',1);
    requestPage('/reader');
    check($grouped==='none','Counter cache reuse');
    recordSample('warm_again',1);
    $selection = requestPage('/reader?view=unread')['props']['library']['selection'];
    foreach (['bulk'=>$n*50,'repeat'=>0] as $case=>$expected) {
        $start = metrics();
        $marked = requestPage('/reader/mark-read','POST',compact('selection')+['confirmed'=>true])['marked'];
        check($marked===$expected,'bulk');
        recordSample($case,1);
        $result[$case] = ['ms'=>$elapsed,'marked'=>$marked]+interval($start);
    }
    check(requestPage('/reader')['props']['navigation']['counts']['unread']===0 &&
        DB::table('reader_reads')->count()===$n*100 && DB::table('reader_saves')->count()===$n*2 &&
        DB::scalar('PRAGMA integrity_check')==='ok' && !DB::select('PRAGMA foreign_key_check')
        && !DB::table('jobs')->exists(), 'final integrity');
    return $result;
}

check(PHP_SAPI==='cli' && getcwd()==='/app' && scandir(STORE)===['.','..'], 'fresh storage');
$feeds = 100;
$begin = metrics();
foreach (['framework/cache/data','framework/sessions','framework/views','app/public','database','logs'] as $dir) {
    check(mkdir(STORE.'/'.$dir,0700,true),'storage');
}
$db = STORE.'/database/database.sqlite';
check(touch($db),'sqlite');
$socket = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($socket,false);
fclose($socket);
$origin = 'http://'.$address;
foreach (['APP_KEY'=>'base64:'.base64_encode(random_bytes(32)), 'APP_ENV'=>'local',
          'INERTIA_DEVTOOLS_ENABLED'=>'false','APP_CONFIG_CACHE'=>STORE.'/config.php',
          'APP_URL'=>$origin, 'APP_DEBUG'=>'false', 'DB_DATABASE'=>$db, 'QUEUE_CONNECTION'=>'database',
          'SESSION_DRIVER'=>'file','CACHE_DRIVER'=>'file','APP_FEED_UPDATE_FREQUENCY'=>'525600',
          'APP_LOAD_POST_THUMBNAILS'=>'false','RSSPLUS_READER_ENABLED'=>'true',
          'RSSPLUS_PUBLIC_READER_ENABLED'=>'true','RSSPLUS_READER_ALLOW_HTTP'=>'true',
          'APP_SERVICES_CACHE'=>STORE.'/services.php','APP_PACKAGES_CACHE'=>STORE.'/packages.php'] as $key=>$value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
bootApp();
check(DB::selectOne('PRAGMA database_list')->file===$db &&
    Artisan::call('migrate',['--force'=>true])===0, 'migration');
check(Artisan::call('config:cache')===0 && is_file(STORE.'/config.php'),'Private configuration cache');
$password = bin2hex(random_bytes(24));
$report = ['feeds'=>$feeds,'origin'=>$origin,'php'=>PHP_VERSION,'sqlite'=>DB::scalar('SELECT sqlite_version()')];
$report['sqlite_settings'] = ['journal'=>DB::scalar('PRAGMA journal_mode'),'sync'=>DB::scalar('PRAGMA synchronous')];
check($report['sqlite_settings']['sync']>=2, 'SQLite durability');
$report['storage'] = DB::transaction(fn()=>seed($feeds,$password));
$report['setup'] = interval($begin);
DB::disconnect();
$server = proc_open([PHP_BINARY,'-d','memory_limit=160M','-d','opcache.enable=1','-d','opcache.enable_cli=1','-S',$address,'-t','/app/public',__FILE__],
    [['file','/dev/null','r'],['file','/dev/null','w'],['file','/dev/null','w']],$pipes,'/app');
check(is_resource($server),'server');
try {
    for ($i=0; $i<100; ++$i) {
        check(proc_get_status($server)['running'],'bind');
        if ($probe = @stream_socket_client("tcp://$address",$errno,$why,0.2)) {
            fclose($probe);
            break;
        }
        usleep(50000);
    }
    check($i<100,'startup');
    $client = curl_init();
    curl_setopt_array($client,[CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20,
        CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'']);
    requestPage('/');
    $idle = metrics();
    $until = hrtime(true) + 10_000_000_000;
    while (($left = $until - hrtime(true)) > 0) usleep(min(500000, intdiv($left,1000)));
    $report['idle'] = interval($idle);
    $report['cases'] = exercise($feeds,$password);
    $report['storage']['final_db_bytes'] = dbSize();
    $report['overall'] = interval($begin);
    foreach (['reader'=>250,'grouped'=>250,'search'=>500,'toggle'=>150] as $case=>$target) {
        $report['p95_targets'][$case] = $report['cases'][$case]['p95_ms'] < $target;
    }
    $report['runtime'] = $runtime;
    $report['ordered'] = $ordered;
    $report['complete'] = true;
    check(file_put_contents(STORE.'/result.json',json_encode($report,JSON_THROW_ON_ERROR))!==false,'report');
} finally {
    proc_terminate($server);
    proc_close($server);
}
