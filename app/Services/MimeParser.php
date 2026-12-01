<?php

namespace App\Services;

/**
 * Parser email mentah (RFC 822 / MIME).
 *
 * Dipakai endpoint /api/v1/temp-mail/inbound-raw, yang menerima email utuh
 * dari Cloudflare Email Worker. Logikanya diangkat dari
 * deploy/cpanel-mail-pipe.php yang sudah teruji di lapangan.
 *
 * Sengaja tanpa dependency eksternal: shared hosting sering tidak punya
 * ext-mailparse, dan menambah paket Composer berarti vendor/ harus
 * di-upload ulang.
 */
class MimeParser
{
    /**
     * Batas kedalaman multipart, supaya email berlapis-lapis (atau dibuat
     * jahat) tidak bikin rekursi tak berujung.
     */
    private const MAX_DEPTH = 10;

    /**
     * @return array{to: string, from: string, subject: string, text: ?string, html: ?string}
     */
    public function parse(string $raw): array
    {
        [$headers, $body] = $this->splitMessage($raw);

        $to = '';

        // Penerima asli ada di header ini kalau email lewat catch-all.
        // To: bisa salah untuk BCC atau alias.
        foreach (['x-original-to', 'delivered-to', 'envelope-to', 'to'] as $candidate) {
            $to = $this->cleanAddress($this->headerFirst($headers, $candidate));

            if ($to !== '') {
                break;
            }
        }

        $bodies = $this->extractBodies($headers, $body);

        return [
            'to' => $to,
            'from' => $this->cleanAddress($this->headerFirst($headers, 'from')),
            'subject' => $this->decodeSubject($this->headerFirst($headers, 'subject') ?? ''),
            'text' => $bodies['text'],
            'html' => $bodies['html'],
        ];
    }

    /**
     * Pisah header dan body, sekalian unfold header yang dilanjut ke baris
     * berikutnya dengan spasi/tab.
     *
     * @return array{0: array<string, array<int, string>>, 1: string}
     */
    private function splitMessage(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $parts = preg_split('/\n\s*\n/', $raw, 2);
        $headerBlock = preg_replace('/\n[ \t]+/', ' ', $parts[0] ?? '');
        $body = $parts[1] ?? '';

        $headers = [];

        foreach (explode("\n", (string) $headerBlock) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            // Header yang sama bisa muncul berkali-kali (Received, Delivered-To)
            $headers[strtolower(trim($name))][] = trim($value);
        }

        return [$headers, $body];
    }

    /**
     * @param array<string, array<int, string>> $headers
     */
    private function headerFirst(array $headers, string $name): ?string
    {
        return $headers[strtolower($name)][0] ?? null;
    }

    /**
     * Ambil text/plain dan text/html, menelusuri multipart berlapis.
     *
     * @param array<string, array<int, string>> $headers
     * @return array{text: ?string, html: ?string}
     */
    private function extractBodies(array $headers, string $body, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            return ['text' => null, 'html' => null];
        }

        $contentType = $this->headerFirst($headers, 'content-type') ?? 'text/plain';
        $encoding = $this->headerFirst($headers, 'content-transfer-encoding') ?? '7bit';

        if (preg_match('/boundary="?([^";\s]+)"?/i', $contentType, $m)) {
            $chunks = preg_split('/\n?--' . preg_quote($m[1], '/') . '(--)?\n?/', $body);

            $text = null;
            $html = null;

            foreach ($chunks as $chunk) {
                $chunk = trim($chunk, "\n");

                if ($chunk === '' || $chunk === '--') {
                    continue;
                }

                [$subHeaders, $subBody] = $this->splitMessage($chunk);

                if ($subHeaders === []) {
                    continue;
                }

                $found = $this->extractBodies($subHeaders, $subBody, $depth + 1);

                $text ??= $found['text'];
                $html ??= $found['html'];
            }

            return ['text' => $text, 'html' => $html];
        }

        $decoded = $this->decodeBody($body, $encoding);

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

        // Attachment atau tipe lain — diabaikan
        return ['text' => null, 'html' => null];
    }

    private function decodeBody(string $body, string $encoding): string
    {
        return match (strtolower(trim($encoding))) {
            'base64' => (string) base64_decode($body, false),
            'quoted-printable' => (string) quoted_printable_decode($body),
            default => $body,
        };
    }

    /**
     * Subject sering di-encode RFC 2047: =?UTF-8?B?...?=
     */
    private function decodeSubject(string $subject): string
    {
        if ($subject === '') {
            return '';
        }

        $decoded = @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? $subject : $decoded;
    }

    /**
     * "Nama <a@b.com>" -> "a@b.com"
     */
    private function cleanAddress(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (preg_match('/<([^>]+)>/', $value, $m)) {
            return strtolower(trim($m[1]));
        }

        return strtolower(trim($value));
    }
}
