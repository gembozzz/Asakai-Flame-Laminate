# Tugas: Desain ulang modal "Riwayat Join WIP" dan tambahkan fitur Edit

## Tujuan
Ubah modal Riwayat di `/production/join-wip` agar **tampilan, flow, dan logikanya sama** dengan `referensi-riwayat-join-wip.html`. Stack: Laravel, TailAdmin free, Alpine.js.

## Cara membaca referensi
- Formatnya komponen khusus (`<x-dc>`, `<sc-if>`, `<sc-for>`, `{{ }}`, `DCLogic`). Tidak bisa dijalankan langsung; runtime-nya jangan disalin.
- Markup, ukuran, warna, teks, ikon SVG, dan method di class adalah spesifikasi. `<sc-if>` -> `x-if`/`x-show`, `<sc-for>` -> `x-for`, state -> `Alpine.data`.
- Latar abu #667085 hanya kanvas; di aplikasi pakai overlay modal.
- Semua data (KUA14, jam, nama, kode, lot, meter) adalah contoh. Ambil dari database. Tanggal, "Shift", ID barang, WIP, fabric, foam, lot, catatan, dan badge "Stok otomatis" / "sesuai plan" harus dinamis dan hanya tampil jika sesuai data.

## Aturan kode
- Blade eksplisit tanpa array @php dan @foreach. 12 input defect ditulis satu per satu, di-bind ke `draft.defects.*`. `x-for` hanya untuk data dinamis (daftar riwayat, rincian NG, defect jenis lain, roll).
- Semua style lewat file CSS di bawah, bukan class arbitrary Tailwind, agar tidak hilang saat build. Gunakan `:class` untuk status, bukan menimpa `style`.
- Jangan ubah form Input Produksi dan tabel utama, kecuali memuat ulang angka setelah edit/hapus.

## Tahap 0: periksa dulu, lalu tunggu persetujuan
Baca controller, route, model, migration, dan Blade Riwayat, logika hapus, serta stok FIFO. Laporkan struktur sekarang, usulan migration untuk audit edit, dan apakah satu riwayat bisa memakai **lebih dari satu roll** atau punya OK/Dofu per roll. Referensi hanya menggambarkan satu roll; jika bisa banyak, usulkan cara editnya dan tanyakan saya. Jangan mengarang nama tabel atau kolom.

## Susunan modal (atas ke bawah)
1. Header: ikon riwayat dalam kotak biru muda, judul "Riwayat Join WIP", badge kode WIP, "tanggal · Shift", tombol tutup bulat.
2. Ringkasan: 4 card (Total pemakaian, Hasil OK + persentase OK/pemakaian dengan 1 desimal koma, Total NG, Dofu) dan bar komposisi.
3. Filter segmented: Semua (n), Ada NG (n), Tanpa NG (n); kanan: "Klik baris untuk melihat detail".
4. Daftar kartu, terbaru di atas, hanya area ini yang scroll. Baris: jam + tanggal (+ badge "Diedit"), avatar inisial + user + roll, Pemakaian, OK, NG (pill merah atau "Tanpa NG" hijau), Dofu, chevron berputar.
5. Detail (satu terbuka, default yang pertama): baris identitas (ID Barang, WIP Plan, WIP Actual, Fabric Code, Foam Code); panel "Rincian NG" (nama, meter, persen terhadap pemakaian dengan 1 desimal; panjang bar terhadap total NG; atau "✓ Tidak ada NG pada input ini") dengan tombol **Edit data ini**; panel "Roll WIP yang dipakai" dengan lot, catatan, dan **Hapus riwayat ini**.
6. Kosong: "Tidak ada riwayat untuk filter ini."

## Hapus
Tombol berubah menjadi konfirmasi di tempat: "Hapus input {jam}? Pemakaian {x} m akan dibatalkan." dengan "Batal" dan "Ya, hapus". Stok dikembalikan sesuai logika yang ada.

## Mode Edit
- Hanya data terpilih yang tampil, filter disembunyikan, detail diganti panel edit. Baris dan ringkasan tetap menampilkan nilai lama sampai disimpan. Baris tidak bisa ditutup saat mengedit.
- `draft` adalah salinan; "Batal" atau menutup modal membuangnya.
- OK dan Dofu: input dengan -/+, terisi nilai lama. NG = jumlah defect, tidak diketik.
- 12 defect: Curl, Deform, Dirty, Miss process, No bonding, Orange skin, Foam bantat, Wrinkle/fishbone, Pin hole, Galer, Not center, Dimensi. Plus "Jenis lain" (tidak kosong, tidak duplikat). Defect lama terisi dan boleh ditambah, dikurangi, atau dinolkan (0 = dihapus). Jenis lama di luar 12 tetap harus muncul.
- Semua meter bilangan bulat >= 0. OK tidak otomatis berubah saat NG diubah.
- **Pemakaian = OK + NG + Dofu**. Panel bawah: "Pemakaian {lama} m -> {baru} m", badge "+n m" / "−n m" / "tetap", dan salah satu: "Stok WIP akan berkurang lagi n m." / "n m dikembalikan ke stok WIP." / "Stok WIP tidak berubah."
- Jika OK + NG = 0: "Isi OK atau NG terlebih dahulu."
- Sukses: keluar mode edit, filter kembali "Semua", data itu terbuka, badge "Diedit", pesan hijau "✓ Perubahan input {jam} tersimpan."; card dan tabel halaman ikut diperbarui tanpa reload.

## Backend
- `PUT` pada route riwayat Join WIP (ikuti penamaan proyek), Form Request, cek hak akses. NG dan pemakaian dihitung di server.
- Satu DB transaction dengan `lockForUpdate`: ubah data, sinkronkan defect, sesuaikan stok sebesar **selisih** pemakaian. Tolak dengan pesan jelas jika stok tidak cukup (tanyakan saya jika stok otomatis boleh menambah).
- Simpan audit: siapa, kapan, nilai sebelum dan sesudah. Cegah submit ganda dan konflik edit (cek `updated_at`).
- Cek modul lain yang memakai data ini (misalnya Join Fabric atau Production Realtime) dan laporkan dampaknya.

## CSS: buat `join-wip-history.css`, muat di halaman Join WIP
Teleport modal ke body (`x-teleport="body"`). Hapus class modal lama yang bentrok. Font mengikuti Outfit.

```css
[x-cloak]{display:none!important}
.rw-overlay{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(16,24,40,.55);backdrop-filter:blur(4px);padding:20px}
.rw-modal{width:min(1200px,94vw);height:min(844px,94vh);height:min(844px,94dvh);display:flex;flex-direction:column;overflow:hidden;background:#fff;color:#101828;border-radius:24px;box-shadow:0 32px 64px -16px rgba(16,24,40,.45);animation:rw-pop .45s cubic-bezier(.22,1,.36,1) both}
.rw-modal button{cursor:pointer;transition:transform .2s,background .25s,border-color .25s,box-shadow .25s}
.rw-modal button:hover{filter:brightness(.97)}.rw-modal button:active{transform:scale(.97)}
.rw-modal :is(button,input):focus-visible{outline:2px solid #465fff;outline-offset:1px;box-shadow:0 0 0 4px rgba(70,95,255,.15)}
.rw-head{flex:none;display:flex;justify-content:space-between;align-items:center;padding:18px 28px;border-bottom:1px solid #e4e7ec}
.rw-title{display:flex;align-items:center;gap:14px}.rw-title h2{margin:0;font-size:20px;font-weight:600}
.rw-icon{width:48px;height:48px;border-radius:14px;background:#ecf3ff;color:#465fff;display:flex;align-items:center;justify-content:center}
.rw-code{background:#465fff;color:#fff;border-radius:99px;padding:3px 12px;font-size:13px;font-weight:600}
.rw-close{width:44px;height:44px;border-radius:50%;background:#f2f4f7;color:#475467;font-size:22px}
.rw-summary{flex:none;display:flex;flex-direction:column;gap:12px;padding:16px 28px;background:#f9fafb;border-bottom:1px solid #e4e7ec}
.rw-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.rw-stat{background:#fff;border:1px solid #e4e7ec;border-radius:14px;padding:10px 16px;font-size:13px}
.rw-stat strong{display:block;font-size:26px;font-weight:700}
.rw-composition{display:flex;gap:2px;height:10px;border-radius:9px;overflow:hidden;background:#e4e7ec;transform-origin:left;animation:rw-grow .8s ease-out both}
.rw-composition>span{flex-basis:0}
.rw-toolbar{flex:none;display:flex;justify-content:space-between;align-items:center;padding:12px 28px;font-size:13px;color:#667085}
.rw-tabs{display:flex;gap:4px;background:#f2f4f7;border-radius:10px;padding:4px}
.rw-tabs button{min-height:36px;padding:0 14px;border-radius:8px;color:#101828;font-weight:600}.rw-tabs button.is-active{background:#fff}
.rw-list{flex:1;min-height:0;overflow-y:auto;display:flex;flex-direction:column;gap:10px;padding:0 28px 20px}.rw-list.is-editing{padding-top:14px}
.rw-item{flex:none;border:1px solid #e4e7ec;border-radius:16px;overflow:hidden;animation:rw-rise .35s ease-out both}
.rw-item.is-open{border-color:#9cb9ff;box-shadow:0 8px 20px -10px rgba(70,95,255,.4)}
.rw-row{width:100%;display:grid;grid-template-columns:96px 220px repeat(4,minmax(0,1fr)) 40px;gap:12px;align-items:center;padding:12px 18px;text-align:left;background:#fff;font-size:14px}
.rw-item.is-open .rw-row{background:#f5f8ff}
.rw-time{font-size:20px;font-weight:600;display:block}.rw-muted{display:block;font-size:12px;color:#667085}
.rw-value{font-size:17px;font-weight:600}
.rw-user{display:flex;align-items:center;gap:10px;min-width:0}
.rw-avatar{flex:none;width:38px;height:38px;border-radius:50%;background:#dde9ff;color:#2a31d8;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:13px}
.rw-chevron{display:flex;justify-content:center;color:#475467;transition:transform .3s}.rw-item.is-open .rw-chevron{transform:rotate(180deg)}
.rw-pill{display:inline-block;border-radius:99px;padding:2px 10px;font-weight:600;font-size:13px;background:#d1fadf;color:#05603a}
.rw-pill.is-ng{background:#fee4e2;color:#912018}.rw-pill.is-warn{background:#fffaeb;color:#93370d}.rw-pill.is-info{background:#ecf3ff;color:#3641f5;font-size:11px}.rw-pill.is-neutral{background:#f2f4f7;color:#475467}
.rw-ok{color:#027a48}.rw-ng{color:#b42318}.rw-dofu{color:#93370d}
.rw-detail{display:flex;flex-direction:column;gap:12px;padding:14px 18px;background:#f9fafb;border-top:1px solid #e4e7ec;animation:rw-rise .3s ease-out both}
.rw-identity{margin:0;display:grid;grid-template-columns:.6fr 1fr 1fr 1fr 1.6fr;gap:12px;background:#fff;border:1px solid #e4e7ec;border-radius:12px;padding:12px 16px}
.rw-identity dt{font-size:12px;color:#667085}.rw-identity dd{margin:0;font-weight:600;overflow-wrap:anywhere}
.rw-panels{display:grid;grid-template-columns:1.2fr 1fr;gap:12px}
.rw-panel{display:flex;flex-direction:column;gap:10px;background:#fff;border:1px solid #e4e7ec;border-radius:12px;padding:12px 16px;font-size:14px}
.rw-panel h3{margin:0;font-size:14px;font-weight:600}
.rw-bar{height:8px;border-radius:9px;background:#f2f4f7;margin-top:4px}.rw-bar>span{display:block;height:8px;border-radius:9px;background:#f04438;transform-origin:left;animation:rw-grow .6s ease-out both}
.rw-clean,.rw-success{background:#ecfdf3;color:#05603a;border-radius:10px;padding:10px 14px;font-size:14px}.rw-success{margin:0 28px 10px;animation:rw-rise .3s both}
.rw-roll{display:flex;justify-content:space-between;align-items:center;gap:10px;border:1px dashed #d0d5dd;border-radius:10px;padding:10px 12px}
.rw-btn{min-height:44px;padding:0 18px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:#344054;font-weight:600;font-size:13px}
.rw-btn.is-primary{border-color:#465fff;background:#465fff;color:#fff}.rw-btn.is-danger-line{border-color:#fecdca;color:#b42318}.rw-btn.is-danger{border-color:#d92d20;background:#d92d20;color:#fff}.rw-btn.is-link{color:#3641f5}
.rw-bottom{margin-top:auto}
.rw-confirm{background:#fef3f2;color:#912018;border-radius:10px;padding:10px 12px;font-size:13px;animation:rw-rise .25s both}.rw-confirm>div{display:flex;gap:8px;margin-top:8px}.rw-confirm button{flex:1}
.rw-totals{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.rw-total{border:1px solid;border-radius:12px;padding:10px 14px;font-size:13px;font-weight:600}
.rw-total.is-ok{background:#f6fef9;border-color:#abefc6;color:#05603a}.rw-total.is-ng{background:#fffbfa;border-color:#fecdca;color:#b42318}.rw-total.is-dofu{background:#fffaeb;border-color:#fedf89;color:#93370d}
.rw-total strong{display:block;font-size:30px;line-height:50px}
.rw-stepper{display:flex;gap:8px;margin-top:6px}
.rw-square{flex:none;width:44px;height:44px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:#344054;font-size:18px;font-weight:600}
.rw-input{box-sizing:border-box;flex:1;width:100%;min-width:0;height:44px;border:1px solid #d0d5dd;border-radius:10px;text-align:center;font-size:16px;font-weight:600}
.rw-total .rw-input{font-size:22px;color:inherit}
.rw-defects{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.rw-defect{border:1px solid #e4e7ec;border-radius:12px;padding:6px 8px;background:#fff;font-size:13px;font-weight:600;transition:all .25s}.rw-defect.is-filled{border-color:#fda29b;background:#fef3f2}
.rw-defect .rw-stepper{margin-top:4px}
.rw-other{display:flex;align-items:center;gap:10px;font-size:13px;color:#475467}.rw-other .rw-input{flex:none;width:200px;text-align:left;padding:0 12px;font-weight:400;font-size:14px}
.rw-editfoot{display:flex;flex-wrap:wrap;align-items:center;gap:12px;background:#fff;border:1px solid #e4e7ec;border-radius:12px;padding:10px 14px;font-size:14px}
.rw-editfoot .rw-new{font-size:20px}.rw-editfoot .rw-error{margin-left:auto;color:#b42318;font-size:13px}
.rw-empty{padding:48px;text-align:center;color:#667085;border:1px dashed #d0d5dd;border-radius:16px}
@keyframes rw-pop{from{opacity:0;transform:translateY(24px) scale(.96)}to{opacity:1;transform:none}}
@keyframes rw-rise{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
@keyframes rw-grow{from{transform:scaleX(0)}to{transform:scaleX(1)}}
@media (max-width:1100px){.rw-row{grid-template-columns:80px repeat(4,minmax(0,1fr)) 32px}.rw-user{grid-column:1/-1;order:7}.rw-defects{grid-template-columns:repeat(2,minmax(0,1fr))}.rw-panels{grid-template-columns:1fr}.rw-identity{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:700px){.rw-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.rw-totals{grid-template-columns:1fr}.rw-modal{overflow-y:auto}.rw-list{flex:none;overflow:visible}}
@media (prefers-reduced-motion:reduce){.rw-overlay *{animation-duration:.01ms!important;transition-duration:.01ms!important}}
.dark .rw-modal{background:#101828;color:#f2f4f7}
.dark :is(.rw-summary,.rw-detail){background:#1d2939}
.dark :is(.rw-stat,.rw-row,.rw-identity,.rw-panel,.rw-defect,.rw-input,.rw-square,.rw-editfoot,.rw-btn:not(.is-primary,.is-danger)){background:#101828;border-color:#344054;color:#f2f4f7}
.dark .rw-defect.is-filled{background:#55160c;border-color:#f97066}
```
Composition bar: tiap `<span>` memakai `flex-grow` sebesar total OK/NG/Dofu (warna #12b76a, #f04438, #fdb022); NG dan Dofu `min-width:6px` jika > 0. Ini satu-satunya nilai yang boleh lewat `:style`.

## Test dan bukti
Contoh (A: OK 1000, Dofu 5; B: OK 54, Deform 6; C: OK 55, Curl 5, Dofu 2):
- Ringkasan: pemakaian 1.127, OK 1.109, NG 11, Dofu 7, OK 98,4%.
- Edit A menjadi OK 995, Deform 8, Dofu 6: pemakaian baris 1.009, badge "+4 m"; setelah simpan: 1.131 / 1.104 / 19 / 8.
- Batal tidak mengubah apa pun. OK 0 tanpa NG ditolak. Hapus memperbarui total dan stok.

Jalankan build, `php artisan view:clear`, hard refresh. Jika bisa membuka browser, screenshot 1920x1080 dan 1366x768 (lihat, edit, konfirmasi hapus) dan bandingkan dengan referensi. Laporkan file yang diubah dan apa yang belum bisa diverifikasi.
