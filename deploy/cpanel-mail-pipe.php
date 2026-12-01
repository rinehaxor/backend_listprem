#!/usr/local/bin/php -q
<?php
/**
 * cPanel / Exim mail pipe -> webhook Temp Mail.
 *
 * Pasang di cPanel: Email > Default Address (atau Forwarders > Pipe to a Program)
 * dengan path relatif ke home, misal: deploy/cpanel-mail-pipe.php
 * Wajib chmod 755 dan baris shebang di atas harus menunjuk ke binary PHP cPanel
 * (kalau nggak punya Terminal, path PHP CLI dilaporkan oleh public/_deploy.php).
 *
 * Secret dan URL dibaca dari .env project, jadi NGGAK ADA yang perlu diedit
 * di file ini selain baris shebang. Satu sumber kebenaran: .env.
 *
 * Exit code WAJIB 0 — kalau non-zero Exim akan bounce email ke pengirim.
 */

// ====== KONFIGURASI ======
const ENV_PATH = __DIR__ . '/../.env';
const LOG_FILE = __DIR__ . '/mail-pipe.log';

// Kosongkan untuk pakai APP_URL dari .env. Isi manual kalau webhook-nya
// ada di domain lain, atau mau tembak langsung ke 127.0.0.1 biar nggak
// keluar-masuk internet.
const WEBHOOK_URL_OVERRIDE = '';
// =========================

/**
 * Baca satu nilai dari .env tanpa perlu bootstrap Laravel.
 * Pipe ini dipanggil tiap email masuk, jadi harus ringan.
 */
function env_value(string $key, string $default = ''): string
{
    static $values = null;

    if ($values === null) {
        $values = [];

        if (is_readable(ENV_PATH)) {
            $lines = file(ENV_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

            foreach ($lines as $line) {
                if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
                    $values[$m[1]] = trim($m[2], " \t\"'");
                }
            }
        }
    }

    $value = $values[$key] ?? $default;

    return $value === '' ? $default : $value;
}

function webhook_url(): string
{
    if (WEBHOOK_URL_OVERRIDE !== '') {
        return WEBHOOK_URL_OVERRIDE;
    }

    $base = rtrim(env_value('APP_URL'), '/');

    return $base === '' ? '' : $base . '/api/v1/temp-mail/inbound';
}

function pipe_log(string $message): void
{
    // Tulisan pertama mencatat versi PHP yang dipakai Exim lewat shebang.
    // Tanpa akses Terminal, ini satu-satunya cara memastikannya.
    if (!is_file(LOG_FILE)) {
        @file_put_contents(
            LOG_FILE,
            '[' . date('Y-m-d H:i:s') . '] pipe aktif - PHP ' . PHP_VERSION . ' @ ' . PHP_BINARY . "\n",
            FILE_APPEND
        );
    }

    @file_put_contents(LOG_FILE, '[' . date('Y-m-d H:i:s') . "] {$message}\n", FILE_APPEND);
}

/** Decode body sesuai Content-Transfer-Encoding */
function decode_body(string $body, string $encoding): string
{
    // Sengaja pakai switch, bukan match(): shebang bisa saja menunjuk PHP 7.x
    // dan match() akan bikin syntax error sebelum script sempat menulis log.
    switch (strtolower(trim($encoding))) {
        case 'base64':
            return (string) base64_decode($body, false);
        case 'quoted-printable':
            return (string) quoted_printable_decode($body);
        default:
            return $body;
    }
}

/** Pisah header dan body, sekalian unfold header multi-baris */
function split_message(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    $parts = preg_split('/\n\s*\n/', $raw, 2);
    $headerBlock = preg_replace('/\n[ \t]+/', ' ', $parts[0] ?? '');
    $body = $parts[1] ?? '';

    $headers = [];
    foreach (explode("\n", (string) $headerBlock) as $line) {
        if (strpos($line, ':') === false) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $name = strtolower(trim($name));
        // header yang sama bisa muncul berkali-kali (Received, Delivered-To)
        $headers[$name][] = trim($value);
    }

    return [$headers, $body];
}

function header_first(array $headers, string $name): ?string
{
    return $headers[strtolower($name)][0] ?? null;
}

/** Ambil text/plain dan text/html dari body (handle multipart berlapis) */
function extract_bodies(array $headers, string $body): array
{
    $contentType = header_first($headers, 'content-type') ?? 'text/plain';
    $encoding = header_first($headers, 'content-transfer-encoding') ?? '7bit';

    if (preg_match('/boundary="?([^";\s]+)"?/i', $contentType, $m)) {
        $boundary = $m[1];
        $chunks = preg_split('/\n?--' . preg_quote($boundary, '/') . '(--)?\n?/', $body);
        $text = null;
        $html = null;

        foreach ($chunks as $chunk) {
            $chunk = trim($chunk, "\n");
            if ($chunk === '' || $chunk === '--') {
                continue;
            }
            [$subHeaders, $subBody] = split_message($chunk);
            if ($subHeaders === []) {
                continue;
            }
            $found = extract_bodies($subHeaders, $subBody);
            if ($text === null) {
                $text = $found['text'];
            }

            if ($html === null) {
                $html = $found['html'];
            }
        }

        return ['text' => $text, 'html' => $html];
    }

    $decoded = decode_body($body, $encoding);

    if (preg_match('/charset="?([^";\s]+)"?/i', $contentType, $cs)) {
        $charset = strtoupper($cs[1]);
        if ($charset !== 'UTF-8' && $charset !== 'US-ASCII') {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $decoded);
            if ($converted !== false) {
                $decoded = $converted;
            }
        }
    }

    if (stripos($contentType, 'text/html') !== false) {
        return ['text' => null, 'html' => $decoded];
    }

    if (stripos($contentType, 'text/') !== false) {
        return ['text' => $decoded, 'html' => null];
    }

    // attachment / tipe lain -> abaikan
    return ['text' => null, 'html' => null];
}

/** Ambil alamat email bersih dari "Nama <a@b.com>" */
function clean_address(?string $value): string
{
    if (!$value) {
        return '';
    }
    if (preg_match('/<([^>]+)>/', $value, $m)) {
        return strtolower(trim($m[1]));
    }

    return strtolower(trim($value));
}

$raw = stream_get_contents(STDIN);

if (!is_string($raw) || trim($raw) === '') {
    pipe_log('Pesan kosong, diabaikan.');
    exit(0);
}

[$headers, $body] = split_message($raw);

// Default Address nangkap semua alamat, jadi penerima asli ada di header ini.
// To: bisa salah kalau email dikirim ke BCC / alias.
$to = '';
foreach (['x-original-to', 'delivered-to', 'envelope-to', 'to'] as $candidate) {
    $to = clean_address(header_first($headers, $candidate));
    if ($to !== '') {
        break;
    }
}

$from = clean_address(header_first($headers, 'from'));
$subject = header_first($headers, 'subject') ?? '';

if ($subject !== '') {
    $decodedSubject = @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
    if ($decodedSubject !== false) {
        $subject = $decodedSubject;
    }
}

if ($to === '' || $from === '') {
    pipe_log("Lewat: to/from tidak terbaca (to='{$to}', from='{$from}')");
    exit(0);
}

$url = webhook_url();
$secret = env_value('TEMPMAIL_WEBHOOK_SECRET');

if ($url === '' || $secret === '') {
    pipe_log(
        'Lewat: konfigurasi belum lengkap. '
        . 'Pastikan APP_URL dan TEMPMAIL_WEBHOOK_SECRET ada di ' . ENV_PATH
        . " (url='{$url}', secret=" . ($secret === '' ? 'kosong' : 'ada') . ')'
    );
    exit(0);
}

$bodies = extract_bodies($headers, $body);

$payload = json_encode([
    'to' => $to,
    'from' => $from,
    // kolom subject di DB cuma string(255)
    'subject' => mb_substr($subject, 0, 255),
    'textBody' => $bodies['text'],
    'htmlBody' => $bodies['html'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-TempMail-Secret: ' . $secret,
    ],
]);

$response = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($response === false) {
    pipe_log("GAGAL curl untuk {$to}: {$error}");
    exit(0);
}

// 404 = alamat belum pernah di-generate, itu normal (default address nangkap semua)
if ($status === 200 || $status === 201) {
    pipe_log("OK {$to} <- {$from} ({$status})");
} elseif ($status === 404) {
    pipe_log("Diabaikan, inbox belum ada: {$to}");
} else {
    pipe_log("HTTP {$status} untuk {$to}: " . substr((string) $response, 0, 300));
}

exit(0);
