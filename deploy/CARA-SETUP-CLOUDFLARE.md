# Setup Temp Mail via Cloudflare Email Routing

Panduan lengkap dari nol. Menggantikan jalur cPanel pipe, yang buntu karena
Rumahweb menonaktifkan fitur **Default Address** (catch-all) — tanpa itu Exim
menolak alamat yang tidak punya mailbox dengan `550 No Such User Here`,
sebelum pipe script sempat dipanggil.

Cloudflare Email Routing mendukung catch-all, gratis, dan tidak terpengaruh
batasan shared hosting.

```
Email masuk
   -> MX Cloudflare
   -> Email Routing (catch-all)
   -> Email Worker
   -> POST https://applist.tokosans.my.id/api/v1/temp-mail/inbound-raw
   -> Laravel parse MIME -> simpan ke inbox
```

---

## Ringkasan

| # | Langkah | Di mana | Diulang per domain? |
|---|---------|---------|---------------------|
| 1 | Upload 3 file | cPanel File Manager | Tidak |
| 2 | Edit `.env` | cPanel File Manager | Tidak |
| 3 | Clear cache | cPanel File Manager | Tidak |
| 4 | Buat Worker | Cloudflare | Tidak |
| 5 | Tambah domain + ganti NS | Cloudflare + registrar | **Ya** |
| 6 | Aktifkan Email Routing | Cloudflare | **Ya** |
| 7 | Catch-all -> Worker | Cloudflare | **Ya** |
| 8 | Tes | Browser + Gmail | - |

Satu akun Cloudflare menampung semua domain. Satu Worker melayani semuanya.

---

## 1. Upload ke server

File: `tempmail-update-2.zip` (6 KB, 3 file)

```
app/Services/MimeParser.php                        <- baru
app/Http/Controllers/Api/V1/TempMailController.php <- diganti
routes/api.php                                     <- diganti
```

Caranya: File Manager -> masuk ke `/home/tokd1178/be_list_appprem/` ->
**Upload** -> klik kanan zip -> **Extract** -> hapus zip-nya.

`vendor/` tidak perlu disentuh: `composer.json` dan `composer.lock` tidak
berubah.

Apa isinya:

- `MimeParser` — parser email mentah (multipart, base64, quoted-printable,
  subject RFC 2047), diangkat dari pipe script yang sudah teruji
- `inboundRaw()` — endpoint baru yang menerima email mentah dari Worker
- `routes/api.php` — route `/inbound-raw` + **rate limit 120/menit** di kedua
  webhook, karena endpoint ini terbuka ke internet lewat catch-all

## 2. Edit `.env`

File Manager -> centang **Show Hidden Files** -> klik kanan `.env` -> Edit.

```env
TEMPMAIL_DOMAINS=wsans.web.id
TEMPMAIL_WEBHOOK_SECRET=59761cb6dbf57059f2275b7561ff14307e1e4d5d65ee4fef
APP_URL=https://applist.tokosans.my.id

APP_ENV=production
APP_DEBUG=false
```

Mulai dengan **satu domain dulu** (`wsans.web.id` disarankan: namanya tidak mirip `tokosans.my.id`, jadi tidak ada risiko salah pindah nameserver). Tambahkan sisanya (pisah koma) setelah yang
pertama terbukti jalan.

`APP_DEBUG=false` bukan opsional: kalau `true`, satu error saja menampilkan
seluruh isi `.env` — password database, `APP_KEY`, dan secret webhook yang
baru saja kamu pasang di Cloudflare — ke siapa pun yang memicunya.

## 3. Clear cache

File Manager -> `bootstrap/cache/` -> hapus semua file **kecuali**
`.gitignore`.

Wajib, bukan opsional: ada **route baru**. Kalau route cache lama bertahan,
`/api/v1/temp-mail/inbound-raw` membalas 404 dan Worker gagal tanpa petunjuk
yang jelas.

## 4. Buat Worker (sekali saja)

1. [dash.cloudflare.com](https://dash.cloudflare.com) -> **Workers & Pages**
   -> **Create** -> **Worker**
2. Nama: `tempmail-inbound` -> **Deploy** (kode contoh bawaan, diganti nanti)
3. **Edit code** -> hapus semuanya -> tempel isi
   `deploy/cloudflare-email-worker.js` -> **Deploy**
4. Worker itu -> **Settings** -> **Variables and Secrets** -> tambah dua:

   | Nama | Tipe | Nilai |
   |------|------|-------|
   | `WEBHOOK_URL` | Plaintext | `https://applist.tokosans.my.id/api/v1/temp-mail/inbound-raw` |
   | `WEBHOOK_SECRET` | **Secret** | sama persis dengan `TEMPMAIL_WEBHOOK_SECRET` di `.env` |

   Pilih tipe **Secret** untuk yang kedua, jangan Plaintext — setelah disimpan
   nilainya tidak bisa dibaca lagi dari dashboard.

5. **Deploy ulang** supaya variabel terbaca.

## 5. Tambahkan domain (ulangi per domain)

1. Cloudflare -> **+ Add a domain** -> ketik domainnya -> plan **Free**
2. Cloudflare menampilkan 2 nameserver, misal `xxx.ns.cloudflare.com`
3. Buka panel registrar tempat kamu beli domain -> ganti nameserver-nya ke
   dua nilai itu
4. Tunggu status di Cloudflare jadi **Active** (5 menit - 2 jam)

Jangan lanjut ke langkah 6 sebelum statusnya Active.

## 6. Aktifkan Email Routing (ulangi per domain)

Domain itu -> **Email** -> **Email Routing** -> **Get started**.

Cloudflare menambahkan record MX-nya sendiri. Tidak perlu mengetik DNS apa pun.

## 7. Catch-all -> Worker (ulangi per domain)

**Email Routing** -> tab **Routing rules** -> baris **Catch-all address**
-> **Edit**:

- Action: **Send to a Worker**
- Destination: `tempmail-inbound`
- Pastikan statusnya **Enabled**
- **Save**

Inilah yang tidak bisa dilakukan cPanel-mu, dan di Cloudflare tersedia gratis.

## 8. Tes

1. Buka `https://applist.tokosans.my.id/admin/temp-mail`
2. Generate alamat (dropdown Domain sekarang berisi domain barumu)
3. Kirim email dari Gmail ke alamat itu
4. Tunggu ~10 detik, inbox auto-refresh

---

## Kalau gagal

Cloudflare punya log yang jauh lebih enak dibaca daripada cPanel.

Worker `tempmail-inbound` -> tab **Logs** -> **Begin log stream** -> kirim
email tes sambil layar itu terbuka.

| Isi log | Artinya | Perbaikan |
|---------|---------|-----------|
| `OK <alamat> <- <pengirim>` | Berhasil | - |
| `Diabaikan, inbox belum ada` | Alamat belum digenerate | Normal |
| `Secret ditolak Laravel` | 401 | Samakan `WEBHOOK_SECRET` dengan `TEMPMAIL_WEBHOOK_SECRET` |
| `HTTP 404 dari webhook` | Route belum ada | Langkah 1 atau 3 terlewat |
| `HTTP 429` | Kena rate limit | Normal kalau membanjir |
| Log kosong, tidak ada apa-apa | Worker tidak dipanggil | Catch-all belum diarahkan ke Worker (langkah 7) |

Kalau pengirim dapat **bounce**, berarti email bahkan belum sampai ke
Cloudflare: cek status domain **Active** dan Email Routing sudah aktif.

### Cek cepat route sudah hidup

Buka di browser:

```
https://applist.tokosans.my.id/api/v1/temp-mail/inbound-raw
```

- **405 Method Not Allowed** -> route hidup (wajar, itu endpoint POST)
- **404** -> langkah 1 atau 3 belum beres

---

## Menambah domain ke-2, 3, 4

1. Ulangi langkah 5, 6, 7 untuk tiap domain
2. Tambahkan ke `.env`, pisah koma, **tanpa spasi**:

   ```env
   TEMPMAIL_DOMAINS=wsans.web.id,tokosan.web.id,sansstore.biz.id,tokosans.biz.id
   ```

3. Clear cache lagi (`bootstrap/cache/`)

Domain **pertama** jadi default di dropdown. Worker tidak perlu diubah sama
sekali — dia meneruskan `message.to` apa adanya tanpa peduli domainnya.

Saran: jangan pakai keempatnya sekaligus di layanan yang sama. Canva, CapCut
dan sejenisnya memelihara daftar blokir domain temp mail; kalau semua dipakai
bersamaan, semuanya bisa terbakar bersamaan. Simpan sebagian sebagai cadangan.

---

## Sisa pekerjaan

Hapus kalau masih ada di server:

- `public_html/applist.tokosans.my.id/_mailcheck.php`
- `be_list_appprem/tempmail-upload.zip`
- `be_list_appprem/public/_deploy.php`

Yang belum dikerjakan di aplikasi:

- **Belum ada cleanup.** `temp_mail_messages` tumbuh tanpa batas.
- **`wire:poll.10s`** = 6 request/menit per tab terbuka. Naikkan ke `.30s` di
  `resources/views/filament/pages/temp-mail.blade.php` kalau kena limit CPU.
- **`User::canAccessPanel()` return `true`** untuk semua user. Aman selama
  tidak ada registrasi publik.

`deploy/cpanel-mail-pipe.php` tidak dipakai di jalur ini, tapi tetap disimpan
dan sudah dibuat kompatibel PHP 7.0+ — siap kalau suatu saat pindah ke hosting
yang mengizinkan catch-all.
