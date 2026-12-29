# Kesiapan rilis Pertiwi Fashion — 29 Desember 2026

Source sudah lulus seluruh test yang tersedia pada SQLite dan pada database MySQL pengujian terpisah. Verifikasi ini belum merupakan deploy ke hosting tujuan atau uji pemulihan backup produksi.

## Hasil verifikasi

| Pemeriksaan | Hasil |
| --- | --- |
| Suite SQLite in-memory | 54 test, 1.126 assertion, seluruhnya lulus |
| Suite MySQL pada database sementara | 54 test, 1.126 assertion, seluruhnya lulus |
| Sintaks PHP | 71 file, tanpa error |
| TypeScript dan build Vite produksi | Berhasil |
| Composer manifest/lock | Valid |
| Dependency produksi dengan PHP aplikasi | Memenuhi persyaratan platform |
| Kompilasi cache konfigurasi, route, dan Blade | Berhasil di direktori sementara privat |
| `php artisan app:deployment-check` | Lulus pemeriksaan lokal |
| `git diff --check` | Lulus |

Test MySQL membuat database bernama `pertiwi_test_...`, menjalankan migrasi dan test di database tersebut, lalu menghapus hanya database sementara itu. Database operasional tidak dihapus atau di-reset. Perintah dapat diulang di lingkungan lokal/CI dengan `php scripts/test-mysql.php`. Akun database pengujian harus mempunyai izin membuat/menghapus database sementara; tidak perlu memberikan izin ini kepada akun aplikasi produksi.

## Penyelesaian sembilan test yang sebelumnya gagal

| Temuan | Penyelesaian |
| --- | --- |
| Test kewenangan kasir dan pengelolaan member dijalankan tanpa shift | Fixture kini membuat shift aktif sehingga yang diuji benar-benar pembatasan hak akses. Test tambahan memastikan operasi tetap diblokir sebelum shift dimulai. |
| Test duplikat SKU/foto memakai admin biasa | Operasi katalog diuji dengan master admin, sesuai Gate aplikasi. Penolakan admin biasa tetap diuji. |
| Kasir dapat menambahkan catatan pada transaksi kasir lain | Controller kini memeriksa `created_by` untuk dokumen maupun setoran reseller, selain cabang dan tanggal. |
| Test stok kasir tidak memiliki shift dan test katalog memakai peran yang keliru | Pengujian mengikuti shift aktif dan izin master admin tanpa membuka akses baru. |
| Test mengharapkan kasir ditolak dari `/report` | Kasir memang mempunyai halaman `CashierReport`; test sekarang memastikan halaman personal dan transaksi akun lain tidak ikut tampil. |
| Test login lama langsung menuju `/transaksi` | Alur sekarang diuji lengkap: login → dashboard → pilih shift → kasir. |
| Test mengharapkan `/member` merender halaman | Endpoint ini memang mengarahkan ke `/reseller`; test memeriksa redirect tersebut dan halaman tujuan. |

Pengujian MySQL selanjutnya menemukan perbedaan tipe hasil agregat dan harga dibanding SQLite. Jumlah stok/penjualan kini disajikan sebagai integer, agregat nilai uang sebagai angka, dan harga model sebagai desimal dua digit yang konsisten. Test pada kedua database kini lulus tanpa mengubah batas stok, harga historis, atau kewenangan akun.

Regresi tambahan mencakup penolakan shift yang salah, operasi sebelum/sesudah shift, penolakan pengambilalihan shift aktif dari perangkat kedua, dan pembatasan catatan setoran milik kasir sendiri.

## Konfigurasi server

- Gunakan PHP **8.3 atau lebih baru**, dengan ekstensi yang diminta Composer. PHP untuk web/FPM, CLI, dan Composer harus kompatibel.
- Gunakan database MySQL dengan akun khusus aplikasi. Isi kredensial pada `.env` server; jangan memasukkannya ke source control.
- Arahkan document root ke direktori **`public`**, aktifkan HTTPS, dan tolak akses langsung ke dotfile, termasuk `.user.ini`.
- Gunakan `.env.production.example` sebagai referensi: isi domain sebenarnya, database, dan APP_KEY. Tetapkan `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`.
- Pertahankan APP_KEY yang sudah digunakan pada instalasi lama. Jalankan `php artisan key:generate` hanya untuk instalasi baru yang belum memiliki key.
- Pastikan `storage` dan `bootstrap/cache` dapat ditulis proses PHP. Simpan `storage/app/private` secara persisten antar-rilis; foto produk, foto profil, dan bukti setoran berada di sana.
- Bukti setoran menerima gambar maksimal 5 MB. `public/.user.ini` menyediakan `upload_max_filesize=5M` dan `post_max_size=8M` untuk FPM/CGI yang mendukungnya. Konfigurasi PHP-FPM/web server/reverse proxy dapat mengesampingkannya; pastikan batas request proxy juga mencukupi. Konfigurasi ini tidak berlaku otomatis pada PHP CLI/built-in server.
- Jika memakai reverse proxy, konfigurasikan trusted proxy sesuai IP/topologi hosting agar URL HTTPS terbentuk dengan benar.

**Temuan mesin pengembangan:** command `composer` global memakai PHP 8.2, sedangkan command PHP pada proyek ini memakai PHP 8.5. Karena itu verifikasi dilakukan dengan `php /home/bhumi/composer.phar ...`. Pada hosting, gunakan jalur Composer PHAR dan PHP yang benar; jangan menyalin jalur lokal ini secara harfiah.

## Urutan rilis pada hosting

1. Siapkan domain, HTTPS, database, APP_KEY, direktori privat persisten, dan akun master admin. Untuk pembaruan instalasi aktif, buat backup database serta `storage/app/private`, verifikasi backup tersedia, lalu aktifkan maintenance sebelum migrasi.
2. Instal dependency menggunakan PHP yang sesuai:

   ```bash
   php /path/to/composer.phar install --no-dev --prefer-dist --optimize-autoloader
   php /path/to/composer.phar check-platform-reqs --no-dev
   ```

3. Buat aset di mesin build atau hosting yang menyediakan Node, lalu sertakan `public/build` pada rilis:

   ```bash
   npm ci
   npm run build
   ```

4. Pasang `.env` server dan jalankan migrasi incremental:

   ```bash
   php artisan migrate --force
   ```

   Untuk instalasi baru, `php artisan db:seed --force` menyiapkan gudang dan karantina awal. `php artisan app:create-owner` membuat master admin secara interaktif tanpa password bawaan. Seeder ini bukan data demo transaksi.

5. Verifikasi konfigurasi produksi dan buat cache:

   ```bash
   php artisan app:deployment-check --production
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

6. Akhiri maintenance setelah seluruh langkah berhasil. Lakukan smoke test melalui HTTPS: login setiap peran, pemilihan shift, hak akses katalog, penjualan/invoice, stok, setoran tunai/transfer dengan lampiran, cetak/PDF, tutup shift, dan rekap kasir. Pastikan gambar privat tetap bisa diakses melalui route yang berizin.
7. Jalankan backup otomatis untuk database **dan** file privat. Uji restore pada lingkungan terpisah sebelum memakai sistem sebagai satu-satunya catatan operasional.

`app:deployment-check --production` tidak mengubah data. Command memeriksa konfigurasi, koneksi/migrasi, cabang akun, aset, dan lokasi penyimpanan. Keberhasilan command tidak menggantikan pemeriksaan HTTPS, akses FPM aktual, backup/restore, dan smoke test pada hosting tujuan.

## Catatan nonblokir

Build masih melaporkan deprecation Sass dari Bootstrap dan ukuran bundle JavaScript. Keduanya merupakan warning build, bukan kegagalan kompilasi; pemutakhiran tema/bundle dapat dilakukan terpisah dari perbaikan ini.
