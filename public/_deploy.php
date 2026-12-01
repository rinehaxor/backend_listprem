<?php
/**
 * ============================================================================
 *  DEPLOY HELPER — untuk hosting cPanel TANPA akses Terminal/SSH.
 * ============================================================================
 *
 *  Jalanin dari browser:
 *      https://domain-kamu.com/_deploy.php?token=<DEPLOY_TOKEN>
 *
 *  Tugasnya: clear cache + migrate, hal-hal yang biasanya butuh `php artisan`.
 *
 *  ⚠️  HAPUS FILE INI SETELAH SELESAI DEPLOY.
 *      Selama dia ada, siapa pun yang nebak token bisa jalanin migrate di
 *      database produksi kamu.
 *
 *  Cara pakai:
 *   1. Tambahkan ke .env server:   DEPLOY_TOKEN=<random panjang>
 *   2. Buka URL di atas di browser
 *   3. Baca outputnya, pastikan semua OK
 *   4. Hapus file ini lewat File Manager
 */

// Token belum di-.env? Script nolak jalan, biar nggak kebuka tanpa proteksi.
$envPath = __DIR__ . '/../.env';
$expected = '';

if (is_readable($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*DEPLOY_TOKEN\s*=\s*(.*)$/', $line, $m)) {
            $expected = trim($m[1], " \t\"'");
            break;
        }
    }
}

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

if ($expected === '') {
    http_response_code(503);
    exit("DEPLOY_TOKEN belum diset di .env. Tambahkan dulu baris:\n\nDEPLOY_TOKEN=rahasia-panjang-random\n");
}

$given = (string) ($_GET['token'] ?? '');

if ($given === '' || !hash_equals($expected, $given)) {
    http_response_code(403);
    exit("Token salah.\n");
}

/**
 * Banyak command (icons:cache, filament:cache-components, dll) cuma
 * di-register kalau Laravel merasa jalan di console. Dari browser itu false,
 * jadi kita paksa dulu SEBELUM app di-bootstrap.
 */
$_ENV['APP_RUNNING_IN_CONSOLE'] = 'true';
$_SERVER['APP_RUNNING_IN_CONSOLE'] = 'true';
putenv('APP_RUNNING_IN_CONSOLE=true');

require __DIR__ . '/../vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

/**
 * Urutan penting: clear cache dulu, baru migrate.
 * Kalau config masih ter-cache, TEMPMAIL_* yang baru ditambah di .env
 * nggak akan kebaca.
 */
$steps = [
    'optimize:clear' => [],
    'migrate' => ['--force' => true],
    'config:cache' => [],
    'route:cache' => [],
    'view:cache' => [],
    'filament:optimize' => [],
];

echo "=== DEPLOY " . date('Y-m-d H:i:s') . " ===\n\n";

/**
 * Info environment — dipakai buat nentuin shebang pipe script tempmail,
 * karena tanpa Terminal kamu nggak bisa jalanin `which php`.
 */
echo str_repeat('-', 60) . "\n";
echo "INFO SERVER\n";
echo str_repeat('-', 60) . "\n";
echo 'PHP (web)   : ' . PHP_VERSION . ' (' . PHP_SAPI . ")\n";
echo 'Path project: ' . dirname(__DIR__) . "\n";
echo 'ext-zip     : ' . (extension_loaded('zip') ? 'ADA (export Excel aman)' : 'TIDAK ADA (export Excel akan error)') . "\n";
echo 'ext-curl    : ' . (extension_loaded('curl') ? 'ADA (pipe tempmail aman)' : 'TIDAK ADA (pipe tempmail gagal kirim)') . "\n";
echo 'ext-iconv   : ' . (extension_loaded('iconv') ? 'ADA' : 'TIDAK ADA (subject email bisa kacau)') . "\n";

echo "\nKandidat PHP CLI buat baris shebang cpanel-mail-pipe.php:\n";

$candidates = array_merge(
    ['/usr/local/bin/php', '/usr/bin/php'],
    glob('/opt/cpanel/ea-php*/root/usr/bin/php') ?: [],
    glob('/opt/alt/php*/usr/bin/php') ?: []
);

$found = false;

foreach ($candidates as $candidate) {
    if (@is_file($candidate)) {
        $found = true;
        echo '  ADA  ' . $candidate . "\n";
    }
}

if (!$found) {
    echo "  (tidak ketemu - tanya support hosting path PHP CLI-nya)\n";
}

echo "\nPilih yang versinya >= 8.2.\n\n";

$failed = [];

foreach ($steps as $command => $options) {
    echo str_repeat('-', 60) . "\n";
    echo "\$ php artisan {$command}\n";
    echo str_repeat('-', 60) . "\n";

    try {
        $exitCode = Illuminate\Support\Facades\Artisan::call($command, $options);
        $output = trim(Illuminate\Support\Facades\Artisan::output());

        echo ($output !== '' ? $output : '(tanpa output)') . "\n";
        echo $exitCode === 0 ? "✅ OK\n\n" : "❌ exit code {$exitCode}\n\n";

        if ($exitCode !== 0) {
            $failed[] = $command;
        }
    } catch (Throwable $e) {
        echo '❌ ' . get_class($e) . ': ' . $e->getMessage() . "\n\n";
        $failed[] = $command;
    }
}

echo str_repeat('=', 60) . "\n";

if ($failed === []) {
    echo "SELESAI — semua langkah sukses.\n";
} else {
    echo "SELESAI DENGAN ERROR pada: " . implode(', ', $failed) . "\n";
}

echo "\n⚠️  HAPUS public/_deploy.php sekarang lewat File Manager.\n";
