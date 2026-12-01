<?php
/**
 * ============================================================================
 *  MAIL CHECK — diagnosa jalur pipe temp mail, untuk cPanel tanpa Terminal.
 * ============================================================================
 *
 *  Buka di browser:
 *      https://applist.tokosans.my.id/_mailcheck.php?token=<DEPLOY_TOKEN>
 *
 *  Dia melaporkan path yang harus dipakai di Default Address, permission file,
 *  shebang, isi log, dan — kalau server mengizinkan — mencoba menjalankan pipe
 *  script dengan email contoh, persis seperti yang Exim lakukan.
 *
 *  ⚠️  HAPUS FILE INI SETELAH SELESAI DIAGNOSA.
 */

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

/**
 * Cari .env. File ini bisa mendarat di public/ milik project, atau di docroot
 * terpisah (public_html/<subdomain>) yang bukan bagian dari project. Jadi
 * jangan tebak satu path — telusuri ke atas sampai ketemu.
 */
$tried = [];
$envPath = '';
$dir = __DIR__;

for ($i = 0; $i < 6; $i++) {
    $candidate = $dir . '/.env';
    $tried[] = $candidate;

    if (is_readable($candidate)) {
        $envPath = $candidate;
        break;
    }

    // Laravel sejati: ada artisan di sebelah .env
    $parent = dirname($dir);

    if ($parent === $dir) {
        break;
    }

    $dir = $parent;
}

/**
 * Belum ketemu? Lazim di cPanel: docroot subdomain adalah folder tersendiri
 * (public_html/<subdomain>) yang terpisah dari folder project. Jadi cari
 * project Laravel-nya langsung di dalam home directory.
 */
$scanned = [];

if ($envPath === '') {
    $home = getenv('HOME') ?: '';

    if ($home === '' && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $info = @posix_getpwuid(@posix_geteuid());
        $home = $info['dir'] ?? '';
    }

    if ($home === '' && preg_match('#^(/home\d*/[^/]+)/#', __DIR__ . '/', $m)) {
        $home = $m[1];
    }

    if ($home !== '') {
        // Project Laravel = folder yang punya artisan DAN .env
        foreach ((glob($home . '/*/artisan') ?: []) as $artisan) {
            $candidateRoot = dirname($artisan);
            $candidateEnv = $candidateRoot . '/.env';

            if (!is_readable($candidateEnv)) {
                continue;
            }

            $hasPipe = is_file($candidateRoot . '/deploy/cpanel-mail-pipe.php');
            $scanned[] = ['root' => $candidateRoot, 'pipe' => $hasPipe];

            // Yang punya pipe script menang; selain itu pakai yang pertama
            if ($hasPipe || $envPath === '') {
                $envPath = $candidateEnv;
            }

            if ($hasPipe) {
                break;
            }
        }
    }
}

$env = [];

if ($envPath !== '') {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
            // \r ikut terbawa kalau .env disimpan dengan line ending Windows
            $env[$m[1]] = trim($m[2], " \t\r\n\"'");
        }
    }
}

$expected = $env['DEPLOY_TOKEN'] ?? '';

if ($expected === '') {
    http_response_code(503);

    echo "TIDAK BISA MEMBACA DEPLOY_TOKEN\n";
    echo str_repeat('=', 64) . "\n\n";
    echo "File ini ada di:\n    " . __DIR__ . "\n\n";
    echo ".env dicari di (urut dari terdekat):\n";

    foreach ($tried as $t) {
        $status = is_file($t) ? (is_readable($t) ? 'ADA, terbaca' : 'ADA tapi TIDAK TERBACA (cek permission)') : 'tidak ada';
        echo "    [{$status}] {$t}\n";
    }

    if ($scanned !== []) {
        echo "\nProject Laravel yang ketemu di home directory:\n";

        foreach ($scanned as $s) {
            echo '    ' . $s['root'] . ($s['pipe'] ? '   (punya deploy/cpanel-mail-pipe.php)' : '') . "\n";
        }
    }

    echo "\n";

    if ($envPath === '') {
        echo "Kesimpulan: .env tidak ketemu di mana pun.\n";
        echo "Tidak ada folder di home directory yang berisi artisan + .env.\n";
        echo "Pastikan project Laravel-nya ada langsung di bawah home,\n";
        echo "misal /home/<user>/nama_project/\n";
    } else {
        echo "Kesimpulan: .env ketemu di {$envPath},\n";
        echo "tapi tidak ada baris DEPLOY_TOKEN yang terbaca di dalamnya.\n";
        echo "Pastikan barisnya persis: DEPLOY_TOKEN=nilai (tanpa spasi sebelum =).\n";
    }

    exit;
}

if (!hash_equals($expected, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit("Token salah.\n");
}

function section(string $title): void
{
    echo "\n" . str_repeat('=', 64) . "\n{$title}\n" . str_repeat('=', 64) . "\n";
}

function yn(bool $ok, string $yes, string $no): string
{
    return ($ok ? '[OK]    ' : '[MASALAH] ') . ($ok ? $yes : $no);
}

// Project root = folder tempat .env berada, bukan tebakan dari __DIR__
$projectRoot = dirname($envPath);
$pipePath = $projectRoot . '/deploy/cpanel-mail-pipe.php';
$logPath = $projectRoot . '/deploy/mail-pipe.log';

echo "MAIL CHECK — " . date('Y-m-d H:i:s') . "\n";
echo "File diagnosa : " . __DIR__ . "\n";
echo ".env ketemu di: {$envPath}\n";

if (dirname(__DIR__) !== $projectRoot) {
    echo "\n[PERHATIAN] File ini TIDAK berada di public/ milik project.\n";
    echo "            Docroot dan project terpisah — itu wajar di cPanel,\n";
    echo "            tapi berarti public/index.php sudah dimodifikasi.\n";
}

// ---------------------------------------------------------------------------
section('1. PATH UNTUK DEFAULT ADDRESS');

$home = getenv('HOME') ?: '';

if ($home === '' && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
    $info = @posix_getpwuid(posix_geteuid());
    $home = $info['dir'] ?? '';
}

// Fallback: tebak dari /home/<user>/...
if ($home === '' && preg_match('#^(/home\d*/[^/]+)/#', $projectRoot . '/', $m)) {
    $home = $m[1];
}

echo "Folder project : {$projectRoot}\n";
echo "Home directory : " . ($home !== '' ? $home : '(tidak terdeteksi)') . "\n";

$relative = '';

if ($home !== '' && str_starts_with($projectRoot, $home)) {
    $relative = ltrim(substr($projectRoot, strlen($home)), '/');
}

echo "\n>>> Isi field 'Pipe to a Program' di cPanel dengan PERSIS ini:\n\n";

if ($relative !== '') {
    echo "    " . $relative . "/deploy/cpanel-mail-pipe.php\n";
} else {
    echo "    (home tidak terdeteksi — pakai path absolut di bawah)\n";
    echo "    " . $pipePath . "\n";
}

// ---------------------------------------------------------------------------
section('2. FILE PIPE SCRIPT');

if (!is_file($pipePath)) {
    echo yn(false, '', "File TIDAK ADA di {$pipePath}") . "\n";
    echo "       Upload deploy/cpanel-mail-pipe.php dulu.\n";
} else {
    echo yn(true, "File ada: {$pipePath}", '') . "\n";

    $perms = substr(sprintf('%o', fileperms($pipePath)), -4);
    $executable = (fileperms($pipePath) & 0111) !== 0;
    echo yn($executable, "Permission {$perms} (executable)", "Permission {$perms} — TIDAK executable, set ke 0755") . "\n";

    $firstLine = '';
    $fh = @fopen($pipePath, 'r');
    if ($fh) {
        $firstLine = rtrim((string) fgets($fh));
        fclose($fh);
    }

    echo "\nBaris pertama (shebang):\n    {$firstLine}\n\n";

    if (!str_starts_with($firstLine, '#!')) {
        echo yn(false, '', 'Baris pertama BUKAN shebang. Harus diawali #!') . "\n";
    } else {
        $binary = trim(preg_replace('/^#!\s*/', '', $firstLine));
        $binary = preg_split('/\s+/', $binary)[0];

        $exists = @is_file($binary);
        echo yn($exists, "Binary PHP ada: {$binary}", "Binary PHP TIDAK ADA: {$binary}") . "\n";

        if (!$exists) {
            echo "\n    Kandidat yang tersedia di server ini:\n";
            $candidates = array_merge(
                ['/usr/local/bin/php', '/usr/bin/php'],
                glob('/opt/cpanel/ea-php*/root/usr/bin/php') ?: [],
                glob('/opt/alt/php*/usr/bin/php') ?: []
            );
            $any = false;
            foreach ($candidates as $c) {
                if (@is_file($c)) {
                    $any = true;
                    echo "      {$c}\n";
                }
            }
            if (!$any) {
                echo "      (tidak ada yang terdeteksi)\n";
            }
        }
    }
}

// ---------------------------------------------------------------------------
section('3. KONFIGURASI .env');

$appUrl = $env['APP_URL'] ?? '';
$secret = $env['TEMPMAIL_WEBHOOK_SECRET'] ?? '';
$domains = $env['TEMPMAIL_DOMAINS'] ?? '';

echo yn($appUrl !== '', "APP_URL = {$appUrl}", 'APP_URL kosong — pipe tidak bisa menyusun URL webhook') . "\n";

if ($appUrl !== '' && !str_starts_with($appUrl, 'https://')) {
    echo "[PERHATIAN] APP_URL bukan https:// — sebaiknya pakai https.\n";
}

echo yn($secret !== '', 'TEMPMAIL_WEBHOOK_SECRET terisi (' . strlen($secret) . ' karakter)', 'TEMPMAIL_WEBHOOK_SECRET KOSONG') . "\n";
echo yn($domains !== '', "TEMPMAIL_DOMAINS = {$domains}", 'TEMPMAIL_DOMAINS kosong') . "\n";
echo "\nURL webhook yang akan dipakai pipe:\n    " . rtrim($appUrl, '/') . "/api/v1/temp-mail/inbound\n";

// ---------------------------------------------------------------------------
section('4. LOG PIPE');

if (!is_file($logPath)) {
    echo "File log BELUM ADA: {$logPath}\n\n";
    echo "Artinya pipe script BELUM PERNAH dipanggil Exim sama sekali.\n";
    echo "Penyebab tersering: path di Default Address salah, file belum 0755,\n";
    echo "shebang salah, atau Email Routing masih Remote Mail Exchanger.\n";
} else {
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    echo 'Jumlah baris: ' . count($lines) . "\n\n";
    foreach (array_slice($lines, -25) as $line) {
        echo "  {$line}\n";
    }
}

// ---------------------------------------------------------------------------
section('5. SIMULASI EMAIL MASUK');

$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

if (in_array('proc_open', $disabled, true) || !function_exists('proc_open')) {
    echo "Tidak bisa disimulasikan: proc_open dimatikan di server ini.\n";
    echo "Lewati bagian ini, andalkan hasil bagian 1-4.\n";
} elseif (!is_file($pipePath)) {
    echo "Dilewati: file pipe tidak ada.\n";
} else {
    $sampleTo = 'mailcheck.probe@' . trim(explode(',', $domains)[0] ?? 'example.com');

    $raw = "X-Original-To: {$sampleTo}\r\n"
        . "From: Mail Check <mailcheck@diagnostik.local>\r\n"
        . "Subject: Simulasi dari _mailcheck.php\r\n"
        . "Content-Type: text/plain; charset=\"UTF-8\"\r\n"
        . "\r\n"
        . "Ini email simulasi.\r\n";

    echo "Menjalankan pipe script dengan email contoh ke:\n    {$sampleTo}\n";
    echo "(alamat ini sengaja TIDAK digenerate, jadi hasil yang BENAR adalah\n";
    echo " 'Diabaikan, inbox belum ada' — itu membuktikan pipe + webhook nyambung)\n\n";

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = @proc_open([PHP_BINARY, $pipePath], $descriptors, $pipes);

    if (!is_resource($process)) {
        echo "[MASALAH] Gagal menjalankan proses.\n";
    } else {
        fwrite($pipes[0], $raw);
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exit = proc_close($process);

        echo 'Exit code : ' . $exit . ($exit === 0 ? '  (benar, Exim tidak akan bounce)' : '  (MASALAH, Exim akan bounce email!)') . "\n";

        if (trim($stdout) !== '') {
            echo "stdout    : " . trim($stdout) . "\n";
        }

        if (trim($stderr) !== '') {
            echo "stderr    : " . trim($stderr) . "\n";
        }

        if (is_file($logPath)) {
            $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $last = end($lines);
            echo "\nBaris log terakhir:\n    " . ($last !== false ? $last : '(kosong)') . "\n";

            if ($last !== false && str_contains((string) $last, 'GAGAL curl')) {
                echo "\n    CATATAN: 'GAGAL curl' saat simulasi kadang cuma efek samping,\n";
                echo "    karena request ini sendiri sedang memakai worker web dan pipe\n";
                echo "    mencoba memanggil balik server yang sama. Kalau bagian 1-4\n";
                echo "    semua [OK], abaikan ini dan tes dengan email sungguhan.\n";
            }
        }
    }
}

section('SELESAI');
echo "⚠️  HAPUS public/_mailcheck.php lewat File Manager setelah selesai.\n";
