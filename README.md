# Pelatihan Pendamping Penyelia Halal

Aplikasi pelatihan berbasis **Laravel 12 + Filament 3** (panel admin di `/admin`).
Fitur peserta: daftar pelatihan, jadwal & Zoom, presensi, upload tugas, ujian pilihan ganda,
dan cetak sertifikat PDF (syarat: nilai ujian ≥ 50, nilai tugas ≥ 50, presensi ≥ 3).

## Kebutuhan

| Software   | Versi        | Keterangan                                   |
|------------|--------------|----------------------------------------------|
| PHP        | 8.3          | ekstensi: `pdo_pgsql`, `intl`, `gd`, `zip`, `mbstring` |
| Composer   | 2.x          | dependency manager PHP                       |
| Node.js    | 20+          | build CSS (Vite + Tailwind)                  |
| PostgreSQL | 14+          | database (produksi juga memakai PostgreSQL)  |

> SQLite **tidak** didukung untuk menjalankan migrasi: ada migrasi yang membaca `information_schema`.

### Instalasi di macOS (Homebrew)

```bash
brew install php@8.3 composer
brew link --force --overwrite php@8.3   # jadikan php 8.3 sebagai default
php -v                                  # pastikan PHP 8.3.x
brew install postgresql@16 && brew services start postgresql@16   # jika belum ada
```

PHP dari Homebrew sudah menyertakan `pdo_pgsql`, `intl`, `gd`, `zip`, dan `mbstring`.

## Menjalankan di lokal

```bash
# 1. Dependensi
composer install
npm install

# 2. Konfigurasi
cp .env.example .env
php artisan key:generate
```

Ubah isi `.env` untuk lokal:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
LOG_CHANNEL=stack
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=pelatihan
DB_USERNAME=<user postgres Anda>   # di Homebrew biasanya sama dengan user macOS
DB_PASSWORD=
```

```bash
# 3. Database
createdb pelatihan
php artisan migrate
php artisan db:seed          # membuat akun admin awal (lihat database/seeders/DatabaseSeeder.php)

# 4. Jalankan (server + Vite + log sekaligus)
composer run dev
```

Buka:
- Situs peserta: http://127.0.0.1:8000
- Panel admin:  http://127.0.0.1:8000/admin

> **Segera ganti password admin dari seeder** setelah login pertama, terutama di server produksi.

Alternatif tanpa `composer run dev`: jalankan `php artisan serve` dan `npm run dev` di dua terminal,
atau `npm run build` sekali lalu `php artisan serve` saja.

## Deploy gratis: Render + Supabase

| Bagian | Layanan | Catatan free tier |
|---|---|---|
| Aplikasi (Docker) | [Render](https://render.com) | 512 MB RAM; tidur setelah 15 menit tanpa pengunjung (bangun ±1 menit); filesystem **tidak permanen** |
| Database PostgreSQL | [Supabase](https://supabase.com) | 500 MB; project di-*pause* bila 7 hari tidak ada aktivitas (bisa di-*resume* dari dashboard) |
| File upload | Supabase Storage (S3) | 1 GB; maks 50 MB per file |

Karena filesystem Render free terhapus setiap server tidur/redeploy, file upload **wajib** ke Supabase Storage
(`PUBLIC_DISK_DRIVER=s3`).

### 1. Supabase: database + storage
1. Buat project baru di Supabase (region **Southeast Asia (Singapore)**), simpan *database password*.
2. **Database → Connect → Session pooler**: salin connection string (format
   `postgresql://postgres.<ref>:<password>@aws-0-<region>.pooler.supabase.com:5432/postgres`).
   Pakai *Session pooler* (bukan *Direct connection*), karena Render hanya mendukung IPv4.
3. **Storage → New bucket**: nama `uploads`, centang **Public bucket**.
4. **Storage → S3 Configuration**: catat *Endpoint* dan *Region*, lalu **New access key** → catat
   *Access key ID* dan *Secret access key*.

### 2. APP_KEY
Jalankan di laptop: `php artisan key:generate --show` → salin hasilnya (diawali `base64:`).

### 3. Render: web service
1. Pastikan kode sudah di-push ke branch `main` di GitHub.
2. Render → **New → Blueprint** → pilih repo ini (file `render.yaml` terbaca otomatis).
3. Isi variabel yang diminta:

| Variabel | Isi |
|---|---|
| `APP_KEY` | hasil langkah 2 |
| `APP_URL` | URL Render, mis. `https://pelatihan-halal.onrender.com` |
| `DB_URL` | connection string Session pooler (langkah 1.2) |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | access key S3 Supabase |
| `AWS_DEFAULT_REGION` | region dari halaman S3 Configuration |
| `AWS_ENDPOINT` | `https://<ref>.storage.supabase.co/storage/v1/s3` |
| `AWS_BUCKET` | `uploads` |
| `AWS_URL` | `https://<ref>.supabase.co/storage/v1/object/public/uploads` |

4. **Apply** → tunggu build selesai (±5–10 menit pertama kali). Migrasi database berjalan otomatis.

### 4. Setelah online
1. Buat akun admin dari laptop (Shell Render tidak tersedia di plan free):
   ```bash
   DB_URL="<connection string Session pooler>" DB_SSLMODE=require php artisan db:seed --force
   ```
   Lalu login di `https://<app>.onrender.com/admin` dan **segera ganti password**-nya.
   (Jika password database mengandung karakter khusus seperti `@`, `#`, `/`, tulis dalam bentuk URL-encoded.)
2. Uji upload cover pelatihan di admin dan upload tugas di sisi peserta.
3. Jika `APP_URL` berubah (mis. pakai domain sendiri), perbarui variabelnya di Render.

### Tentang Dockerfile
Multi-stage: Composer dan Node hanya dipakai saat build; image akhir hanya PHP 8.3 + aplikasi.
Saat start: `migrate --force` → `optimize` → `php artisan serve` di `$PORT` dengan `PHP_CLI_SERVER_WORKERS` worker.
Dockerfile yang sama bisa dipakai di hosting Docker lain; untuk hosting dengan disk permanen,
`PUBLIC_DISK_DRIVER=local` cukup (pasang volume ke `/app/public/uploads`).

## Struktur singkat

- `app/Services/CertificateEligibility.php`: satu-satunya sumber aturan kelulusan sertifikat
  (dipakai halaman peserta dan panel admin).
- `app/Http/Controllers`: alur peserta (pelatihan, presensi, tugas, ujian, sertifikat, akun).
- `app/Filament`: panel admin (pelatihan, jadwal, tugas, ujian, pendaftar, sertifikat, export Excel).
