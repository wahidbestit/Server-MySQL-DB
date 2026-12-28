# DBMaster Studio

Antarmuka PHP untuk mengelola database MySQL melalui browser.

## Menjalankan secara lokal

Siapkan PHP 8.4 dengan ekstensi `pdo_mysql`, `mbstring`, dan `openssl`, serta server MySQL yang dapat diakses. Tidak diperlukan Composer atau proses build JavaScript.

Jalankan dari direktori proyek dengan PowerShell.

```powershell
php -S 127.0.0.1:8090 server.php
```

Buka http://127.0.0.1:8090 di browser. Ikuti pengaturan akun pada kunjungan pertama, lalu masukkan detail koneksi MySQL. Tekan Ctrl+C untuk menghentikan server. Port dapat diganti jika sudah digunakan.

`start.bat` juga tersedia untuk Windows. Periksa alamat bind di dalamnya sebelum digunakan pada jaringan bersama.

## Pemeriksaan dasar

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
node --check assets/app.js
node --check assets/views.js
```

Pengujian operasi database memerlukan koneksi MySQL. Gunakan database uji untuk operasi yang mengubah struktur atau data. Penyalinan tabel dengan data membuat struktur terlebih dahulu. Jika pengisian gagal, periksa tabel tujuan sebelum mencoba kembali.
