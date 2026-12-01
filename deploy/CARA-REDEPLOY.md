# Cara Redeploy ke cPanel (tanpa akses Terminal)

Menambahkan fitur **Temp Mail** ke app yang sudah live di
`https://applist.tokosans.my.id`.

Fitur lama (Income, Expense, Email, API Key, X Account, Export Excel) tidak
diubah. Migrasi ini **hanya menambah 2 tabel baru**, tidak menyentuh tabel lama,
jadi risikonya rendah dan gampang di-rollback.

---

## Ringkasan

| # | Langkah | Di mana |
|---|---------|---------|
| 1 | Backup database | cPanel → phpMyAdmin |
| 2 | Upload kode | cPanel → File Manager |
| 3 | Isi `.env` | cPanel → File Manager |
| 4 | Jalankan deploy helper | Browser |    
| 5 | **Hapus `_deploy.php`** | cPanel → File Manager |
| 6 | Pasang pipe script | cPanel → File Manager |
| 7 | Email Routing | cPanel → Email |
| 8 | Default Address | cPanel → Email |
| 9 | Tes | Browser + Gmail |

---

## Soal `vendor/` — tidak perlu disentuh

`composer.json` dan `composer.lock` **tidak berubah** di update ini, jadi
`vendor/` yang sudah ada di server sudah benar. Tidak perlu `composer install`,
tidak perlu upload ratusan MB.

Juga tidak perlu `npm run build` — asset Filament (`public/css/filament`,
`public/js/filament`) sudah ikut ter-commit, dan Vite hanya dipakai halaman
`welcome` yang tidak dipakai.

> Satu kemungkinan masalah: kalau `vendor/` dulu di-generate dengan
> `--classmap-authoritative`, class baru seperti `App\Models\TempMail` tidak
> akan ketemu (`Class not found`). Gejalanya langsung muncul di langkah 4.
> Kalau itu terjadi, regenerate `vendor/` dari lokal dengan
> `composer install --no-dev --optimize-autoloader` lalu upload.

---

## 1. Backup database

cPanel → **phpMyAdmin** → pilih database → tab **Export** → **Go**.

Simpan file `.sql`-nya. Kalau ada apa-apa, ini jalan pulangmu.

---

## 2. Upload kode

File Manager, atau Git Version Control kalau sudah terpasang.

**Jangan timpa `.env`** yang sudah ada di server.

### File baru (11)

```
app/Filament/Pages/TempMail.php
app/Helpers/SimpleExcel.php
app/Http/Controllers/Api/V1/TempMailController.php
app/Models/TempMail.php
app/Models/TempMailMessage.php
app/Services/TempMailService.php
database/migrations/2026_11_04_000001_create_temp_mails_table.php
database/migrations/2026_11_04_000002_create_temp_mail_messages_table.php
resources/views/filament/pages/temp-mail.blade.php
deploy/cpanel-mail-pipe.php
public/_deploy.php              <- sementara, dihapus di langkah 5
```

### File yang menimpa versi lama (4)

```
config/services.php
routes/api.php
app/Models/User.php
app/Http/Controllers/Export/ExcelExportController.php
```

### Tidak perlu diupload

`vendor/`, `node_modules/`, `public/build/`, `.env.example`, `README.md`,
`tests/`, dan tentu saja `.env`.

### Dua pasangan yang tidak boleh dipisah

- **`ExcelExportController.php` + `SimpleExcel.php`** — controller sekarang
  memakai `App\Helpers\SimpleExcel` menggantikan FastExcel. Upload controller
  tanpa helper-nya akan merusak fitur export Excel yang sudah jalan.
- **`routes/api.php` + `TempMailController.php`** — route menunjuk ke
  controller itu. Kalau route naik sendirian, `route:cache` di langkah 4 error.

Paling aman: upload semuanya sekaligus, baru jalankan `_deploy.php`.

### Cara upload

Zip semua file di atas **dengan struktur foldernya utuh**, lalu di File
Manager: masuk ke folder project (yang ada `artisan`-nya) → **Upload** zip →
klik kanan → **Extract** → hapus zip-nya.

---

## 3. Isi `.env` di server

File Manager → centang **Show Hidden Files (dotfiles)** dulu, baru `.env`
kelihatan. Klik kanan → **Edit**.

Tambahkan di bagian bawah:

```env
TEMPMAIL_DOMAINS=tokosans.my.id
TEMPMAIL_WEBHOOK_SECRET=59761cb6dbf57059f2275b7561ff14307e1e4d5d65ee4fef
DEPLOY_TOKEN=6fc8fb0237978dd1f54191ad8267cbf76e099d1d67db6e94
```

Dan **pastikan baris ini sudah benar** (biasanya sudah, tapi wajib dicek):

```env
APP_URL=https://applist.tokosans.my.id
APP_ENV=production
APP_DEBUG=false
```

### Kenapa `APP_URL` penting sekarang

`deploy/cpanel-mail-pipe.php` menyusun URL webhook dari `APP_URL`. Kalau
nilainya masih `http://localhost` atau pakai `http://`, email masuk akan gagal
dan log pipe akan bilang `Lewat: konfigurasi belum lengkap` atau `GAGAL curl`.

### Kenapa `APP_DEBUG=false`

Kalau `true`, halaman error Laravel menampilkan isi `.env` — termasuk password
database dan secret webhook — ke siapa pun yang memicu error.

---

## 4. Jalankan deploy helper

Buka di browser:

```
https://applist.tokosans.my.id/_deploy.php?token=6fc8fb0237978dd1f54191ad8267cbf76e099d1d67db6e94
```

Dia menjalankan, berurutan:

1. `optimize:clear` — wajib duluan, kalau config masih ter-cache maka
   `TEMPMAIL_*` yang baru kamu tambah tidak akan terbaca
2. `migrate --force` — bikin tabel `temp_mails` + `temp_mail_messages`
3. `config:cache`, `route:cache`, `view:cache`, `filament:optimize`

Semua langkah harus `✅ OK`. Kalau ada `❌`, berhenti dan baca pesannya.

Di bagian **INFO SERVER** paling atas, catat:

- `ext-curl` harus **ADA** — kalau tidak, pipe tidak bisa kirim ke webhook
- `ext-zip` harus **ADA** — dipakai export Excel (`App\Helpers\SimpleExcel`)
- daftar **kandidat PHP CLI** — dipakai di langkah 6

### ⚠️ Jangan jalankan `db:seed`

`DatabaseSeeder` memanggil `SampleDataSeeder`, yang membuat API key dengan
nilai bisa ditebak (`tg_aaaa...`, `wa_bbbb...`) plus data dummy. Di produksi itu
membuka seluruh API-mu. Deploy helper sengaja tidak menjalankannya.

---

## 5. 🔴 Hapus `public/_deploy.php`

File Manager → `public/_deploy.php` → **Delete**. Lakukan **sekarang**, jangan
ditunda.

Selama file itu ada, siapa pun yang menebak `DEPLOY_TOKEN` bisa menjalankan
migrate di database produksimu.

---

## 6. Pasang pipe script

Ini yang membuat email masuk sungguhan bisa sampai ke inbox temp mail. Tanpa
ini, fitur temp mail cuma bisa diisi pesan manual.

File Manager → `deploy/cpanel-mail-pipe.php` → **Edit**.

Ubah **baris 1 saja**, pakai path PHP dari langkah 4:

```php
#!/opt/cpanel/ea-php82/root/usr/bin/php -q
```

Pakai yang versinya **>= 8.2**. Script ini memakai sintaks `match()` yang tidak
ada di PHP 7.

Secret dan URL dibaca otomatis dari `.env`, jadi tidak ada lagi yang perlu
diubah di file ini.

Lalu klik kanan file → **Change Permissions** → centang sampai jadi **0755**.

---

## 7. Email Routing

cPanel → **Email** → **Email Routing** → pilih `tokosans.my.id` → set ke
**Local Mail Exchanger** → Change.

Kalau statusnya *Remote Mail Exchanger*, cPanel menolak menerima email domain
itu secara lokal dan pipe-mu tidak akan pernah dipanggil. Ini penyebab paling
umum "kok email nggak masuk" dan paling lama ditemukan.

---

## 8. Default Address

cPanel → **Email** → **Default Address** → pilih `tokosans.my.id` → pilih
**Pipe to a Program** → isi path **relatif ke home directory**:

```
be_list_appprem/deploy/cpanel-mail-pipe.php
```

Sesuaikan `be_list_appprem` dengan nama folder project di home-mu.

> **Catatan:** Default Address itu catch-all. Semua email ke
> `@tokosans.my.id` yang **tidak punya mailbox** akan ditelan pipe. Mailbox
> yang sudah kamu buat eksplisit (misal `admin@tokosans.my.id`) tetap aman.
>
> Kalau `tokosans.my.id` kamu pakai untuk email toko dan tidak mau ambil
> risiko, lihat bagian **Opsi: pakai subdomain** di bawah.

---

## 9. Tes

1. Buka `https://applist.tokosans.my.id/admin` → menu **Temp Mail** harus muncul
2. Generate satu alamat, klik 📋 untuk copy
3. Kirim email dari Gmail ke alamat itu
4. Tunggu ~10 detik — inbox auto-refresh

Kalau tidak muncul, buka lewat File Manager:

```
deploy/mail-pipe.log
```

| Isi log | Artinya |
|---------|---------|
| `OK <alamat> <- <pengirim> (200)` | Sukses |
| `Diabaikan, inbox belum ada` | Normal, alamat itu belum digenerate |
| `Lewat: konfigurasi belum lengkap` | `APP_URL` / `TEMPMAIL_WEBHOOK_SECRET` salah di `.env` |
| `GAGAL curl` | Server tidak bisa HTTP ke domainnya sendiri — lihat di bawah |
| `HTTP 401` | Secret di `.env` tidak cocok |
| Log kosong sama sekali | Pipe tidak pernah dipanggil → cek langkah 6, 7, 8 |

Log kosong biasanya berarti: shebang salah, file tidak 0755, path di Default
Address salah, atau Email Routing masih Remote.

### Kalau `GAGAL curl`

Sebagian shared hosting tidak mengizinkan server melakukan HTTP ke domainnya
sendiri. Edit `deploy/cpanel-mail-pipe.php`, isi baris override:

```php
const WEBHOOK_URL_OVERRIDE = 'http://127.0.0.1/api/v1/temp-mail/inbound';
```

---

## Opsi: pakai subdomain terpisah

Supaya catch-all tidak menyentuh email toko.

1. cPanel → **Domains** → **Create A New Domain** → `tmp.tokosans.my.id`
2. DNS-nya otomatis dibuat cPanel, karena nameserver `tokosans.my.id` memang
   mengarah ke Rumahweb (`ns1-4.rumahweb.*`) tempat hosting ini berada
3. Ubah `.env`: `TEMPMAIL_DOMAINS=tmp.tokosans.my.id`
4. Ulangi langkah 7 dan 8 untuk `tmp.tokosans.my.id`
5. Clear cache (lihat **Clear cache tanpa Terminal** di bawah)

Alamat jadi `budi.pratama42@tmp.tokosans.my.id`.

---

## Kalau `_deploy.php` gagal total

### Migrasi manual lewat phpMyAdmin

Tab **SQL**, jalankan:

```sql
create table `temp_mails` (
  `id` bigint unsigned not null auto_increment primary key,
  `email` varchar(255) not null,
  `token` varchar(64) not null,
  `keterangan` varchar(255) null,
  `source` varchar(255) not null default 'dashboard',
  `source_user` varchar(255) null,
  `created_at` timestamp null,
  `updated_at` timestamp null
) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `temp_mails` add unique `temp_mails_email_unique`(`email`);
alter table `temp_mails` add unique `temp_mails_token_unique`(`token`);

create table `temp_mail_messages` (
  `id` bigint unsigned not null auto_increment primary key,
  `temp_mail_id` bigint unsigned not null,
  `sender` varchar(255) not null,
  `subject` varchar(255) null,
  `text_body` longtext null,
  `html_body` longtext null,
  `received_at` timestamp null,
  `created_at` timestamp null,
  `updated_at` timestamp null
) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `temp_mail_messages`
  add constraint `temp_mail_messages_temp_mail_id_foreign`
  foreign key (`temp_mail_id`) references `temp_mails` (`id`) on delete cascade;

-- Wajib, supaya migrate berikutnya tidak mencoba bikin tabel ini lagi
insert into `migrations` (`migration`, `batch`)
select '2026_11_04_000001_create_temp_mails_table', coalesce(max(`batch`), 0) + 1 from `migrations`;
insert into `migrations` (`migration`, `batch`)
select '2026_11_04_000002_create_temp_mail_messages_table', max(`batch`) from `migrations`;
```

### Clear cache tanpa Terminal

File Manager → hapus isi folder ini (file-nya saja, foldernya biarkan):

- `bootstrap/cache/` — kecuali `.gitignore`
- `storage/framework/views/`

Laravel akan regenerate sendiri di request berikutnya.

### Cron Jobs sebagai CLI terselubung

Kalau cPanel-mu punya menu **Cron Jobs**, itu sebenarnya bisa menjalankan
perintah apa saja:

```
cd ~/be_list_appprem && /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --force
```

Set jalan 1 menit lagi, tunggu, lalu **hapus cron-nya**.

---

## Rollback

Fitur ini hanya menambah, tidak mengubah apa pun yang lama.

```sql
drop table `temp_mail_messages`;
drop table `temp_mails`;
delete from `migrations` where `migration` like '%temp_mail%';
```

Lalu di cPanel: Default Address kembalikan ke semula, dan hapus baris
`TEMPMAIL_*` dari `.env`. Clear cache.

---

## Sisa pekerjaan yang diketahui

- **Rate limit belum ada.** `bootstrap/app.php` masih `withMiddleware` kosong,
  jadi semua route API jalan tanpa throttle. Endpoint
  `/api/v1/temp-mail/inbound` itu publik (hanya dijaga header secret), dan
  begitu MX aktif alamatnya bisa dibanjiri.
- **Belum ada cleanup.** `temp_mail_messages` akan tumbuh terus tanpa batas.
- **`wire:poll.10s`** di inbox = 6 request/menit per tab yang terbuka. Kalau
  kena limit CPU shared hosting, naikkan ke `.30s` di
  `resources/views/filament/pages/temp-mail.blade.php`.
- **`User::canAccessPanel()` return `true`** untuk semua user. Aman selama
  tidak ada registrasi publik, tapi jangan buka registrasi tanpa menambah guard.
