<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Setup di Windows dengan MySQL

Panduan ini menyiapkan database MySQL baru untuk menjalankan aplikasi secara lokal. Jangan
gunakan `migrate:fresh` pada database yang berisi data karena perintah itu menghapus tabel.

### 1. Pasang prasyarat

- Git.
- Laragon (atau PHP 8.2+ dan MySQL 8.0+ yang terpasang terpisah).
- Aktifkan ekstensi PHP `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, dan `gd`.
- Composer 2 dan Node.js 18+ (termasuk npm).

Di terminal Laragon/PowerShell, pastikan PHP yang aktif benar dan ekstensi MySQL tersedia:

```powershell
php -v
php -m | findstr /I "pdo_mysql"
composer --version
node --version
npm --version
```

Jika `pdo_mysql` tidak muncul, aktifkan ekstensi itu pada `php.ini` yang digunakan oleh
PHP CLI, lalu buka terminal baru dan periksa kembali.

### 2. Clone project

Buka terminal, lalu jalankan:

```powershell
Set-Location C:\laragon\www
git clone https://github.com/gembozzz/Asakai-Flame-Laminate.git
Set-Location .\Asakai-Flame-Laminate
```

Jika project sudah di-clone, cukup masuk ke folder repository. Pastikan perubahan yang
dibutuhkan sudah di-push ke branch yang akan di-clone.

### 3. Buat database dan user MySQL

Jalankan MySQL dari Laragon, lalu buka MySQL CLI:

```powershell
mysql -u root -p
```

Masukkan password root MySQL. Jika instalasi lokal tidak memakai password root, tekan
Enter saat diminta. Di prompt MySQL, buat schema dan user aplikasi. Ganti password contoh
dengan password kuat yang sama pada kedua perintah `CREATE USER`:

```sql
CREATE DATABASE asakai_flame_laminate
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'asakai_app'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
CREATE USER 'asakai_app'@'127.0.0.1' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';

GRANT ALL PRIVILEGES ON asakai_flame_laminate.* TO 'asakai_app'@'localhost';
GRANT ALL PRIVILEGES ON asakai_flame_laminate.* TO 'asakai_app'@'127.0.0.1';
```

Hak akses tersebut hanya berlaku untuk schema aplikasi, bukan seluruh server MySQL.
Jika user atau schema sudah ada, periksa konfigurasi dan hak aksesnya alih-alih menghapus
database yang mungkin berisi data. Keluar dari MySQL dengan `exit`.

### 4. Atur `.env`

Di folder project:

```powershell
Copy-Item .env.example .env
notepad .env
```

Pastikan pengaturan ini cocok dengan MySQL yang baru dibuat:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=asakai_flame_laminate
DB_USERNAME=asakai_app
DB_PASSWORD="GANTI_DENGAN_PASSWORD_KUAT"
```

Simpan `.env`. Jangan commit atau membagikan file ini karena berisi password dan kunci
aplikasi.

### 5. Pasang dependency, buat kunci, dan jalankan migration

```powershell
composer install
npm ci
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan migrate:status
npm run build
php artisan storage:link
```

Pastikan `migrate` selesai tanpa error dan semua migration di `migrate:status` berstatus
`Ran`. Jika muncul error koneksi, cek service MySQL, host/port, nama schema, user, password,
dan ekstensi `pdo_mysql`.

### 6. Buat role dan akun Admin pertama

Atur data akun awal pada `.env` sebelum menjalankan seeder:

```dotenv
INITIAL_ADMIN_NAME="Nama Admin"
INITIAL_ADMIN_USERNAME=admin
INITIAL_ADMIN_EMAIL=admin@example.com
INITIAL_ADMIN_PASSWORD="GANTI_DENGAN_PASSWORD_LOGIN_MINIMAL_12_KARAKTER"
```

Gunakan password kuat minimal 12 karakter. Kemudian jalankan:

```powershell
php artisan db:seed
```

`DatabaseSeeder` menjalankan seeder role/permission, jenis defect bawaan, dan akun Admin
awal. Seeder tersebut aman dijalankan kembali dan tidak mengganti password akun yang sudah
ada. Kolom `tricot_label` Item Master tetap dipakai untuk cetakan schedule; tabel template
tricot yang tidak digunakan telah dihapus.

### 7. Jalankan aplikasi

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Buka `http://127.0.0.1:8000`, lalu login dengan akun Admin yang dibuat pada langkah 6.
Untuk menghentikan server, tekan `Ctrl+C`.

Jika pekerjaan antrean perlu diproses, buka terminal kedua pada folder project dan jalankan:

```powershell
php artisan queue:work
```

### Troubleshooting singkat

- **`could not find driver`**: aktifkan `pdo_mysql` pada `php.ini` PHP CLI yang dipakai
  Composer/Artisan, lalu buka ulang terminal.
- **`Access denied`**: cocokkan `DB_USERNAME`, `DB_PASSWORD`, `DB_HOST`, dan host user MySQL
  (`localhost` atau `127.0.0.1`).
- **`Unknown database`**: buat schema sesuai `DB_DATABASE` sebelum menjalankan migration.
- **Perubahan `.env` tidak terbaca**: jalankan `php artisan config:clear`.
- **Migration gagal**: baca error pertama, perbaiki penyebabnya, lalu jalankan kembali
  `php artisan migrate`; jangan menghapus database untuk mengatasi error.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
