<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TempMail;
use App\Services\MimeParser;
use App\Services\TempMailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TempMailController extends Controller
{
    public function __construct(
        protected TempMailService $service
    ) {}

    /**
     * Bandingkan secret webhook tanpa membocorkan panjangnya lewat timing.
     */
    protected function secretValid(Request $request): bool
    {
        $given = (string) $request->header('X-TempMail-Secret');
        $expected = (string) config('services.tempmail.webhook_secret');

        return $given !== '' && $expected !== '' && hash_equals($expected, $given);
    }

    /**
     * GET /api/v1/temp-mails — Semua temp mail
     */
    public function index(): JsonResponse
    {
        $mails = $this->service->list();

        if ($mails->isEmpty()) {
            return response()->json([
                'success' => true,
                'message' => '📭 Belum ada temp mail.',
                'data' => [],
            ]);
        }

        $lines = [];
        $no = 1;
        foreach ($mails as $mail) {
            $lines[] = "{$no}. {$mail->email} | {$mail->messages_count} pesan"
                . ($mail->keterangan ? " | {$mail->keterangan}" : '')
                . " (ID: {$mail->id})";
            $no++;
        }

        return response()->json([
            'success' => true,
            'message' => "📧 Semua Temp Mail\n" . implode("\n", $lines) . "\n\nTotal: " . count($mails) . " temp mail",
            'data' => $mails,
        ]);
    }

    /**
     * GET /api/v1/temp-mails/domains — Domain yang bisa dipakai
     */
    public function domains(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Domain tersedia: ' . implode(', ', $this->service->domains()),
            'data' => $this->service->domains(),
        ]);
    }

    /**
     * POST /api/v1/temp-mails — Generate temp mail baru
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'domain' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'source_user' => ['nullable', 'string', 'max:255'],
        ]);

        if ($request->domain && !in_array($request->domain, $this->service->domains(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'Domain tidak valid. Domain tersedia: ' . implode(', ', $this->service->domains()),
            ], 422);
        }

        $tempMail = $this->service->generate(
            username: $request->username ?: null,
            domain: $request->domain ?: null,
            keterangan: $request->keterangan ?: null,
            sourceUser: $request->source_user ?? $request->api_key_name,
            source: $request->api_key_platform ?? 'dashboard',
        );

        return response()->json([
            'success' => true,
            'message' => "✅ Temp mail dibuat\n📧 {$tempMail->email}\n🆔 ID: {$tempMail->id}",
            'data' => $tempMail,
        ], 201);
    }

    /**
     * GET /api/v1/temp-mails/{id} — Detail temp mail + isi inbox
     */
    public function show(int $id): JsonResponse
    {
        $tempMail = TempMail::with('messages')->findOrFail($id);

        $lines = [];
        $no = 1;
        foreach ($tempMail->messages as $message) {
            $lines[] = "{$no}. {$message->sender} | {$message->subject}"
                . " (" . optional($message->received_at)->format('d/m/Y H:i') . ")";
            $no++;
        }

        $message = $lines
            ? "📬 Isi inbox {$tempMail->email}\n" . implode("\n", $lines)
            : "📭 Inbox {$tempMail->email} masih kosong.";

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $tempMail,
        ]);
    }

    /**
     * POST /api/v1/temp-mails/{id}/messages — Tambah pesan manual (testing)
     */
    public function storeMessage(Request $request, int $id): JsonResponse
    {
        $tempMail = TempMail::findOrFail($id);

        $request->validate([
            'sender' => 'required|string|max:255',
            'subject' => 'nullable|string|max:255',
            'body' => 'nullable|string',
            'html' => 'nullable|string',
        ]);

        $message = $this->service->addMessage($tempMail, [
            'sender' => $request->sender,
            'subject' => $request->subject,
            'text_body' => $request->body,
            'html_body' => $request->html,
        ]);

        return response()->json([
            'success' => true,
            'message' => "✅ Pesan ditambahkan ke {$tempMail->email}\n📨 Dari: {$message->sender}\n📌 {$message->subject}",
            'data' => $message,
        ], 201);
    }

    /**
     * PUT /api/v1/temp-mails/{id} — Edit keterangan
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $tempMail = TempMail::findOrFail($id);

        $request->validate([
            'keterangan' => 'nullable|string|max:255',
        ]);

        $tempMail->update(['keterangan' => $request->keterangan]);

        return response()->json([
            'success' => true,
            'message' => "✏️ Temp mail #{$id} diupdate",
            'data' => $tempMail,
        ]);
    }

    /**
     * DELETE /api/v1/temp-mails/{id} — Hapus temp mail
     */
    public function destroy(int $id): JsonResponse
    {
        $tempMail = TempMail::findOrFail($id);

        $email = $tempMail->email;
        $this->service->destroy($tempMail);

        $remaining = TempMail::count();

        return response()->json([
            'success' => true,
            'message' => "🗑️ Temp mail #{$id} dihapus\n{$email}\n\nSisa {$remaining} temp mail",
        ]);
    }

    /**
     * POST /api/v1/temp-mail/inbound — Webhook email masuk dari mail server.
     *
     * Tidak pakai API key. Wajib header X-TempMail-Secret.
     * Payload: { to, from, subject, textBody, htmlBody }
     */
    public function inbound(Request $request): JsonResponse
    {
        if (!$this->secretValid($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook secret. Set X-TempMail-Secret header.',
            ], 401);
        }

        $request->validate([
            'to' => 'required|string|max:255',
            'from' => 'required|string|max:255',
            'subject' => 'nullable|string|max:255',
            'textBody' => 'nullable|string',
            'htmlBody' => 'nullable|string',
        ]);

        $result = $this->service->inbound($request->only(['to', 'from', 'subject', 'textBody', 'htmlBody']));

        return response()->json($result, $result['success'] ? 200 : 404);
    }

    /**
     * POST /api/v1/temp-mail/inbound-raw — Webhook email mentah (MIME utuh).
     *
     * Dipakai Cloudflare Email Worker, yang mengirim pesan apa adanya karena
     * Worker tidak mem-parse MIME. Body request = isi email mentah.
     *
     * Header wajib:
     *   X-TempMail-Secret  secret webhook
     * Header opsional (lebih dipercaya daripada hasil parsing header email,
     * karena ini berasal dari envelope SMTP):
     *   X-TempMail-To      penerima
     *   X-TempMail-From    pengirim
     */
    public function inboundRaw(Request $request, MimeParser $parser): JsonResponse
    {
        if (!$this->secretValid($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook secret. Set X-TempMail-Secret header.',
            ], 401);
        }

        $raw = $request->getContent();

        if (trim($raw) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Body kosong. Kirim email mentah sebagai body request.',
            ], 422);
        }

        $parsed = $parser->parse($raw);

        // Envelope dari Worker menang atas header di dalam email
        $to = trim((string) $request->header('X-TempMail-To')) ?: $parsed['to'];
        $from = trim((string) $request->header('X-TempMail-From')) ?: $parsed['from'];

        $result = $this->service->inbound([
            'to' => strtolower($to),
            'from' => strtolower($from),
            'subject' => mb_substr($parsed['subject'], 0, 255),
            'textBody' => $parsed['text'],
            'htmlBody' => $parsed['html'],
        ]);

        return response()->json($result, $result['success'] ? 200 : 404);
    }
}
