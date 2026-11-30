# Sistem Manajemen RPS TMJ

## Menjalankan di XAMPP

1. Letakkan proyek di `C:\xampp\htdocs\rps`.
2. Jalankan Apache dan MySQL melalui XAMPP Control Panel.
3. Buat database dan tabel dengan mengimpor `database/schema.sql` melalui phpMyAdmin.
4. Sesuaikan kredensial MySQL di `config.php` jika berbeda dari pengaturan default XAMPP.
5. Buka `http://localhost/rps/`.

Akun demo memakai password `123456`:

- Admin: `admin`
- Dosen: `dosen`, `dosen2`, atau `dosen3`
- Koordinator prodi: `koops`

Data aplikasi disimpan di MySQL. Logo bersama berada di `public/`, sedangkan stylesheet aplikasi berada di `assets/css/app.css`.
