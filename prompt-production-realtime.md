# Prompt: Halaman Production Realtime (Asakai Flame Laminate)

## Peran dan tujuan
Kamu developer Laravel. Buat halaman "Production Realtime" 2 slide untuk layar TV produksi, dengan tampilan **sama persis** dengan file `referensi-desain.html` yang saya lampirkan.

## Cara membaca referensi
- File itu mockup berformat komponen khusus (`<x-dc>`, `<sc-for>`, `<sc-if>`, `{{ }}`, `class Component extends DCLogic`). File ini TIDAK bisa dijalankan langsung dan jangan disalin runtime-nya.
- Anggap markup, inline style, ukuran, warna, teks, keyframes, dan logika di dalamnya sebagai spesifikasi. Terjemahkan: `<sc-if>` menjadi `x-if`/`x-show`, `<sc-for>` menjadi `x-for`, state menjadi Alpine.data.
- Semua angka dan nama item di file itu data contoh. Ganti dengan data database. Jika teks di prompt ini berbeda dengan file referensi soal tampilan, ikuti file referensi. Soal aturan data, ikuti prompt ini.

## Stack
- Laravel + template TailAdmin free (webpack, Alpine.js sudah ada).
- ApexCharts untuk chart, Laravel Echo untuk realtime.
- Library `motion` (npm, versi JavaScript, bukan Framer Motion React) untuk notifikasi.
- Blade: bagian statis (header, KPI, card) ditulis eksplisit satu per satu, tanpa array @php dan @foreach. Daftar yang jumlahnya dinamis (jadwal, downtime, item selesai, toast) pakai `<template x-for>`.

## Langkah kerja (berhenti dan laporkan setelah tiap tahap)
0. Baca dulu migration, model, route, dan layout yang ada: production_schedules, production_schedule_revisions, production_schedule_blocks, production_scans, prod_achievs. Jangan mengarang nama kolom. Tanyakan jika ada yang kurang (misalnya tabel downtime).
1. Tampilan statis kedua slide dengan data dummy dari referensi. Bandingkan screenshot 1600x900 dengan referensi.
2. Controller + endpoint JSON `GET /production/realtime/data?date=` (satu payload untuk kedua slide).
3. Chart, interaksi slide, auto-scroll.
4. Event broadcast + Echo, notifikasi.

## Layout dan gaya
- Halaman layout sendiri tanpa sidebar/header TailAdmin bawaan. Pakai rail ikon 72px seperti referensi.
- Kanvas tetap 1600x900, diskalakan `scale = min(innerWidth/1600, innerHeight/900)`, di tengah layar, dihitung ulang saat resize. Tidak boleh ada scroll halaman.
- Font Outfit. Latar #f9fafb, card putih, border #e4e7ec, radius 16px.
- Warna: brand #465fff / #3641f5, teks #101828, sekunder #667085, sukses #12b76a, error #b42318, warning #f79009, card gelap #101828.
- Jika memakai class Tailwind arbitrary, jalankan `npm run build`.

## Header (dipakai kedua slide)
Judul "Asakai Flame Laminate · {Monitoring Produksi | Jadwal Hari Ini}", subjudul tanggal dan shift, tab "1 · Ringkasan" dan "2 · Jadwal", tombol "Jeda slide / Putar slide", badge LIVE berdenyut dengan jam sekarang. Di bawahnya progress bar autoplay 3px.
Tombol simulasi (scan, downtime, selesaikan item) hanya tampil jika `APP_ENV=local`.

## Slide 1: Ringkasan (baris 108px / 296px / sisa)
1. 4 KPI: Schedule, Actual, Balance, Persentase (dengan progress bar).
2. Column chart "Output per Jam" (schedule #b2c5ff, actual #3641f5, label nilai di atas: hijau jika tercapai, merah jika kurang, abu untuk jam berjalan).
3. Area chart "Kumulatif Schedule vs Achievement" (schedule garis putus #7592ff, achievement garis #039855 berisi transparan).
4. Baris bawah kolom 350px / 450px / sisa: "Sedang Diproses" (card gelap, progres meter dan roll, estimasi selesai, item berikutnya), "Item Baru Selesai Diproses" (4 terakhir), "Downtime Penyebab Schedule Meleset" (total menit, estimasi loss, bar per kategori, tabel jam/penyebab/durasi/loss, catatan rekonsiliasi).

## Slide 2: Jadwal (baris 130px / sisa)
- 3 card atas (1.5fr 1fr 1fr): Sedang berjalan (gelap, progress shimmer), Berikutnya, Total hari ini.
- Tabel: No, Jam, No. ID, Customer, Fabric, Color, FT, Target (m), Roll, Aktual (m), Progres, Status. Lebar kolom sama dengan referensi. Header tetap, hanya isi tabel yang scroll.
- Baris BREAK/JSU/ISHOMA/ASAKAI/TTMSB: abu, teks di tengah.
- Tinggi baris 40px; baris berjalan 58px, latar #ecf3ff, animasi glow. Klik baris membuka detail Foam, Size foam, Tricot, No. setting.
- Chip filter dengan jumlah: Semua, Selesai, Berjalan, Terlewat, Menunggu. Baris istirahat hanya tampil di "Semua".

## Jangkar item berjalan
- `list.scrollTo({ top: max(0, row.offsetTop - list.clientHeight * 0.35), behavior: 'smooth' })`; container `position: relative`.
- Dipanggil saat slide 2 dibuka (termasuk saat load), item berjalan berganti, data diperbarui, atau filter berubah.
- Wheel/touch/pointer pada daftar: jangkar berhenti, tampil tombol "Ke item berjalan", kembali otomatis setelah 12 detik tanpa interaksi.

## Slide dan animasi
- Slide awal: Ringkasan. Autoplay aktif, 20 detik per slide.
- Autoplay berhenti saat user scroll manual atau membuka detail baris.
- Geser horizontal 0,7s `cubic-bezier(.65,0,.35,1)`; slide tersembunyi `visibility:hidden`.
- Toast kanan atas, lebar 340px, maksimal 3, hilang 5 detik dengan bar waktu, bisa ditutup; masuk dengan spring dari kanan (pakai `motion`). Jenis: sukses (scan / item selesai), warning (di bawah target / item ditutup kurang), error (downtime).
- Hormati `prefers-reduced-motion`.

## Aturan data
- Satuan utama meter. Format ribuan Indonesia (3.600), desimal koma.
- Schedule = total meter blok produksi pada revisi aktif. Actual = total meter hasil scan. Balance = Actual - Schedule. Persentase = Actual / Schedule x 100 (aman jika schedule 0).
- Target s.d. sekarang = blok yang sudah lewat + porsi proporsional blok yang sedang dalam jamnya.
- Schedule per jam: bagi meter blok secara proporsional ke jam yang dilintasi. Actual per jam: dari waktu scan. Jam istirahat tidak ditampilkan.
- Status: Selesai = actual >= target. Berjalan = blok belum selesai dengan scan terbaru; jika belum ada scan, blok yang jam sekarang ada di rentangnya. Terlewat = bukan Berjalan, jam selesai sudah lewat, actual < target. Menunggu = sisanya. Hanya boleh satu Berjalan.
- Loss downtime = menit x (meter blok / menit blok) pada blok saat kejadian.
- Estimasi selesai = sekarang + sisa meter / kecepatan standar blok.
- Meter per roll berbeda tiap item, jangan di-hardcode.
- Aturan status, loss, dan estimasi di atas adalah asumsi: konfirmasikan ke saya sebelum diimplementasikan.

## Realtime
- Broadcast event saat scan tersimpan, downtime tercatat, dan schedule direvisi, di channel per tanggal.
- Saat event diterima: ambil ulang payload, update tanpa reload (ApexCharts `updateSeries`), tampilkan toast, jangkar ulang jika sedang mengikuti.
- Isi QR dari sistem lain belum diketahui. Jangan buat parser QR; baca data dari tabel scan saja.

## Kriteria selesai
- Di 1600x900 dan 1920x1080 tidak ada scroll halaman dan tidak ada konten terpotong.
- Screenshot kedua slide cocok dengan referensi (jarak, ukuran, warna, teks).
- Angka kedua slide berasal dari schedule yang sama dan konsisten.
- Keadaan kosong (belum ada schedule/scan/downtime) tampil rapi.
- Tidak ada error di console.
