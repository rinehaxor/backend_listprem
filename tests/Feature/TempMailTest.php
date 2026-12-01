<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Services\TempMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TempMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tempmail.domains' => ['tempmail.local', 'sansmail.temp'],
            'services.tempmail.webhook_secret' => 'rahasia-webhook',
        ]);
    }

    protected function apiKey(string $key = 'test-key-123456'): ApiKey
    {
        return ApiKey::create([
            'name' => 'Test Bot',
            'key' => $key,
            'platform' => 'telegram',
            'is_active' => true,
        ]);
    }

    public function test_generate_temp_mail(): void
    {
        $mail = app(TempMailService::class)->generate(
            username: 'budi.pratama42',
            domain: 'tempmail.local',
            keterangan: 'buat daftar app',
            sourceUser: 'Ahmad',
        );

        $this->assertSame('budi.pratama42@tempmail.local', $mail->email);
        $this->assertSame('buat daftar app', $mail->keterangan);
        $this->assertSame('dashboard', $mail->source);
        $this->assertDatabaseHas('temp_mails', ['email' => 'budi.pratama42@tempmail.local']);
    }

    public function test_generate_temp_mail_auto_username(): void
    {
        $mail = app(TempMailService::class)->generate();

        $this->assertMatchesRegularExpression('/^[a-z]+\.[a-z]+\d{2}@(tempmail\.local|sansmail\.temp)$/', $mail->email);
    }

    public function test_random_username_tanpa_karakter_aneh(): void
    {
        $username = app(TempMailService::class)->randomUsername();

        $this->assertMatchesRegularExpression('/^[a-z]+\.[a-z]+\d{2}$/', $username);
    }

    public function test_api_temp_mail_butuh_api_key(): void
    {
        $this->getJson('/api/v1/temp-mails')->assertStatus(401);
    }

    public function test_api_store_temp_mail(): void
    {
        $this->apiKey();

        $response = $this->withHeader('X-API-Key', 'test-key-123456')->postJson('/api/v1/temp-mails', [
            'username' => 'sari.dewi99',
            'domain' => 'sansmail.temp',
            'keterangan' => 'test bot',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'sari.dewi99@sansmail.temp');

        $id = $response->json('data.id');

        $this->withHeader('X-API-Key', 'test-key-123456')
            ->getJson("/api/v1/temp-mails/{$id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'sari.dewi99@sansmail.temp');
    }

    public function test_api_store_tolak_domain_tidak_valid(): void
    {
        $this->apiKey();

        $this->withHeader('X-API-Key', 'test-key-123456')->postJson('/api/v1/temp-mails', [
            'domain' => 'bukan-domain.com',
        ])->assertStatus(422);
    }

    public function test_api_store_tolak_username_kotor(): void
    {
        $this->apiKey();

        $this->withHeader('X-API-Key', 'test-key-123456')->postJson('/api/v1/temp-mails', [
            'username' => 'user name!@#',
        ])->assertStatus(422);
    }

    public function test_api_domains(): void
    {
        $this->apiKey();

        $this->withHeader('X-API-Key', 'test-key-123456')
            ->getJson('/api/v1/temp-mails/domains')
            ->assertOk()
            ->assertJsonPath('data.0', 'tempmail.local');
    }

    public function test_webhook_simpan_pesan_masuk(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'otp.user', domain: 'tempmail.local');

        $this->postJson('/api/v1/temp-mail/inbound', [
            'to' => 'otp.user@tempmail.local',
            'from' => 'noreply@spotify.com',
            'subject' => 'Kode verifikasi kamu',
            'textBody' => 'Kode OTP: 123456',
        ], ['X-TempMail-Secret' => 'rahasia-webhook'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('temp_mail_messages', [
            'sender' => 'noreply@spotify.com',
            'subject' => 'Kode verifikasi kamu',
        ]);

        $this->assertSame(1, $mail->fresh()->messages()->count());
    }

    public function test_webhook_tolak_secret_salah(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'otp.user', domain: 'tempmail.local');

        $this->postJson('/api/v1/temp-mail/inbound', [
            'to' => 'otp.user@tempmail.local',
            'from' => 'noreply@spotify.com',
            'subject' => 'Kode verifikasi',
        ], ['X-TempMail-Secret' => 'salah'])
            ->assertStatus(401);

        $this->assertSame(0, $mail->fresh()->messages()->count());
    }

    public function test_webhook_inbox_tidak_ada(): void
    {
        $this->postJson('/api/v1/temp-mail/inbound', [
            'to' => 'ngawur@tempmail.local',
            'from' => 'noreply@spotify.com',
            'subject' => 'Kode verifikasi',
        ], ['X-TempMail-Secret' => 'rahasia-webhook'])
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_webhook_tanpa_secret(): void
    {
        $this->postJson('/api/v1/temp-mail/inbound', [
            'to' => 'otp.user@tempmail.local',
            'from' => 'noreply@spotify.com',
        ])->assertStatus(401);
    }

    public function test_simpan_ke_email_password_encrypted(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'simpan.user', domain: 'tempmail.local');

        $email = app(TempMailService::class)->saveToEmail($mail, 'rahasia123', 'Dari temp mail');

        $this->assertSame('simpan.user@tempmail.local', $email->akun);
        $this->assertSame('Dari temp mail', $email->keterangan);

        // Accessor decrypt -> password kembali asli
        $this->assertSame('rahasia123', $email->fresh()->password);

        // Di DB tersimpan terenkripsi
        $raw = \DB::table('emails')->where('id', $email->id)->value('password');
        $this->assertNotSame('rahasia123', $raw);
    }

    public function test_hapus_temp_mail_ikut_hapus_pesan(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'hapus.user', domain: 'tempmail.local');

        app(TempMailService::class)->addMessage($mail, ['sender' => 'a@b.com', 'subject' => 'Hi']);

        $messageId = $mail->messages()->first()->id;

        app(TempMailService::class)->destroy($mail);

        $this->assertDatabaseMissing('temp_mails', ['id' => $mail->id]);
        $this->assertDatabaseMissing('temp_mail_messages', ['id' => $messageId]);
    }

    public function test_api_tambah_pesan_manual(): void
    {
        $this->apiKey();
        $mail = app(TempMailService::class)->generate(username: 'manual.user', domain: 'tempmail.local');

        $this->withHeader('X-API-Key', 'test-key-123456')->postJson("/api/v1/temp-mails/{$mail->id}/messages", [
            'sender' => 'noreply@netflix.com',
            'subject' => 'Kode verifikasi',
            'body' => 'Kode: 998877',
        ])->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('temp_mail_messages', ['subject' => 'Kode verifikasi']);
    }

    public function test_api_hapus_temp_mail(): void
    {
        $this->apiKey();
        $mail = app(TempMailService::class)->generate(username: 'del.user', domain: 'tempmail.local');

        $this->withHeader('X-API-Key', 'test-key-123456')
            ->deleteJson("/api/v1/temp-mails/{$mail->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('temp_mails', ['id' => $mail->id]);
    }

    public function test_halaman_temp_mail_butuh_login(): void
    {
        $this->get('/admin/temp-mail')->assertRedirect('/admin/login');
    }

    public function test_halaman_temp_mail_render(): void
    {
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user);

        $this->get('/admin/temp-mail')->assertOk();
    }

    public function test_halaman_temp_mail_bisa_pilih_inbox_dan_simpan_ke_email(): void
    {
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user);

        $mail = app(TempMailService::class)->generate(username: 'pilih.user', domain: 'tempmail.local');

        app(TempMailService::class)->addMessage($mail, [
            'sender' => 'noreply@netflix.com',
            'subject' => 'Kode OTP',
            'text_body' => '123456',
        ]);

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        \Livewire\Livewire::test(\App\Filament\Pages\TempMail::class)
            ->call('selectMail', $mail->id)
            ->assertSee('pilih.user@tempmail.local')
            ->assertSee('Kode OTP')
            ->call('openSaveModal')
            ->assertSet('showSaveModal', true)
            ->set('savePassword', 'rahasia123')
            ->call('saveToEmail')
            ->assertHasNoErrors()
            ->assertSet('showSaveModal', false);

        $this->assertDatabaseHas('emails', [
            'akun' => 'pilih.user@tempmail.local',
            'keterangan' => 'Dari temp mail',
        ]);
    }

    // =====================================================================
    // Paginasi daftar temp mail di dashboard
    // =====================================================================

    /**
     * Buat $jumlah temp mail berurutan: page.user01, page.user02, ...
     * ID makin besar = makin baru, jadi yang terakhir dibuat tampil paling atas.
     */
    protected function seedMails(int $jumlah): void
    {
        $service = app(TempMailService::class);

        for ($i = 1; $i <= $jumlah; $i++) {
            $service->generate(username: sprintf('page.user%02d', $i), domain: 'tempmail.local');
        }
    }

    protected function pageComponent()
    {
        $this->actingAs(\App\Models\User::factory()->create());

        return \Livewire\Livewire::test(\App\Filament\Pages\TempMail::class);
    }

    public function test_daftar_dipaginasi_10_per_halaman(): void
    {
        $this->seedMails(23);

        $mails = $this->pageComponent()->instance()->mails();

        $this->assertSame(10, $mails->count());
        $this->assertSame(23, $mails->total());
        $this->assertSame(3, $mails->lastPage());
        // Terbaru dulu
        $this->assertSame('page.user23@tempmail.local', $mails->first()->email);
    }

    public function test_pindah_halaman_menampilkan_sisanya(): void
    {
        $this->seedMails(23);

        $component = $this->pageComponent()->call('gotoPage', 3);

        $mails = $component->instance()->mails();

        $this->assertSame(3, $mails->count());
        $this->assertSame('page.user03@tempmail.local', $mails->first()->email);
        $this->assertSame('page.user01@tempmail.local', $mails->last()->email);

        $component->assertSee('page.user01@tempmail.local')
            ->assertDontSee('page.user23@tempmail.local');
    }

    public function test_ganti_jumlah_per_halaman(): void
    {
        $this->seedMails(30);

        $component = $this->pageComponent()
            ->call('gotoPage', 2)
            ->set('perPage', 25);

        $mails = $component->instance()->mails();

        // Ganti per halaman -> kembali ke halaman 1
        $this->assertSame(1, $mails->currentPage());
        $this->assertSame(25, $mails->count());
    }

    public function test_per_page_di_luar_pilihan_tidak_dipakai(): void
    {
        $this->seedMails(30);

        // Nilai dari browser bisa diubah sembarangan
        $mails = $this->pageComponent()->set('perPage', 100000)->instance()->mails();

        $this->assertSame(10, $mails->perPage());
    }

    public function test_cari_reset_ke_halaman_pertama(): void
    {
        $this->seedMails(23);

        $mails = $this->pageComponent()
            ->call('gotoPage', 3)
            ->set('search', 'user2')
            ->instance()
            ->mails();

        // user20, user21, user22, user23 -> muat di halaman 1
        $this->assertSame(1, $mails->currentPage());
        $this->assertSame(4, $mails->total());
    }

    public function test_statistik_hitung_semua_bukan_per_halaman(): void
    {
        $this->seedMails(23);

        $mail = \App\Models\TempMail::where('email', 'page.user01@tempmail.local')->first();
        app(TempMailService::class)->addMessage($mail, ['sender' => 'a@b.com', 'text_body' => 'x']);

        $stats = $this->pageComponent()
            ->set('search', 'user2')
            ->instance()
            ->stats();

        // Tidak terpengaruh pencarian maupun halaman
        $this->assertSame(23, $stats['mails']);
        $this->assertSame(1, $stats['messages']);
    }

    public function test_hapus_item_terakhir_di_halaman_terakhir_mundur_satu_halaman(): void
    {
        $this->seedMails(11);

        $component = $this->pageComponent()->call('gotoPage', 2);

        // Halaman 2 cuma berisi page.user01
        $last = \App\Models\TempMail::where('email', 'page.user01@tempmail.local')->first();

        $mails = $component->call('deleteMail', $last->id)->instance()->mails();

        $this->assertSame(1, $mails->currentPage());
        $this->assertSame(10, $mails->count());
    }

    public function test_generate_kembali_ke_halaman_pertama(): void
    {
        $this->seedMails(15);

        $mails = $this->pageComponent()
            ->call('gotoPage', 2)
            ->set('username', 'baru.sekali')
            ->call('generate')
            ->instance()
            ->mails();

        $this->assertSame(1, $mails->currentPage());
        $this->assertSame('baru.sekali@tempmail.local', $mails->first()->email);
    }

    public function test_navigasi_halaman_tampil_kalau_lebih_dari_10(): void
    {
        $this->seedMails(5);
        $this->pageComponent()->assertDontSeeHtml('fi-pagination');

        \App\Models\TempMail::query()->delete();

        $this->seedMails(11);
        $this->pageComponent()->assertSeeHtml('fi-pagination');
    }

    // =====================================================================
    // Webhook email mentah (Cloudflare Email Worker)
    // =====================================================================

    /**
     * Email multipart realistis: subject base64, body quoted-printable,
     * versi HTML base64 — persis bentuk email OTP dari layanan sungguhan.
     */
    protected function rawEmail(string $to = 'otp.user@tempmail.local'): string
    {
        return implode("\r\n", [
            'Return-Path: <noreply@capcut.com>',
            'X-Original-To: ' . $to,
            'Delivered-To: catchall@tempmail.local',
            'From: CapCut <noreply@capcut.com>',
            'Subject: =?UTF-8?B?S29kZSBPVFAgQW5kYSA5OTExMjI=?=',
            'Content-Type: multipart/alternative; boundary="XYZ123"',
            'MIME-Version: 1.0',
            '',
            '--XYZ123',
            'Content-Type: text/plain; charset="UTF-8"',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Kode verifikasi kamu: 991122=0A(berlaku 5 menit)',
            '--XYZ123',
            'Content-Type: text/html; charset="UTF-8"',
            'Content-Transfer-Encoding: base64',
            '',
            'PGI+OTkxMTIyPC9iPg==',
            '--XYZ123--',
            '',
        ]);
    }

    protected function postRaw(string $raw, array $headers = [])
    {
        return $this->call(
            'POST',
            '/api/v1/temp-mail/inbound-raw',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge(['Accept' => 'application/json'], $headers)),
            $raw
        );
    }

    public function test_inbound_raw_parse_email_multipart(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'otp.user', domain: 'tempmail.local');

        $this->postRaw($this->rawEmail(), ['X-TempMail-Secret' => 'rahasia-webhook'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $message = $mail->fresh()->messages()->first();

        $this->assertSame('noreply@capcut.com', $message->sender);
        $this->assertSame('Kode OTP Anda 991122', $message->subject);
        $this->assertStringContainsString('991122', $message->text_body);
        // =0A pada quoted-printable harus jadi baris baru sungguhan
        $this->assertStringContainsString("\n(berlaku 5 menit)", $message->text_body);
        $this->assertSame('<b>991122</b>', trim($message->html_body));
    }

    public function test_inbound_raw_pakai_header_envelope_kalau_ada(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'envelope.user', domain: 'tempmail.local');

        // Header di dalam email menunjuk otp.user, tapi envelope menang
        $this->postRaw($this->rawEmail(), [
            'X-TempMail-Secret' => 'rahasia-webhook',
            'X-TempMail-To' => 'envelope.user@tempmail.local',
            'X-TempMail-From' => 'envelope@capcut.com',
        ])->assertOk();

        $message = $mail->fresh()->messages()->first();

        $this->assertNotNull($message);
        $this->assertSame('envelope@capcut.com', $message->sender);
    }

    public function test_inbound_raw_tolak_secret_salah(): void
    {
        $this->postRaw($this->rawEmail(), ['X-TempMail-Secret' => 'salah'])
            ->assertStatus(401);

        $this->assertDatabaseCount('temp_mail_messages', 0);
    }

    public function test_inbound_raw_tanpa_secret(): void
    {
        $this->postRaw($this->rawEmail())->assertStatus(401);
    }

    public function test_inbound_raw_inbox_belum_digenerate(): void
    {
        $this->postRaw($this->rawEmail('tidakada@tempmail.local'), ['X-TempMail-Secret' => 'rahasia-webhook'])
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_inbound_raw_body_kosong(): void
    {
        $this->postRaw('   ', ['X-TempMail-Secret' => 'rahasia-webhook'])
            ->assertStatus(422);
    }

    public function test_inbound_raw_email_plain_text_biasa(): void
    {
        $mail = app(TempMailService::class)->generate(username: 'plain.user', domain: 'tempmail.local');

        $raw = implode("\r\n", [
            'From: Dini <dini@gmail.com>',
            'To: plain.user@tempmail.local',
            'Subject: tes',
            'Content-Type: text/plain; charset="UTF-8"',
            '',
            'halo ini isi pesannya',
            '',
        ]);

        $this->postRaw($raw, ['X-TempMail-Secret' => 'rahasia-webhook'])->assertOk();

        $message = $mail->fresh()->messages()->first();

        $this->assertSame('dini@gmail.com', $message->sender);
        $this->assertSame('tes', $message->subject);
        $this->assertStringContainsString('halo ini isi pesannya', $message->text_body);
    }
}
