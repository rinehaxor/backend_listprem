/**
 * ============================================================================
 *  Cloudflare Email Worker -> webhook Temp Mail
 * ============================================================================
 *
 *  Menerima SEMUA email yang masuk ke domain tempmail (catch-all), lalu
 *  mengirimkannya mentah-mentah ke Laravel. Parsing MIME dikerjakan di sisi
 *  PHP (App\Services\MimeParser), jadi Worker ini tidak butuh dependency
 *  apa pun dan bisa ditempel langsung di editor dashboard Cloudflare.
 *
 *  CARA PASANG
 *  -----------
 *  1. Cloudflare Dashboard -> Workers & Pages -> Create -> Worker
 *     Beri nama, misal: tempmail-inbound
 *  2. Tempel seluruh isi file ini, klik Deploy
 *  3. Buka Worker itu -> Settings -> Variables and Secrets, tambahkan:
 *
 *       WEBHOOK_URL     (plaintext)
 *         https://applist.tokosans.my.id/api/v1/temp-mail/inbound-raw
 *
 *       WEBHOOK_SECRET  (secret, bukan plaintext)
 *         nilainya sama persis dengan TEMPMAIL_WEBHOOK_SECRET di .env Laravel
 *
 *     Pakai tipe "Secret" untuk yang kedua supaya nilainya tidak terbaca
 *     lagi setelah disimpan.
 *  4. Deploy ulang Worker-nya supaya variabel terbaca
 *  5. Domain kamu -> Email -> Email Routing -> Routing rules
 *     -> Catch-all address -> Edit -> Action: "Send to a Worker"
 *     -> pilih tempmail-inbound -> Save
 */

/**
 * Batas ukuran email yang diteruskan.
 *
 * Shared hosting lazim membatasi post_max_size di 8 MB, dan email dengan
 * lampiran besar bisa jauh melebihi itu. Email OTP/verifikasi — satu-satunya
 * yang kita pedulikan — selalu jauh di bawah batas ini.
 *
 * Pada multipart/alternative, bagian text/plain selalu datang lebih dulu,
 * jadi pemotongan hanya mengorbankan lampiran, bukan isi pesannya.
 */
const MAX_BYTES = 1024 * 1024; // 1 MB

export default {
  async email(message, env, ctx) {
    const webhookUrl = env.WEBHOOK_URL;
    const webhookSecret = env.WEBHOOK_SECRET;

    if (!webhookUrl || !webhookSecret) {
      // Jangan reject: email akan bounce ke pengirim dan itu membingungkan.
      // Cukup catat, lalu terima diam-diam.
      console.error('WEBHOOK_URL atau WEBHOOK_SECRET belum diset di Worker');
      return;
    }

    let raw;

    try {
      raw = await new Response(message.raw).text();
    } catch (error) {
      console.error('Gagal membaca email mentah:', error);
      return;
    }

    if (raw.length > MAX_BYTES) {
      raw = raw.slice(0, MAX_BYTES);
      console.log(`Email dipotong ke ${MAX_BYTES} byte (asli ${message.rawSize})`);
    }

    try {
      const response = await fetch(webhookUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'text/plain; charset=utf-8',
          Accept: 'application/json',
          'X-TempMail-Secret': webhookSecret,
          // Envelope SMTP lebih tepercaya daripada header di dalam email.
          // Laravel mengutamakan kedua header ini.
          'X-TempMail-To': message.to,
          'X-TempMail-From': message.from,
        },
        body: raw,
      });

      if (response.status === 200 || response.status === 201) {
        console.log(`OK ${message.to} <- ${message.from}`);
      } else if (response.status === 404) {
        // Alamat belum pernah digenerate. Normal untuk catch-all — jangan
        // dianggap error, dan jangan di-bounce.
        console.log(`Diabaikan, inbox belum ada: ${message.to}`);
      } else if (response.status === 401) {
        console.error('Secret ditolak Laravel. Samakan WEBHOOK_SECRET dengan TEMPMAIL_WEBHOOK_SECRET di .env');
      } else {
        const body = await response.text();
        console.error(`HTTP ${response.status} dari webhook: ${body.slice(0, 300)}`);
      }
    } catch (error) {
      console.error(`Gagal menghubungi webhook untuk ${message.to}:`, error);
    }

    // Selalu selesai tanpa setReject(): email dianggap diterima.
    // Kalau di-reject, pengirim dapat bounce dan layanan seperti Canva bisa
    // menandai domain kita bermasalah.
  },
};
