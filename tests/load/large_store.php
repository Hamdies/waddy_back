<?php
// LC-0: how the store app's endpoints behave for one store with 30,000 products.
//
//   php tests/load/large_store.php                      30,000 products
//   php tests/load/large_store.php --items=5000 --keep  smaller, and leave the database for a look
//
// Copies a local database (--source, default waddy_admin_dev) into a throwaway
// one, fills one store, calls the real endpoints, prints time / queries / size,
// then drops the copy. It never writes to the source, and refuses to create or
// drop anything not named *_scale_tmp. For a development computer only.

use App\Models\Item;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$opt = getopt('', ['items:', 'source:', 'db:', 'walk:', 'keep']);
$count = (int) ($opt['items'] ?? 30000);
$source = $opt['source'] ?? 'waddy_admin_dev';
$target = $opt['db'] ?? 'waddy_scale_tmp';
$walkPages = (int) ($opt['walk'] ?? 60);
$perPage = 100;
[$storeId, $moduleId, $token] = [3, 1, 'large-store-test'];

if (!preg_match('/^\w+_scale_tmp$/', $target) || !preg_match('/^\w+$/', $source) || $source === $target) {
    fwrite(STDERR, "Refused: the test database must be named *_scale_tmp.\n");
    exit(1);
}
foreach (['DB_DATABASE' => $target, 'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'null', 'BROADCAST_DRIVER' => 'null', 'MAIL_MAILER' => 'array'] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->instance('request', Request::create('http://localhost/'));
$app->make(Console::class)->bootstrap();

$db = config('database.connections.mysql');
if (app()->environment('production', 'live') || !in_array($db['host'], ['127.0.0.1', 'localhost'], true) || $db['database'] !== $target) {
    fwrite(STDERR, "Refused: this runs only against a local MySQL, and not in production.\n");
    exit(1);
}
$server = new PDO("mysql:host={$db['host']};port={$db['port']}", $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$run = function (string $command) use ($db) {
    exec('MYSQL_PWD=' . escapeshellarg($db['password']) . ' bash -o pipefail -c ' . escapeshellarg($command) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        throw new RuntimeException(implode("\n", array_slice($out, -8)));
    }
};

$call = function (string $method, string $path, array $input = []) use ($app, $token) {
    $request = Request::create("http://localhost/api/v1/vendor/$path", $method, $input);
    $request->headers->add(['Authorization' => "Bearer $token", 'vendorType' => 'owner', 'X-localization' => 'ar', 'Accept' => 'application/json']);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $start = microtime(true);
    $response = $app->make(Kernel::class)->handle($request);
    $ms = (microtime(true) - $start) * 1000;
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    return ['ms' => $ms, 'sql' => array_sum(array_column($log, 'time')), 'queries' => count($log), 'status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
};

$measure = function (string $label, string $method, string $path, array $input = [], bool $cached = true) use ($call) {
    $call($method, $path, $input); // warm up: classes, connection, MySQL's own cache
    $runs = [];
    for ($i = 0; $i < 3; $i++) {
        // The array cache of this process only (CACHE_DRIVER above).
        $cached || Illuminate\Support\Facades\Cache::store('array')->flush();
        $runs[] = $call($method, $path, $input);
    }
    usort($runs, fn ($a, $b) => $a['ms'] <=> $b['ms']);
    $r = $runs[1];
    printf("%-34s %4d %8d ms %8d ms %7d %9.1f KB\n", $label, $r['status'], $r['ms'], $r['sql'], $r['queries'], strlen($r['body']) / 1024);
    if ($r['status'] >= 400) {
        echo '   ' . substr($r['body'], 0, 300) . "\n";
    }
};

try {
    echo "Copying $source to $target ...\n";
    $server->exec("DROP DATABASE IF EXISTS `$target`");
    $server->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $login = '-h' . escapeshellarg($db['host']) . ' -P' . escapeshellarg($db['port']) . ' -u' . escapeshellarg($db['username']);
    $run("mysqldump --single-transaction --no-tablespaces $login $source | mysql $login $target");
    $run('php artisan migrate --force');
    if (DB::selectOne('SELECT DATABASE() d')->d !== $target) {
        throw new RuntimeException('Connected to the wrong database.');
    }

    echo "Adding $count products to store $storeId ...\n";
    DB::table('items')->where('store_id', $storeId)->delete();
    DB::table('vendors')->where('id', DB::table('stores')->where('id', $storeId)->value('vendor_id'))->update(['auth_token' => $token]);
    $category = fn (string $name, int $parent) => DB::table('categories')->insertGetId([
        'name' => $name, 'parent_id' => $parent, 'position' => $parent ? 1 : 0, 'status' => 1, 'module_id' => $moduleId, 'image' => 'x.png', 'slug' => "lc-$name", 'created_at' => now(), 'updated_at' => now(),
    ]);
    $mains = array_map(fn ($i) => $category("main-$i", 0), range(1, 10));
    $subs = array_map(fn ($i) => $category("sub-$i", $mains[$i % 10]), range(0, 49));
    $parentOf = array_combine($subs, array_map(fn ($i) => $mains[$i % 10], range(0, 49)));

    $nextId = (int) DB::table('items')->max('id') + 1;
    foreach (array_chunk(range(0, $count - 1), 500) as $batch => $numbers) {
        $items = $translations = [];
        foreach ($numbers as $n) {
            // A third of the store sits in one sub-category, as a real grocer's biggest shelf does.
            $sub = $subs[$n % 3 === 0 ? 0 : $n % 50];
            $id = $nextId + $n;
            $items[] = [
                'id' => $id, 'name' => "Product $n", 'description' => 'A plain description of the product.', 'image' => 'x.png', 'images' => '[]',
                'category_id' => $sub, 'category_ids' => json_encode([['id' => (string) $parentOf[$sub], 'position' => 1], ['id' => (string) $sub, 'position' => 2]]),
                'variations' => '[]', 'food_variations' => '[]', 'add_ons' => '[]', 'attributes' => '[]', 'choice_options' => '[]',
                'price' => 10 + $n % 90, 'store_id' => $storeId, 'module_id' => $moduleId, 'stock' => $n % 40, 'status' => $n % 20 ? 1 : 0, 'slug' => "lc-$n",
                'available_time_starts' => '00:00:00', 'available_time_ends' => '23:59:59',
                // An import saves 500 rows with the same time.
                'created_at' => now()->subMinutes($batch), 'updated_at' => now(),
            ];
            foreach (['en' => "Product $n", 'ar' => "منتج $n"] as $locale => $name) {
                $translations[] = ['translationable_type' => Item::class, 'translationable_id' => $id, 'locale' => $locale, 'key' => 'name', 'value' => $name];
            }
        }
        DB::table('items')->insert($items);
        DB::table('translations')->insert($translations);
    }
    DB::statement('ANALYZE TABLE items, translations');

    $last = intdiv($count - 1, $perPage) + 1;
    $someId = $nextId + 1;
    printf("\n%-34s %4s %11s %11s %7s %12s\n", 'middle of 3 runs', '', 'total', 'MySQL', 'queries', 'size');
    $measure('profile', 'GET', 'profile');
    $measure("products, page 1 of $last", 'GET', 'get-items-list', ['limit' => $perPage, 'offset' => 1]);
    $measure("products, page $last", 'GET', 'get-items-list', ['limit' => $perPage, 'offset' => $last]);
    $measure('products, biggest category', 'GET', 'get-items-list', ['limit' => $perPage, 'offset' => 1, 'category_id' => $parentOf[$subs[0]]]);
    $measure('products, search', 'GET', 'get-items-list', ['limit' => $perPage, 'offset' => 1, 'search' => '29']);
    $measure('categories', 'GET', 'categories');
    $measure('category tree', 'GET', 'categories/tree');
    $measure('low stock', 'GET', 'item/stock-limit-list', ['limit' => $perPage, 'offset' => 1]);
    $measure('insights, month, not cached', 'GET', 'insights', ['period' => 'month'], false);
    $big = ['category_id' => $parentOf[$subs[0]]];
    $inBig = json_decode($call('GET', 'menu/items', $big)['body'], true)['total'];
    $measure('menu summary', 'GET', 'menu/summary');
    $measure('menu summary, search', 'GET', 'menu/summary', ['search' => 'منتج 29']);
    $measure('menu, all, first page', 'GET', 'menu/items');
    $measure('menu, all, last page', 'GET', 'menu/items', ['page' => intdiv($count, 50)]);
    $measure("menu, biggest category ($inBig)", 'GET', 'menu/items', $big);
    $measure('menu, its last page', 'GET', 'menu/items', $big + ['page' => intdiv($inBig - 1, 50) + 1]);
    $measure('menu, low', 'GET', 'menu/items', ['filter' => 'low']);
    $measure('menu, search', 'GET', 'menu/items', ['search' => 'منتج 29']);
    $off = $call('PUT', 'menu/status', ['status' => 0, 'for' => 'today', 'all' => $big, 'expected' => $inBig]);
    $changed = json_decode($off['body'], true)['changed_ids'] ?? [];
    printf("%-34s %4d %8d ms %8d ms %7d   %d products\n", 'switch off that category', $off['status'], $off['ms'], $off['sql'], $off['queries'], count($changed));
    $undo = $call('PUT', 'menu/status', ['status' => 1, 'ids' => $changed]);
    printf("%-34s %4d %8d ms %8d ms %7d   %d products\n", 'undo it', $undo['status'], $undo['ms'], $undo['sql'], $undo['queries'], count(json_decode($undo['body'], true)['changed_ids'] ?? []));
    $two = $call('PUT', 'menu/stock', ['counts' => array_map(fn ($n) => ['id' => $nextId + $n, 'stock' => 9], range(0, 199))]);
    printf("%-34s %4d %8d ms %8d ms %7d\n", 'stock count, 200 products', $two['status'], $two['ms'], $two['sql'], $two['queries']);
    $measure('one product', 'GET', "item/details/$someId");
    $measure('one switch', 'GET', 'item/status', ['id' => $someId, 'status' => 1]);
    $measure('reviews', 'GET', 'item/reviews');

    $seen = [];
    $pages = min($walkPages, $last);
    for ($page = 1; $page <= $pages; $page++) {
        $body = json_decode($call('GET', 'get-items-list', ['limit' => $perPage, 'offset' => $page])['body'], true);
        array_push($seen, ...array_column($body['items'], 'id'));
    }
    $repeats = count($seen) - count(array_unique($seen));
    printf("\nFirst %d pages: %d products, %d of them repeats (so as many are skipped).\n", $pages, count($seen), $repeats);
} finally {
    if (isset($opt['keep'])) {
        echo "Kept $target. Drop it when done: DROP DATABASE `$target`;\n";
    } else {
        $server->exec("DROP DATABASE IF EXISTS `$target`");
        echo "Dropped $target.\n";
    }
}
