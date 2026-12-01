<?php

namespace App\Services;

use App\Models\Email;
use App\Models\TempMail;
use App\Models\TempMailMessage;
use Illuminate\Support\Str;

class TempMailService
{
    /**
     * Daftar domain yang boleh dipakai (dari .env TEMPMAIL_DOMAINS, pisah koma)
     */
    public function domains(): array
    {
        $domains = config('services.tempmail.domains', []);

        return array_values(array_filter((array) $domains));
    }

    /**
     * Generate username human-like: budi.pratama42
     */
    public function randomUsername(): string
    {
        $firstNames = [
            'andi', 'budi', 'citra', 'dani', 'eka', 'fira', 'gita', 'hana', 'irma', 'joko',
            'kiki', 'lina', 'mira', 'niko', 'oka', 'pita', 'rani', 'sari', 'tari', 'udin',
            'vina', 'wati', 'yogi', 'zara', 'bayu', 'dewi', 'evan', 'faiz', 'gilang', 'hendra',
            'indra', 'jaya', 'kevin', 'laras', 'maya', 'nadia', 'oscar', 'putri', 'reza', 'siska',
            'tono', 'ulfa', 'vera', 'wira', 'yuda', 'zahra', 'arif', 'bella', 'ciko', 'dita',
        ];

        $lastNames = [
            'pratama', 'santoso', 'wijaya', 'kusuma', 'rahayu', 'saputra', 'wibowo', 'nugroho',
            'hidayat', 'setiawan', 'lestari', 'purnama', 'hasanah', 'maulana', 'fitriani',
            'susanto', 'kurniawan', 'nuraini', 'ramadan', 'hartono', 'prastowo', 'andriani',
            'mahendra', 'sulistyo', 'oktavia', 'permana', 'yuliana', 'fahrizal', 'anggraeni', 'suryana',
        ];

        $first = $firstNames[array_rand($firstNames)];
        $last = $lastNames[array_rand($lastNames)];
        $num = random_int(10, 99);

        return "{$first}.{$last}{$num}";
    }

    /**
     * Bikin temp mail baru
     */
    public function generate(
        ?string $username = null,
        ?string $domain = null,
        ?string $keterangan = null,
        ?string $sourceUser = null,
        string $source = 'dashboard'
    ): TempMail {
        $domains = $this->domains();
        $domain = $domain ?: ($domains[0] ?? 'tempmail.local');
        $username = $username ?: $this->randomUsername();

        return TempMail::create([
            'email' => $username . '@' . $domain,
            'token' => Str::random(32),
            'keterangan' => $keterangan,
            'source' => $source,
            'source_user' => $sourceUser,
        ]);
    }

    /**
     * Semua temp mail (terbaru dulu) + jumlah pesan masuk
     */
    public function list(): \Illuminate\Database\Eloquent\Collection
    {
        return TempMail::withCount('messages')->latest('id')->get();
    }

    /**
     * Cari temp mail by email address
     */
    public function findByEmail(string $email): ?TempMail
    {
        return TempMail::where('email', trim($email))->first();
    }

    /**
     * Tambah pesan ke inbox temp mail (manual / webhook)
     */
    public function addMessage(TempMail $tempMail, array $data): TempMailMessage
    {
        return $tempMail->messages()->create([
            'sender' => $data['sender'],
            'subject' => $data['subject'] ?? null,
            'text_body' => $data['text_body'] ?? null,
            'html_body' => $data['html_body'] ?? null,
            'received_at' => $data['received_at'] ?? now(),
        ]);
    }

    /**
     * Terima email masuk dari mail server (Haraka / Postfix / cPanel / SES).
     *
     * Payload: { to, from, subject, textBody, htmlBody }
     *
     * @return array{success: bool, message: string, data: TempMailMessage|null}
     */
    public function inbound(array $payload): array
    {
        $to = trim((string) ($payload['to'] ?? ''));
        $from = trim((string) ($payload['from'] ?? ''));

        if ($to === '' || $from === '') {
            return ['success' => false, 'message' => 'Field "to" dan "from" wajib diisi.', 'data' => null];
        }

        $tempMail = $this->findByEmail($to);

        if (!$tempMail) {
            return ['success' => false, 'message' => "Inbox tidak ditemukan: {$to}", 'data' => null];
        }

        $message = $this->addMessage($tempMail, [
            'sender' => $from,
            'subject' => $payload['subject'] ?? null,
            'text_body' => $payload['textBody'] ?? null,
            'html_body' => $payload['htmlBody'] ?? null,
        ]);

        return [
            'success' => true,
            'message' => "✅ Email masuk untuk {$to}\n📨 Dari: {$from}\n📌 {$message->subject}",
            'data' => $message,
        ];
    }

    /**
     * Simpan temp mail ke menu Email (password encrypted)
     */
    public function saveToEmail(TempMail $tempMail, string $password, ?string $keterangan = null): Email
    {
        return Email::create([
            'akun' => $tempMail->email,
            'password' => $password,
            'keterangan' => $keterangan ?: ($tempMail->keterangan ?: 'Dari temp mail'),
            'source' => 'dashboard',
            'source_user' => $tempMail->source_user,
        ]);
    }

    /**
     * Hapus temp mail (pesan ikut kehapus)
     */
    public function destroy(TempMail $tempMail): void
    {
        $tempMail->delete();
    }
}
