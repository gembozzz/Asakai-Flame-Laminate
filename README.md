# Smartflame

Aplikasi internal untuk pencatatan produksi, gudang, kalibrasi, dan laporan.
Panduan ini menjelaskan cara menyiapkan salinan baru di Windows menggunakan Laragon.

## Persyaratan

- Git
- Laragon dengan PHP 8.2 atau lebih baru dan MySQL 8 atau lebih baru
- Ekstensi PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, dan `zip`
- Composer 2
- Node.js 18 atau lebih baru (termasuk npm)

Buka PowerShell atau Terminal Laragon dan pastikan versi serta ekstensi yang dipakai
CLI sudah sesuai:

```powershell
php -v
php -m | findstr /I "pdo_mysql mbstring openssl fileinfo gd zip"
composer --version
node --version
npm --version
```

Jika ekstensi tidak muncul, aktifkan pada `php.ini` milik PHP CLI yang aktif, lalu buka
terminal baru dan periksa kembali.

## 1. Clone repository

```powershell
Set-Location C:\laragon\www
git clone https://github.com/gembozzz/Asakai-Flame-Laminate.git
Set-Location .\Asakai-Flame-Laminate
```

Untuk memperbarui salinan yang sudah ada:

```powershell
git pull
```

## 2. Buat database MySQL

Jalankan MySQL dari Laragon, lalu masuk ke MySQL. Jika root MySQL tidak memakai password,
tekan Enter saat diminta:

```powershell
mysql -u root -p
```

Buat database dan user aplikasi. Ganti password contoh dengan password lokal yang kuat
dan gunakan password yang sama untuk kedua host:

```sql
CREATE DATABASE smartflame
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'smartflame_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
CREATE USER 'smartflame_app'@'127.0.0.1' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';

GRANT ALL PRIVILEGES ON smartflame.* TO 'smartflame_app'@'localhost';
GRANT ALL PRIVILEGES ON smartflame.* TO 'smartflame_app'@'127.0.0.1';
```

Keluar dari MySQL dengan `exit`. Perintah ini ditujukan untuk database lokal yang baru.
Jika database atau user sudah ada, periksa konfigurasi dan hak aksesnya; jangan menghapus
database yang berisi data.

## 3. Siapkan `.env`

Buat file konfigurasi lokal:

```powershell
Copy-Item .env.example .env
notepad .env
```

Isi atau sesuaikan nilai berikut di `.env`:

```dotenv
APP_NAME="Smartflame"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smartflame
DB_USERNAME=smartflame_app
DB_PASSWORD="GANTI_DENGAN_PASSWORD_KUAT"

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=asakai-local
REVERB_APP_KEY=asakai-local-key
REVERB_APP_SECRET=GANTI_DENGAN_SECRET_RANDOM
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Ubah baris yang sudah ada, jangan menambahkan definisi ganda. Pastikan hanya ada satu
`BROADCAST_CONNECTION=reverb`; `.env.example` memakai `log` sebagai default sehingga
Realtime belum aktif sampai nilainya diganti.

Nilai `asakai-local-key` dan secret di atas hanya contoh untuk development lokal. Ganti
key/secret dengan nilai unik, dan jangan memakai kredensial lokal untuk server publik.
Host, port, dan scheme Reverb harus cocok: untuk pengaturan lokal di atas, Reverb berjalan
di `127.0.0.1:8080` menggunakan `http`.

Jika menyiapkan database kosong dengan migration dan seeder, isi kredensial Admin awal
di `.env`. Seeder membutuhkan semua nilai ini dan password minimal 5 karakter:

```dotenv
INITIAL_ADMIN_NAME="Admin Flame Laminate"
INITIAL_ADMIN_USERNAME=Administrator
INITIAL_ADMIN_EMAIL=admin@example.com
INITIAL_ADMIN_PASSWORD="ISI_PASSWORD_MINIMAL_5_KARAKTER"
```

Nilai di atas hanya contoh. Gunakan password yang kuat dan unik untuk penggunaan
sebenarnya. Nilai `INITIAL_ADMIN_*` hanya diperlukan saat membuat Admin melalui seeder;
nilai tersebut tidak diperlukan jika menggunakan database siap-impor yang sudah berisi
akun Admin.

Jika menerima database siap-impor, dapatkan file backup dan kredensial login melalui
kanal distribusi privat, lalu impor backup ke database yang sudah disiapkan. Jangan
letakkan file backup atau password aktual di repository. Database menyimpan password
sebagai hash, bukan sebagai teks yang dapat dipakai untuk login; sampaikan password
awal secara terpisah dan ganti setelah login pertama.

Jangan commit atau membagikan `.env`; file tersebut berisi password, secret, dan kunci
aplikasi.

## 4. Install dan siapkan aplikasi

Jalankan dari folder repository. Pilih salah satu alur database berikut:

- **Database kosong:** lanjutkan dengan `php artisan migrate` dan `php artisan db:seed`.
  Pastikan kredensial Admin pada langkah 3 sudah diisi di `.env`.
- **Database siap-impor:** impor file backup privat ke database yang disiapkan pada
  langkah 2. Jangan jalankan `migrate` atau `db:seed` saat instalasi awal; backup sudah
  membawa skema dan data, termasuk akun Admin. Untuk pembaruan aplikasi berikutnya,
  jalankan `php artisan migrate` setelah mengambil perubahan kode. Jangan jalankan
  `db:seed` kecuali memang ingin menambah atau menyelaraskan data referensi.

Perintah umum instalasi:

```powershell
composer install
npm ci
php artisan key:generate
php artisan optimize:clear
php artisan storage:link
npm run build
```

Untuk alur **database kosong** saja, jalankan perintah berikut setelah perintah di atas:

```powershell
php artisan migrate
php artisan db:seed
```

`npm run build` membuat file CSS/JavaScript yang dipakai aplikasi. Jalankan setelah
mengatur `.env`, khususnya nilai `VITE_REVERB_*`. Ulangi build jika nilai `VITE_*` berubah.

Periksa status migration:

```powershell
php artisan migrate:status
```

Migration seharusnya berstatus `Ran`. Database hasil clone tidak berisi data operasional
dari komputer lain; data perlu dipindahkan secara terpisah jika memang dibutuhkan.
Jangan gunakan `php artisan migrate:fresh` pada database yang berisi data karena perintah
itu menghapus semua tabel.

## 5. Jalankan aplikasi dan WebSocket

Buka terminal terpisah untuk setiap proses. Biarkan terminal-terminal ini tetap berjalan.

**Terminal 1 — aplikasi web:**

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

**Terminal 2 — WebSocket Reverb (dibutuhkan untuk fitur realtime):**

```powershell
php artisan reverb:start
```

**Terminal 3 — queue worker:**

```powershell
php artisan queue:work
```

Buka <http://127.0.0.1:8000> dan login menggunakan akun Admin yang dibuat melalui seeder
atau disediakan bersama database siap-impor melalui kanal privat. Untuk menghentikan
proses, tekan `Ctrl+C` di terminal yang sesuai.

Jangan hanya menjalankan `php artisan serve` jika ingin fitur realtime: koneksi WebSocket
membutuhkan proses Reverb tersendiri. Untuk tampilan tanpa error CSS/JavaScript, pastikan
`npm run build` berhasil sebelum membuka aplikasi.

## Akses dari perangkat lain dalam jaringan lokal

Jika aplikasi hanya dijalankan dan dibuka pada komputer yang sama, gunakan konfigurasi
`127.0.0.1` di atas. Jika browser berada di perangkat lain, `127.0.0.1` akan menunjuk ke
perangkat browser itu sendiri, bukan komputer yang menjalankan aplikasi.

Pada komputer server, ganti `192.168.1.20` di bawah dengan alamat IP LAN komputer tersebut:
gunakan `ipconfig` untuk melihat alamat IPv4 komputer server.

```dotenv
APP_URL=http://192.168.1.20:8000
REVERB_HOST=192.168.1.20
REVERB_SERVER_HOST=0.0.0.0
REVERB_PORT=8080
REVERB_SERVER_PORT=8080
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
```

Setelah mengubah `.env`, jalankan `php artisan optimize:clear` dan `npm run build` lagi,
lalu jalankan server dengan host yang menerima koneksi LAN:

```powershell
php artisan serve --host=0.0.0.0 --port=8000
php artisan reverb:start --host=0.0.0.0 --port=8080
```

Izinkan koneksi TCP port `8000` dan `8080` hanya pada jaringan privat yang dipercaya.
Jangan membuka server development ini ke internet publik.

## Troubleshooting

- **Tampilan tanpa styling atau JavaScript:** pastikan `npm ci` dan `npm run build`
  berhasil. Setelah mengubah `.env`, jalankan lagi `php artisan optimize:clear` dan
  `npm run build`, lalu refresh halaman.
- **Vite manifest tidak ditemukan:** jalankan `npm run build` dari folder project.
- **Realtime tidak tersambung:** pastikan `BROADCAST_CONNECTION=reverb`, terminal Reverb
  tetap berjalan, dan host/port/scheme pada `REVERB_*` serta `VITE_REVERB_*` cocok.
  Jika nilai `VITE_*` berubah, build ulang asset. Dari perangkat lain, gunakan IP LAN
  server, bukan `127.0.0.1`.
- **`could not find driver`:** aktifkan `pdo_mysql` pada `php.ini` PHP CLI, buka terminal
  baru, lalu jalankan kembali perintah Artisan.
- **`Access denied` atau `Unknown database`:** cek service MySQL, host, port, nama
  database, user, dan password di `.env`.
- **Perubahan `.env` tidak terbaca:** jalankan `php artisan optimize:clear`. Jika yang
  berubah adalah `VITE_*`, jalankan juga `npm run build`.
- **Migration gagal:** baca error pertama, perbaiki penyebabnya, lalu ulangi
  `php artisan migrate`. Jangan menghapus database sebagai langkah troubleshooting.
