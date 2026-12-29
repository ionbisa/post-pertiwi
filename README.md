# Pertiwi Fashion Management — v0.1

Fondasi aplikasi operasional **tanpa Docker**: Laravel 13, Inertia 2, React 19, TypeScript, Bootstrap 5, SCSS, Vite. Database operasional: MariaDB/MySQL (InnoDB).

## Yang sudah berfungsi

- Login berbasis session, regenerasi session, pembatasan percobaan login, dan logout.
- Akun operator penuh dibuat melalui CLI; tidak ada akun/password bawaan atau pendaftaran publik.
- Master SKU, kategori Pajamas/One Set/Daster/Gamis/Mukenah (tanpa ukuran), konveksi, nama/motif, warna, ukuran, dan harga ritel.
- Master member dengan dukungan beli putus dan titip jual sekaligus.
- Penerimaan stok, distribusi titipan, penjualan ritel, beli putus, laporan penjualan titipan.
- Pengembalian titipan dan retur penjualan dari pembeli/reseller. Retur penjualan terhubung ke item asal, memakai harga asal, dan dibatasi jumlahnya.
- Barang retur layak jual masuk gudang; barang bermasalah masuk karantina.
- Kartu stok dan saldo per lokasi. Stok titipan tetap milik Pertiwi; beli putus keluar dari persediaan Pertiwi.
- Dashboard omzet minggu berjalan (Senin–Minggu), bulan berjalan, tahun berjalan; terpisah per kanal. Zona waktu Asia/Jakarta.
- Invoice penjualan melalui halaman cetak browser; bisa disimpan sebagai PDF.
- Transaksi database, penguncian produk, penolakan stok negatif, dan kunci idempotensi untuk klik kirim berulang.
- Pencatatan tanggal, petugas, dan keterangan transaksi. Dokumen yang dibukukan tidak memiliki endpoint edit/hapus.

## Batas versi ini

Ini versi awal untuk pengembangan dan uji alur, belum sistem operasional lengkap. Satu dokumen hanya memuat satu SKU. Input TikTok masih manual. Belum ada sinkronisasi marketplace, ekspedisi/resi, label alamat, pengelolaan pembayaran/piutang/refund, komisi, diskon, HPP/laba, batch dan utang konveksi, stok opname, reservasi, ekspor Excel, unggah foto, pagination server, atau hak akses terpisah admin/gudang/member. Semua akun yang dibuat memiliki akses penuh; jangan berikan akun versi ini kepada reseller.

Retur saat ini merupakan **pembukuan setelah barang diterima dan diperiksa**, bukan proses pengajuan/persetujuan. Pengembalian titipan memilih member dan SKU berdasarkan saldo; penelusuran ke dokumen penyerahan tertentu belum tersedia. Tukar barang dicatat sebagai retur dan transaksi pengganti terpisah dengan catatan nomor dokumen; penautan dan penyelesaian selisih uang belum tersedia. Tidak ada pelepasan barang karantina pada versi ini.

Omzet = nilai penjualan dibukukan − retur penjualan pada tanggal masing-masing dokumen. Tidak ada diskon pada versi ini. Omzet **bukan** uang diterima atau laba. Harga yang dimasukkan pada penjualan konsinyasi merupakan harga setoran yang menjadi penjualan Pertiwi; harga jual akhir member belum dilacak. Invoice bukan bukti pelunasan. Untuk pembatalan yang bukan retur fisik, jangan membuat retur palsu: mekanisme reversal akan ditambahkan.

Kartu stok menampilkan 100 pergerakan terakhir, transaksi 100 dokumen terakhir, pilihan penjualan asal 200 item terakhir. Saldo stok adalah saldo terkini, bukan saldo historis pada tanggal tertentu. Penerimaan harus dicatat sebelum pengeluaran; tanggal mundur tidak melakukan validasi saldo historis.

## Kebutuhan komputer

- PHP **8.3 atau lebih baru** beserta ekstensi yang diperlukan Composer/Laravel: antara lain PDO MySQL, mbstring, XML/DOM, ctype, curl, fileinfo, openssl, tokenizer, dan session.
- Untuk pengujian otomatis: PDO SQLite/SQLite3 dan ekstensi PHPUnit.
- Composer 2, Node.js **22.12+** (atau Node 24 LTS), npm.
- MariaDB/MySQL, VS Code, Git.

PHP 8.2 dari XAMPP perlu diperbarui atau gunakan PHP CLI terpisah. Database XAMPP tetap dapat dipakai. Jalankan `php -v`, `composer --version`, `node -v`, dan `npm -v` terlebih dahulu. Jangan menyalin binary runtime pengujian dari workspace ini ke komputer Anda.

## Instalasi tanpa Docker

Ekstrak folder `pertiwi-fashion` ke direktori proyek Anda, lalu buka terminal di folder tersebut.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Buat database kosong melalui phpMyAdmin atau klien database:

```sql
CREATE DATABASE pertiwi_fashion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Sesuaikan `.env` dengan koneksi lokal:

```dotenv
APP_NAME="Pertiwi Fashion"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pertiwi_fashion
DB_USERNAME=root
DB_PASSWORD=
```

Gunakan username/password sesuai database Anda. Kemudian:

```bash
php artisan migrate --seed
php artisan app:create-owner
```

Perintah pembuatan akun akan meminta nama, email, dan password minimal 12 karakter secara interaktif. Tidak ada password yang disimpan di source code.

Terminal pertama:

```bash
php artisan serve
```

Terminal kedua:

```bash
npm run dev
```

Buka **http://127.0.0.1:8000** dan masuk menggunakan akun yang dibuat. Alternatif: `composer run dev` untuk menjalankan kedua proses bersama.

### Data contoh opsional

```bash
php artisan db:seed --class=DemoSeeder
```

Hanya boleh pada `APP_ENV=local`, setelah owner dibuat. Menambahkan 3 SKU dari contoh dan satu member contoh, **tanpa saldo stok atau omzet fiktif**. Kode HJA untuk Biru dipertahankan dari referensi pengguna, bukan asumsi arti kode. Lewati demo jika ingin mulai dengan data asli.

## Uji alur pertama

1. Tambahkan produk/SKU dan member.
2. Di Transaksi, catat barang masuk 100 pcs.
3. Catat kirim titipan 20 pcs ke member: gudang 80, titipan 20, omzet 0.
4. Catat beli putus 10 pcs ke member: gudang 70, titipan 20, omzet sesuai harga beli putus.
5. Catat penjualan titipan 8 pcs: titipan 12, omzet bertambah sesuai harga setoran.
6. Catat pengembalian titipan 2 pcs layak jual: gudang 72, titipan 10, omzet tidak berubah.
7. Retur penjualan wajib memilih transaksi asal dan mengisi alasan/kondisi. Coba retur melebihi jumlah asal: harus ditolak.
8. Buka dashboard dan invoice. Ingat invoice belum memiliki status pembayaran.

Jangan menginput data operasional sesungguhnya sebelum tahap pembayaran, audit kewenangan, backup, dan pengujian MariaDB bersama selesai.

## Pemeriksaan kode

```bash
php artisan test
npm run typecheck
npm run build
```

Test otomatis memakai SQLite in-memory sesuai `phpunit.xml`, terpisah dari database operasional. Pengujian locking paralel dan integrasi MariaDB tetap diperlukan sebelum produksi.

SCSS Bootstrap 5 masih mengeluarkan peringatan deprecation Sass `@import` dan fungsi bawaan; build berhasil. Penyesuaian tema ada di `resources/scss/app.scss`.

## Struktur penting

```text
app/Services/InventoryService.php        aturan pembukuan dan stok
app/Http/Controllers/                   login, master data, dashboard, transaksi
app/Models/                             model operasional
routes/web.php                          endpoint terlindungi login
routes/console.php                      pembuatan akun owner
resources/js/pages/                     halaman React + TypeScript
resources/scss/app.scss                  Bootstrap dan tema Royal Blue / Gold
resources/views/invoice.blade.php        invoice cetak
config/inertia.php                      koneksi halaman dan pengujian Inertia
database/migrations/                    struktur database
database/seeders/                        lokasi awal dan demo opsional
tests/Feature/OperationsTest.php         pengujian aturan bisnis
```

## Tahap berikutnya

1. Batch penerimaan/HPP, keranjang multi-SKU, diskon, dan reservasi stok.
2. Pembayaran, alokasi setoran, piutang, kredit/refund, serta tukar barang yang terhubung.
3. Hak akses owner/admin/gudang/finance/member, persetujuan retur dan stok opname.
4. Laporan historis, ekspor, pengiriman dan integrasi marketplace.

## Deployment nanti

Paket ini adalah source code, bukan instalasi siap produksi. Gunakan `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, user database khusus, backup terjadwal dan uji pemulihannya. Document root harus menunjuk ke folder `public`, bukan akar proyek. Jangan mengekspos `.env`. Build React dengan `npm ci && npm run build`; Node tidak wajib terus berjalan untuk melayani hasil build. Verifikasi kemampuan hosting sebelum deployment.
