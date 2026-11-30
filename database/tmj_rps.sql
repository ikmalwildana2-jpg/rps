-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 01, 2026 at 11:54 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tmj_rps`
--

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` varchar(40) NOT NULL,
  `message` varchar(500) NOT NULL,
  `link` varchar(255) NOT NULL DEFAULT '',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `message`, `link`, `is_read`, `created_at`) VALUES
(1, 'u5', 'Anda ditugaskan sebagai pengampu dadadadsad. Silakan isi konten RPS.', 'index.php?page=detail&id=r7e6399634c446164', 0, '2026-10-19 03:33:01'),
(2, 'u6', 'Anda ditugaskan sebagai pengampu dadadadsad. Silakan isi konten RPS.', 'index.php?page=detail&id=r7e6399634c446164', 0, '2026-10-19 03:33:01');

-- --------------------------------------------------------

--
-- Table structure for table `rps`
--

CREATE TABLE `rps` (
  `id` varchar(40) NOT NULL,
  `kode_dokumen` varchar(80) NOT NULL,
  `status` enum('draft','submitted','approved','revisi') NOT NULL DEFAULT 'draft',
  `identitas_json` longtext NOT NULL,
  `otorisasi_json` longtext NOT NULL,
  `konten_json` longtext NOT NULL,
  `review_json` longtext NOT NULL,
  `created_by` varchar(40) DEFAULT NULL,
  `lock_user_id` varchar(40) DEFAULT NULL,
  `lock_at` bigint(20) DEFAULT NULL,
  `created_at` date NOT NULL,
  `updated_at` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rps`
--

INSERT INTO `rps` (`id`, `kode_dokumen`, `status`, `identitas_json`, `otorisasi_json`, `konten_json`, `review_json`, `created_by`, `lock_user_id`, `lock_at`, `created_at`, `updated_at`) VALUES
('r1', '426P2110922', 'draft', '{\"namaMK\":\"Workshop Multimedia\",\"kodeMK\":\"426P2110922\",\"rumpunMK\":\"IT Multimedia\",\"semester\":1,\"tahunAkademik\":\"2025/2026\",\"bobotTeori\":0,\"bobotPraktik\":2,\"bentukPembelajaran\":\"Praktikum\",\"metodePembelajaran\":\"Project Based Learning\",\"strategiPembelajaran\":\"Pembelajaran berbasis produk\",\"modalitas\":\"Blended Learning\",\"tanggalPenyusunan\":\"2025-08-01\"}', '{\"penjaminanMutu\":\"Syahrir, S.T., M.T.\",\"dosenPengembang\":\"Syahrir, S.T., M.T.\",\"ketuaProdi\":\"Nurul Khaerani Hamzidah, S.T., M.T\"}', '{\"prasyarat\":\"-\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\",\"deskripsi\":{\"singkat\":\"Mata kuliah ini membahas tentang proses perancangan dan produksi desain visual untuk kebutuhan branding produk secara praktikal dengan beban 2 SKS. Muatan mata kuliah mencakup penggunaan aplikasi desain grafis seperti Corel Draw, Adobe Illustrator, dan Photoshop untuk perancangan desain branding produk. Kemudian dilanjutkan proses produksi hasil desain dengan memanfaatkan alat percetakan produk seperti mesin press sablon kaos/totebag dan mesin press tumbler/mug. Disajikan untuk mahasiswa semester pertama di Prodi D4 Teknik Multimedia dan Jaringan pada Laboratorium Multimedia dan Animasi.\"},\"cpl\":[{\"kode\":\"CPL 3\",\"deskripsi\":\"Mampu mengembangkan desain visual untuk kebutuhan branding produk dengan menerapkan prinsip dasar desain secara kreatif dan profesional, menggunakan perangkat lunak editor grafis sesuai standar industri atau DUDI\"}],\"ikCpl\":[{\"kode\":\"IK-CPL 3\",\"deskripsi\":\"Mampu merancang dan memproduksi desain visual branding produk menggunakan perangkat lunak grafis serta alat pencetakan secara tepat dan terampil.\"}],\"tujuan\":[{\"kode\":\"TB 1\",\"deskripsi\":\"Mahasiswa menunjukkan keterampilan inovatif, kreatif, dan bertanggung jawab dalam membuat desain visual untuk kebutuhan branding produk.\"}],\"cpmk\":[],\"kad\":[{\"kode\":\"KAD 1\",\"deskripsi\":\"Mahasiswa mampu menggunakan aplikasi desain grafis secara terampil dan bertanggung jawab untuk menghasilkan desain visual yang menarik dan kreatif.\"},{\"kode\":\"KAD 2\",\"deskripsi\":\"Mahasiswa mampu mengoperasikan alat press sablon secara terampil dan bertanggung jawab untuk pencetakan hasil desain pada berbagai produk.\"}],\"pokokBahasan\":[{\"kode\":\"MP-1\",\"nama\":\"Corel Draw\"},{\"kode\":\"MP-2\",\"nama\":\"Adobe Illustrator\"},{\"kode\":\"MP-3\",\"nama\":\"Adobe Photoshop\"},{\"kode\":\"MP-4\",\"nama\":\"Teknik Pencetakan Desain Produk\"}],\"penilaian\":[{\"kad\":\"KAD 1\",\"bobot\":\"60\",\"bentuk\":\"Unjuk Kerja (Keaktifan Praktikum)\\nTugas Praktikum\",\"cpl\":\"CPL 3\"},{\"kad\":\"KAD 2\",\"bobot\":\"40\",\"bentuk\":\"Unjuk Kerja (Keaktifan Praktikum)\\nTugas Praktikum\",\"cpl\":\"CPL 3\"}],\"referensiUtama\":[{\"teks\":\"Modul praktikum Corel Draw, Teknik Multimedia dan Jaringan\"},{\"teks\":\"Modul praktikum Adobe Illustrator, Teknik Multimedia dan Jaringan\"},{\"teks\":\"Modul praktikum Adobe Photoshop, Teknik Multimedia dan Jaringan\"},{\"teks\":\"Pengantar Cetak Sablon, Modul Pelatihan Desain Grafis, Kemdikbud.\"}],\"referensiPendukung\":[{\"teks\":\"Kumpulan buku dan artikel dalam bidang desain grafis dan pencetakan desain produk\"}],\"rincianSesi\":[{\"minggu\":\"1-4\",\"kad\":\"KAD 1\",\"pokokBahasan\":\"Corel Draw\",\"pustaka\":\"Modul praktikum Corel Draw, Teknik Multimedia dan Jaringan\",\"modalitas\":\"Blended Learning\",\"bentuk\":\"Praktikum\",\"strategi\":\"Pembelajaran berbasis produk\",\"metode\":\"Project based learning\",\"durasiLuring\":\"Praktikum (4x2x100\\\\\")\",\"durasiDaring\":\"PT (4x2x70\\\\\")\",\"pengalaman\":\"Membaca materi pada bahan ajar dan referensi lain yang relevan, dan mengerjakan praktikum\",\"kriteria\":\"Kriteria:\\nKriteria Unjuk Kerja (14)\\n14 = hadir dan aktif saat praktikum\\n7 = hadir dan tidak aktif saat praktikum\\nKriteria Tugas (6)\\n6 = menghasilkan desain visual yang baik dan sesuai dengan prinsip dasar desain\\n4 = menghasilkan desain visual yang cukup baik dan cukup sesuai dengan prinsip dasar desain\\n2 = menghasilkan desain visual yang kurang baik dan kurang sesuai dengan prinsip dasar desain\\nBentuk:\\nUnjuk Kerja (Keaktifan Praktikum), Tugas Praktikum\",\"indikator\":\"Ketuntasan:\\nMenggunakan aplikasi Corel Draw dengan terampil\\nMembuat desain visual sesuai prinsip dasar desain\",\"bobot\":\"20\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\"},{\"minggu\":\"5-8\",\"kad\":\"KAD 1\",\"pokokBahasan\":\"Adobe Illustrator\",\"pustaka\":\"Modul praktikum Adobe Illustrator, Teknik Multimedia dan Jaringan\",\"modalitas\":\"Blended Learning\",\"bentuk\":\"Praktikum\",\"strategi\":\"Pembelajaran berbasis produk\",\"metode\":\"Project based learning\",\"durasiLuring\":\"Praktikum (4x2x100\\\\\")\",\"durasiDaring\":\"PT (4x2x70\\\\\")\",\"pengalaman\":\"Membaca materi pada bahan ajar dan referensi lain yang relevan, dan mengerjakan praktikum\",\"kriteria\":\"Kriteria:\\nKriteria Unjuk Kerja (14)\\n14 = hadir dan aktif saat praktikum\\n7 = hadir dan tidak aktif saat praktikum\\nKriteria Tugas Praktikum (6)\\n6 = menghasilkan desain visual yang baik dan sesuai dengan prinsip dasar desain\\n4 = menghasilkan desain visual yang cukup baik dan cukup sesuai dengan prinsip dasar desain\\n2 = menghasilkan desain visual yang kurang baik dan kurang sesuai dengan prinsip dasar desain\\nBentuk:\\nUnjuk Kerja (Keaktifan Praktikum), Tugas Praktikum\",\"indikator\":\"Ketuntasan:\\nMenggunakan aplikasi Adobe Illustrator dengan terampil\\nMembuat desain visual sesuai prinsip dasar desain\",\"bobot\":\"20\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\"},{\"minggu\":\"9-12\",\"kad\":\"KAD 1\",\"pokokBahasan\":\"Adobe Photoshop\",\"pustaka\":\"Modul praktikum Adobe Photoshop, Teknik Multimedia dan Jaringan\",\"modalitas\":\"Blended Learning\",\"bentuk\":\"Praktikum\",\"strategi\":\"Pembelajaran berbasis produk\",\"metode\":\"Project based learning\",\"durasiLuring\":\"Praktikum (4x2x100\\\\\")\",\"durasiDaring\":\"PT (4x2x70\\\\\")\",\"pengalaman\":\"Membaca materi pada bahan ajar dan referensi lain yang relevan, dan mengerjakan praktikum\",\"kriteria\":\"Kriteria:\\nKriteria Unjuk Kerja (14)\\n14 = hadir dan aktif saat praktikum\\n7 = hadir dan tidak aktif saat praktikum\\nKriteria Tugas Praktikum (6)\\n6 = menghasilkan desain visual yang baik sesuai prinsip dasar desain\\n4 = menghasilkan desain visual yang cukup baik dan cukup sesuai dengan prinsip dasar desain\\n2 = menghasilkan desain visual yang kurang baik dan kurang sesuai dengan prinsip dasar desain\\nBentuk:\\nUnjuk Kerja (Keaktifan Praktikum), Tugas Praktikum\",\"indikator\":\"Ketuntasan:\\nMenggunakan aplikasi Adobe Photoshop dengan terampil\\nMembuat desain visual sesuai prinsip dasar desain\",\"bobot\":\"20\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\"},{\"minggu\":\"13-14\",\"kad\":\"KAD 2\",\"pokokBahasan\":\"Teknik Pencetakan Desain Produk\",\"pustaka\":\"Pengantar Cetak Sablon, Modul Pelatihan Desain Grafis, Kemdikbud\",\"modalitas\":\"Blended Learning\",\"bentuk\":\"Praktikum\",\"strategi\":\"Pembelajaran berbasis produk\",\"metode\":\"Project based learning\",\"durasiLuring\":\"Praktikum (2x2x100\\\\\")\",\"durasiDaring\":\"PT (2x2x70\\\\\")\",\"pengalaman\":\"Membaca materi pada bahan ajar dan referensi lain yang relevan, dan mengerjakan praktikum\",\"kriteria\":\"Kriteria:\\nKriteria Unjuk Kerja (14)\\n14 = hadir dan aktif saat praktikum\\n7 = hadir dan tidak aktif saat praktikum\\nKriteria Tugas Praktikum (6)\\n6 = menerapkan teknik pencetakan desain pada produk dengan baik dan rapi\\n4 = menerapkan teknik pencetakan desain pada produk dengan cukup baik dan rapi\\n2 = menerapkan teknik pencetakan desain pada produk dengan kurang baik dan rapi\\nBentuk:\\nUnjuk Kerja (Keaktifan Praktikum), Tugas Praktikum\",\"indikator\":\"Ketuntasan:\\nMengoperasikan alat press sablon dengan terampil\\nMencetak hasil desain pada baju dan totebag dengan rapi sesuai teknik pencetakan desain\",\"bobot\":\"20\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\"},{\"minggu\":\"15-16\",\"kad\":\"KAD 2\",\"pokokBahasan\":\"Teknik Pencetakan Desain Produk\",\"pustaka\":\"Pengantar Cetak Sablon, Modul Pelatihan Desain Grafis, Kemdikbud\",\"modalitas\":\"Blended Learning\",\"bentuk\":\"Praktikum\",\"strategi\":\"Pembelajaran berbasis produk\",\"metode\":\"Project based learning\",\"durasiLuring\":\"Praktikum (2x2x100\\\\\")\",\"durasiDaring\":\"PT (2x2x70\\\\\")\",\"pengalaman\":\"Membaca materi pada bahan ajar dan referensi lain yang relevan, dan mengerjakan praktikum\",\"kriteria\":\"Kriteria:\\nKriteria Unjuk Kerja (14)\\n14 = hadir dan aktif saat praktikum\\n7 = hadir dan tidak aktif saat praktikum\\nKriteria Tugas Praktikum (6)\\n6 = menerapkan teknik pencetakan desain pada produk dengan baik dan rapi\\n4 = menerapkan teknik pencetakan desain pada produk dengan cukup baik dan rapi\\n2 = menerapkan teknik pencetakan desain pada produk dengan kurang baik dan rapi\\nBentuk:\\nUnjuk Kerja (Keaktifan Praktikum), Tugas Praktikum\",\"indikator\":\"Ketuntasan:\\nMengoperasikan alat press sablon dengan terampil\\nMencetak hasil desain pada mug dan tumbler dengan rapi sesuai teknik pencetakan desain\",\"bobot\":\"20\",\"mediaPembelajaran\":\"E-learning\",\"sumberBelajar\":\"Buku, Modul Praktikum, Referensi Elektronik\"}],\"contributions\":{\"u2\":{\"count\":1,\"lastAt\":\"2026-11-01T19:37:00+08:00\"}}}', '{\"history\":[],\"catatan\":[],\"checklist\":[]}', 'u1', NULL, NULL, '2025-08-01', '2025-08-01');

-- --------------------------------------------------------

--
-- Table structure for table `rps_assignments`
--

CREATE TABLE `rps_assignments` (
  `rps_id` varchar(40) NOT NULL,
  `user_id` varchar(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rps_assignments`
--

INSERT INTO `rps_assignments` (`rps_id`, `user_id`) VALUES
('r1', 'u2'),
('r1', 'u5');

-- --------------------------------------------------------

--
-- Table structure for table `rps_history`
--

CREATE TABLE `rps_history` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `rps_id` varchar(40) NOT NULL,
  `user_id` varchar(40) DEFAULT NULL,
  `actor_name` varchar(180) NOT NULL,
  `action` varchar(180) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` varchar(40) NOT NULL,
  `nama` varchar(180) NOT NULL,
  `username` varchar(80) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','dosen','koops') NOT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `signature_photo` varchar(255) DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `nama`, `username`, `password_hash`, `role`, `created_at`) VALUES
('u04442303aa76e10e', 'Alvian Bastian, S.ST.,M.Sc.', '198709052019031006', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u04f55c1dcfd69e54', 'Dr. Ir. Nurhayati, S.Si.,M.T.,IPM.', '197205032000122001', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u1', 'Admin TMJ', 'admin', '$2y$10$UVMX51i.YDha6GzGZHQXw.hiZaao7gu1yyYVLk5eHPDTq.stNXD4m', 'admin', '2026-10-19 02:56:58'),
('u169bbdb54f9612cd', 'Andi Syarwani, S.ST.,M.T.', '199108032024062002', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u2', 'Syahrir, S.T., M.T.', 'dosen', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-19 02:56:58'),
('u3', 'Nurul Khaerani Hamzidah, S.T., M.T', 'koops', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'koops', '2026-10-19 02:56:58'),
('u42ade0211567e80c', 'Nurhikmayana Janna, S.T.,M.Kom.', '199407182024062001', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u4322818b3ec7c2ae', 'Muhammad Ilyas Syarif, S.ST.,M.Kom.', '198005052006041003', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u4d9d6232b0cd960f', 'Muhammad RIjal, S.Kom.,M.Kom.', '199805032025061005', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u4e080d22b2b4133b', 'Ainun Jariyah, S.ST.,M.T.', '198909072022032007', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-21 09:59:15'),
('u4e724e90dd22b5b1', 'Harun Musa, S.Kom.,M.Kom.', '199007172025061003', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u5', 'Ainun Jariyah, S.T., M.T.', 'dosen2', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-19 02:56:58'),
('u503b7ef9d547a7ac', 'Nur Ichzan AS, S.Si.,M.Si.', '198904192024211022', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u594f96e39d7fb01d', 'Andi Hamdianah, S.Kom.,M.Kom.', '199210202025062007', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u6', 'Muh. Irsan S., S.Kom., M.T', 'dosen3', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-19 02:56:59'),
('u67395d96e9e1cd11', 'Irvan Muzakkir, S.Kom.,M.Kom.', '198603112024211017', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('u7f15f7f0e9b7cc8b', 'Nurul Khaerani Hamzidah, S.T.,M.T.', '198908142019032020', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'koops', '2026-10-21 09:59:15'),
('u86e1e847ef8317fb', 'Syahrir, S.T.,M.T.', '198512192015041003', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-21 09:59:15'),
('u9d00c54817ee7e97', 'Sri Suci Indasari, S.Kom.,M.Kom.', '199711052024062001', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ua47f0e6ec26cb5e2', 'Andi Asyraf Furqan, S.Kom.,M.Kom.', '199611122024061002', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ua7a865dcf4dd2061', 'M. Rudini Kurniawan Amiruddin, S.ST.,M.T.', '199505252024061001', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('uab3eff908652a17f', 'Muh. Irsan S, S.Kom.,M.T.', '199106172022031005', '$2y$10$cfLpAuP0Gt/ASq5yzOomLOIA.TGECjzgVQQbQ8MbUhNdAWF9j3Mzq', 'dosen', '2026-10-21 09:59:15'),
('ub6d09baf46c5dbe3', 'Achmad Zulfajri Syaharuddin, S.ST.,M.T.', '199611022024061003', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ucdd298c02e1e20b3', 'Mardawia Mabe Parenreng, S.ST.,M.T.', '198610172015042002', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ud6791317ad306d1f', 'Nur Ilham Asnawi, S.Pd.,M.Pd.', '199607212025061008', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ud9ed4e4b711a4e60', 'Muh. Ahyar, S.ST.,M.T.', '198410272008121003', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('ue39a2724ddc29027', 'Asriyadi, S.ST.,M.Eng.', '197708142003121002', '$2y$10$i.qh.M27LktN5hv3hFW0QOb32jR.K4jsiG.jo.pQcyJDbuy1sT8T6', 'dosen', '2026-10-21 09:53:47'),
('uefec275715b69c4c', 'calmal, S.T,M.T', 'dosen4', '$2y$10$gv4Lc9Or5Z1gvxzOYfZp2ulf.hrd7wYRMYX8AttPOTVJLXkwVR1Rq', 'dosen', '2026-10-19 03:40:10');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user` (`user_id`,`is_read`,`created_at`);

--
-- Indexes for table `rps`
--
ALTER TABLE `rps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rps_status` (`status`),
  ADD KEY `fk_rps_creator` (`created_by`),
  ADD KEY `fk_rps_lock_user` (`lock_user_id`);

--
-- Indexes for table `rps_assignments`
--
ALTER TABLE `rps_assignments`
  ADD PRIMARY KEY (`rps_id`,`user_id`),
  ADD KEY `fk_assignment_user` (`user_id`);

--
-- Indexes for table `rps_history`
--
ALTER TABLE `rps_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rps_history_latest` (`rps_id`,`created_at`,`id`),
  ADD KEY `fk_rps_history_user` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `rps_history`
--
ALTER TABLE `rps_history`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rps`
--
ALTER TABLE `rps`
  ADD CONSTRAINT `fk_rps_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_rps_lock_user` FOREIGN KEY (`lock_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `rps_assignments`
--
ALTER TABLE `rps_assignments`
  ADD CONSTRAINT `fk_assignment_rps` FOREIGN KEY (`rps_id`) REFERENCES `rps` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_assignment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rps_history`
--
ALTER TABLE `rps_history`
  ADD CONSTRAINT `fk_rps_history_rps` FOREIGN KEY (`rps_id`) REFERENCES `rps` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_rps_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
