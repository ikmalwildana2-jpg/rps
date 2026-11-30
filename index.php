<?php 
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/print-renderer.php';

$user = current_user();
$page = (string) ($_GET['page'] ?? ($user ? 'dashboard' : 'login'));
$id = (string) ($_GET['id'] ?? '');

function field_label_html(string $label, bool $required = false, bool $optional = false): string
{
    $html = e($label);
    if ($required) {
        $html .= '<span class="required-mark" aria-hidden="true">*</span>';
    } elseif ($optional) {
        $html .= '<span class="optional-mark">(opsional)</span>';
    }
    return $html;
}

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function profile_photo_url(array $user): ?string
{
    $photo = $user['profile_photo'] ?? null;
    if (
        !is_string($photo)
        || !preg_match('/\Apublic\/profile-photos\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $photo)
    ) {
        return null;
    }

    $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $photo);
    if (!is_file($filePath)) {
        return null;
    }

    return $photo . '?v=' . (string) filemtime($filePath);
}

function guide_pdf_for_role(string $role): ?string
{
    $guideFiles = [
        'admin' => 'Buku Panduan RPS TMJ sebagai Admin.pdf',
        'dosen' => 'Buku Panduan WEB RPS TMJ Sebagai Dosen Pengampu.pdf',
        'koops' => 'Buku Panduan WEB RPS TMJ Sebagai Koordinator Prodi Koops.pdf',
    ];

    return $guideFiles[$role] ?? null;
}

function load_editor_lock(array $rps, array $user): ?array
{
    $lockDurationMs = 8 * 60 * 60 * 1000;
    $pdo = db();
    $now = (int) floor(microtime(true) * 1000);
    $stmt = $pdo->prepare('UPDATE rps SET lock_user_id = ?, lock_at = ? WHERE id = ? AND (lock_user_id IS NULL OR lock_user_id = ? OR lock_at < ?)');
    $stmt->execute([$user['id'], $now, $rps['id'], $user['id'], $now - $lockDurationMs]);
    $stmt = $pdo->prepare('SELECT lock_user_id, lock_at FROM rps WHERE id = ?');
    $stmt->execute([$rps['id']]);
    $lock = $stmt->fetch();
    if (!$lock || !$lock['lock_user_id'] || $lock['lock_user_id'] === $user['id']) {
        return null;
    }
    $names = user_names([$lock['lock_user_id']]);
    return ['id' => $lock['lock_user_id'], 'nama' => $names[$lock['lock_user_id']] ?? 'Pengguna'];
}

function handle_post(?array $user): void
{
    verify_csrf();
    $action = post_string('action');
    $pdo = db();
    
    if ($action === 'login' && $user) {
        flash('Anda sudah masuk. Keluar terlebih dahulu sebelum masuk ke akun lain.', 'error');
        redirect('index.php?page=dashboard');
    }

if ($action === 'forgot_password') {
    $username = post_string('username');
    $passwordSementara = (string) ($_POST['password_sementara'] ?? '');
    $passwordBaru = (string) ($_POST['password_baru'] ?? '');
    $konfirmasi = (string) ($_POST['konfirmasi_password'] ?? '');

    $stmt = $pdo->prepare(
        'SELECT id, password_hash, must_change_password
         FROM users WHERE username = ?'
    );
    $stmt->execute([$username]);
    $akun = $stmt->fetch();

    if (
        !$akun ||
        !password_verify($passwordSementara, $akun['password_hash']) ||
        (int) $akun['must_change_password'] !== 1
    ) {
        flash('Username atau password sementara tidak valid. Hubungi Admin jika perlu reset akun.', 'error');
        redirect('index.php?page=forgot_password');
    }

    if (strlen($passwordBaru) < 8) {
        flash('Password baru minimal 8 karakter.', 'error');
        redirect('index.php?page=forgot_password');
    }

    if ($passwordBaru !== $konfirmasi) {
        flash('Konfirmasi password tidak cocok.', 'error');
        redirect('index.php?page=forgot_password');
    }

    $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'UPDATE users
         SET password_hash = ?, must_change_password = 0
         WHERE id = ?'
    );
    $stmt->execute([$hash, $akun['id']]);

    flash('Password berhasil diubah. Silakan login dengan password baru.');
    redirect('index.php?page=login');
}

    if ($action === 'login') {
        $username = post_string('username');
        $password = (string) ($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $match = $stmt->fetch();
        if (!$match || !password_verify($password, $match['password_hash'])) {
            flash('Username atau password salah.', 'error');
            redirect('index.php?page=login');
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $match['id'];
        flash('Berhasil masuk.');
        redirect('index.php?page=dashboard');
    }

    if ($action === 'logout') {
        if ($user) {
            $stmt = $pdo->prepare('UPDATE rps SET lock_user_id = NULL, lock_at = NULL WHERE lock_user_id = ?');
            $stmt->execute([$user['id']]);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        redirect('index.php?page=login');
    }

    if (!$user) {
        redirect('index.php?page=login');
    }

    if ($action === 'mark_notifications_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        redirect('index.php?page=' . rawurlencode(post_string('return_page', 'dashboard')));
    }

    if ($action === 'delete_rps_example') {
        $deleteUser = require_role(['koops']);
        $exampleId = post_string('example_id');
        $stmt = $pdo->prepare('SELECT stored_path FROM rps_examples WHERE id = ?');
        $stmt->execute([$exampleId]);
        $example = $stmt->fetch();
        if (!$example) {
            flash('File contoh RPS tidak ditemukan.', 'error');
            redirect('index.php?page=notifications');
        }
        $relativePath = (string) $example['stored_path'];
        if (preg_match('/\Apublic\/rps-examples\/[a-f0-9]{32}\.(?:pdf|doc|docx)\z/', $relativePath)) {
            $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
        $stmt = $pdo->prepare('DELETE FROM rps_examples WHERE id = ?');
        $stmt->execute([$exampleId]);
        flash('File contoh RPS berhasil dihapus.');
        redirect('index.php?page=notifications');
    }

    if ($action === 'upload_rps_example') {
        $exampleUser = require_role(['koops']);
        $upload = $_FILES['rps_example'] ?? null;
        if (!is_array($upload) || empty($upload['name'])) {
            flash('Pilih file contoh RPS untuk diunggah.', 'error');
            redirect('index.php?page=notifications');
        }

        $allowedMimeTypes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        $directory = __DIR__ . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'rps-examples';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            flash('Folder penyimpanan contoh RPS tidak dapat dibuat.', 'error');
            redirect('index.php?page=notifications');
        }

        $originalName = $upload['name'] ?? '';
        $temporaryPath = $upload['tmp_name'] ?? '';
        $fileSize = $upload['size'] ?? 0;
        $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if (
            $uploadError !== UPLOAD_ERR_OK
            || !is_string($originalName)
            || $originalName === ''
            || !is_string($temporaryPath)
            || !is_uploaded_file($temporaryPath)
            || !is_int($fileSize)
            || $fileSize < 1
            || $fileSize > 10 * 1024 * 1024
        ) {
            flash('File contoh RPS tidak valid atau ukurannya melebihi 10 MB.', 'error');
            redirect('index.php?page=notifications');
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo === false ? '' : finfo_file($fileInfo, $temporaryPath);
        if ($fileInfo !== false) {
            finfo_close($fileInfo);
        }
        if (!in_array($mimeType, $allowedMimeTypes, true) || !in_array($extension, ['pdf', 'doc', 'docx'], true)) {
            flash('Format contoh RPS harus PDF, DOC, atau DOCX.', 'error');
            redirect('index.php?page=notifications');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativePath = 'public/rps-examples/' . $filename;
        if (!move_uploaded_file($temporaryPath, $directory . DIRECTORY_SEPARATOR . $filename)) {
            flash('Contoh RPS gagal disimpan. Silakan coba lagi.', 'error');
            redirect('index.php?page=notifications');
        }
        $stmt = $pdo->prepare(
            'INSERT INTO rps_examples (id, title, original_name, stored_path, uploaded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            new_id('example'),
            pathinfo($originalName, PATHINFO_FILENAME),
            $originalName,
            $relativePath,
            $exampleUser['id'],
            date('Y-m-d H:i:s'),
        ]);

        $dosenIds = array_column(all_users('dosen'), 'id');
        notify_users(
            $dosenIds,
            'Contoh RPS baru tersedia',
            'index.php?page=dashboard'
        );

        flash('File berhasil diunggah dan diteruskan ke dashboard dosen.');
        redirect('index.php?page=notifications');
    }

    if ($action === 'save_identity') {
        require_role(['admin']);
        $identityId = post_string('id');
        $identity = $_POST['identitas'] ?? [];
        $authorization = $_POST['otorisasi'] ?? [];
        if (!is_array($identity) || !is_array($authorization)) {
            flash('Data identitas tidak valid.', 'error');
            redirect('index.php?page=identity' . ($identityId !== '' ? '&id=' . rawurlencode($identityId) : ''));
        }
        $identityLabels = [
            'namaMK' => 'Nama mata kuliah',
            'kodeMK' => 'Kode mata kuliah',
            'rumpunMK' => 'Rumpun mata kuliah',
            'tahunAkademik' => 'Tahun akademik',
            'bentukPembelajaran' => 'Bentuk pembelajaran',
            'metodePembelajaran' => 'Metode pembelajaran',
            'strategiPembelajaran' => 'Strategi pembelajaran',
            'modalitas' => 'Modalitas',
            'tanggalPenyusunan' => 'Tanggal penyusunan',
        ];
        $authorizationLabels = [
            'penjaminanMutu' => 'Penjaminan mutu',
            'dosenPengembang' => 'Dosen pengembang',
            'ketuaProdi' => 'Ketua program studi',
        ];
        $semester = filter_var(is_scalar($identity['semester'] ?? null) ? $identity['semester'] : null, FILTER_VALIDATE_INT);
        $teori = filter_var(is_scalar($identity['bobotTeori'] ?? null) ? $identity['bobotTeori'] : null, FILTER_VALIDATE_INT);
        $praktik = filter_var(is_scalar($identity['bobotPraktik'] ?? null) ? $identity['bobotPraktik'] : null, FILTER_VALIDATE_INT);
        $assigned = array_values(array_unique(array_filter((array) ($_POST['assignedTo'] ?? []), 'is_string')));
        $dosenIds = array_column(all_users('dosen'), 'id');
        $assigned = array_values(array_intersect($assigned, $dosenIds));

        $missingFields = [];
        foreach ([[$identityLabels, $identity], [$authorizationLabels, $authorization]] as [$labels, $source]) {
            foreach ($labels as $key => $label) {
                $value = $source[$key] ?? null;
                if (!is_scalar($value) || trim((string) $value) === '') {
                    $missingFields[] = $label;
                }
            }
        }

        $invalidFields = [];
        foreach ([
            'semester' => ['value' => $semester, 'label' => 'Semester ke-', 'min' => 1, 'max' => 8],
            'bobotTeori' => ['value' => $teori, 'label' => 'Bobot SKS teori (T)', 'min' => 0, 'max' => null],
            'bobotPraktik' => ['value' => $praktik, 'label' => 'Bobot SKS praktik (P)', 'min' => 0, 'max' => null],
        ] as $key => $rule) {
            $rawValue = $identity[$key] ?? null;
            if (!is_scalar($rawValue) || trim((string) $rawValue) === '') {
                $missingFields[] = $rule['label'];
                continue;
            }
            if (
                $rule['value'] === false
                || $rule['value'] < $rule['min']
                || ($rule['max'] !== null && $rule['value'] > $rule['max'])
            ) {
                $invalidFields[] = $rule['label'];
            }
        }

        if (!$assigned) {
            $missingFields[] = 'Tim dosen pengampu (pilih minimal satu checkbox)';
        }

        if ($missingFields || $invalidFields) {
            $messages = [];
            if ($missingFields) {
                $messages[] = 'Wajib diisi: ' . implode(', ', $missingFields);
            }
            if ($invalidFields) {
                $messages[] = 'Periksa nilai: ' . implode(', ', $invalidFields) . '. Semester harus 1–8 dan bobot SKS harus bilangan bulat nol atau lebih';
            }
            flash(implode('. ', $messages) . '.', 'error');
            redirect('index.php?page=identity' . ($identityId !== '' ? '&id=' . rawurlencode($identityId) : ''));
        }

        $identity['semester'] = $semester;
        $identity['bobotTeori'] = $teori;
        $identity['bobotPraktik'] = $praktik;
        foreach ($identity as $key => $value) {
            $identity[$key] = is_scalar($value) ? trim((string) $value) : '';
        }
        $identity['semester'] = $semester;
        $identity['bobotTeori'] = $teori;
        $identity['bobotPraktik'] = $praktik;
        $cleanAuth = [];
        foreach (['penjaminanMutu', 'dosenPengembang', 'ketuaProdi'] as $key) {
            $val = $authorization[$key] ?? '';
            $cleanAuth[$key] = is_scalar($val) ? trim((string) $val) : '';
        }
        $authorization = $cleanAuth;
        $contentDefaults = [
            'prasyarat' => '-', 'mediaPembelajaran' => 'E-learning',
            'sumberBelajar' => 'Buku, Modul Praktikum, Referensi Elektronik',
            'deskripsi' => ['singkat' => ''], 'cpl' => [], 'ikCpl' => [], 'tujuan' => [],
            'kad' => [], 'pokokBahasan' => [], 'rincianSesi' => [],
            'penilaian' => [], 'referensiUtama' => [], 'referensiPendukung' => [], 'contributions' => [],
        ];

        try {
            $pdo->beginTransaction();
            $existing = $identityId !== '' ? fetch_rps($identityId) : null;
            if ($identityId !== '' && !$existing) {
                throw new RuntimeException('RPS tidak ditemukan.');
            }
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE rps SET identitas_json = ?, otorisasi_json = ?, updated_at = ? WHERE id = ?');
                $stmt->execute([json_store($identity), json_store($authorization), today(), $identityId]);
                $stmt = $pdo->prepare('DELETE FROM rps_assignments WHERE rps_id = ?');
                $stmt->execute([$identityId]);
                $stmt = $pdo->prepare('INSERT INTO rps_assignments (rps_id, user_id) VALUES (?, ?)');
                foreach ($assigned as $uid) {
                    $stmt->execute([$identityId, $uid]);
                }
                record_rps_history($identityId, $user, 'Identitas mata kuliah dan tim dosen diperbarui');
                $newUsers = array_values(array_diff($assigned, $existing['assignedTo']));
                $removedUsers = array_values(array_diff($existing['assignedTo'], $assigned));
                notify_users($newUsers, 'Anda ditambahkan ke tim pengampu ' . $identity['namaMK'] . '.', 'index.php?page=detail&id=' . rawurlencode($identityId));
                notify_users($removedUsers, 'Anda dikeluarkan dari tim pengampu ' . $identity['namaMK'] . '.', 'index.php?page=list');
                flash('Perubahan identitas dan tim pengampu disimpan.');
            } else {
                $id = new_id('r');
                $count = (int) $pdo->query('SELECT COUNT(*) FROM rps')->fetchColumn();
                $code = generate_document_code($count + 22);
                $review = ['history' => [], 'catatan' => [], 'checklist' => []];
                $stmt = $pdo->prepare('INSERT INTO rps (id, kode_dokumen, status, identitas_json, otorisasi_json, konten_json, review_json, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$id, $code, 'draft', json_store($identity), json_store($authorization), json_store($contentDefaults), json_store($review), $user['id'], today(), today()]);
                $stmt = $pdo->prepare('INSERT INTO rps_assignments (rps_id, user_id) VALUES (?, ?)');
                foreach ($assigned as $uid) {
                    $stmt->execute([$id, $uid]);
                }
                record_rps_history($id, $user, 'RPS dibuat');
                notify_users($assigned, 'Anda ditugaskan sebagai pengampu ' . $identity['namaMK'] . '. Silakan isi konten RPS.', 'index.php?page=detail&id=' . rawurlencode($id));
                flash('RPS dibuat dan tim dosen sudah ditugaskan.');
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        redirect('index.php?page=list');
    }

    if ($action === 'delete_rps') {
        require_role(['admin']);
        $stmt = $pdo->prepare('DELETE FROM rps WHERE id = ?');
        $stmt->execute([post_string('id')]);
        flash('RPS dihapus.');
        redirect('index.php?page=list');
    }

    if ($action === 'save_content' || $action === 'submit_content') {
        $rps = fetch_rps(post_string('id'));
        if (!$rps || !can_edit_content($user, $rps)) {
            redirect('index.php?page=unauthorized');
        }
        $lockDurationMs = 8 * 60 * 60 * 1000;
        if ($rps['lock_user_id'] !== $user['id'] || !$rps['lock_at'] || (int) $rps['lock_at'] < (int) (microtime(true) * 1000) - $lockDurationMs) {
            flash('Kunci edit sudah berakhir. Buka ulang formulir sebelum menyimpan.', 'error');
            redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
        }
        $incoming = $_POST['content'] ?? [];
        if (!is_array($incoming)) {
            $incoming = [];
        }
        $allowed = ['cpl', 'ikCpl', 'tujuan', 'kad', 'pokokBahasan', 'rincianSesi', 'penilaian', 'referensiUtama', 'referensiPendukung'];
        $content = $rps['konten'];
        unset($content['cpmk']);
        $assessmentRows = array_values(array_filter((array) ($incoming['penilaian'] ?? []), static function ($row): bool {
            return is_array($row)
                && array_filter($row, static fn($value): bool => is_scalar($value) && trim((string) $value) !== '') !== [];
        }));
        foreach (['referensiUtama' => 'Referensi utama', 'referensiPendukung' => 'Referensi pendukung'] as $key => $label) {
            $referenceRows = array_values(array_filter((array) ($incoming[$key] ?? []), static function ($row): bool {
                return is_array($row)
                    && array_filter($row, static fn($value): bool => is_scalar($value) && trim((string) $value) !== '') !== [];
            }));
            if (count($referenceRows) > 1) {
                flash($label . ' maksimal 1 baris.', 'error');
                redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
            }
        }
        foreach (['cpl', 'ikCpl', 'tujuan', 'kad', 'pokokBahasan'] as $key) {
            foreach ((array) ($incoming[$key] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rawCode = $row['kode'] ?? '';
                if (!is_scalar($rawCode)) {
                    flash('Kode pada bagian CPL, IK-CPL, CPMK, Sub-CPMK, dan Pokok Bahasan harus berupa bilangan bulat positif.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
                $value = trim((string) $rawCode);
                if ($value !== '' && (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1)) {
                    flash('Kode pada bagian CPL, IK-CPL, CPMK, Sub-CPMK, dan Pokok Bahasan harus berupa bilangan bulat positif.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
                if ($key === 'ikCpl' && isset($row['cplKode']) && is_scalar($row['cplKode'])) {
                    $cplVal = trim((string) $row['cplKode']);
                    if ($cplVal !== '' && (filter_var($cplVal, FILTER_VALIDATE_INT) === false || (int) $cplVal < 1)) {
                        flash('Kode CPL pada Indikator CPL (IK-CPL) harus berupa bilangan bulat positif.', 'error');
                        redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                    }
                }
            }
        }
        foreach ($assessmentRows as $row) {
            foreach (['kad', 'cpl'] as $field) {
                $rawValue = $row[$field] ?? '';
                if (!is_scalar($rawValue)) {
                    flash('Sub-CPMK dan CPL terkait pada tabel penilaian harus berupa bilangan bulat positif.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
                $value = trim((string) $rawValue);
                if ($value !== '' && (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1)) {
                    flash('Sub-CPMK dan CPL terkait pada tabel penilaian harus berupa bilangan bulat positif.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
            }
        }
        foreach ((array) ($incoming['rincianSesi'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (['bobotKriteriaUnjukKerja', 'bobotKriteriaTugas'] as $field) {
                $rawWeight = $row[$field] ?? '';
                if (!is_scalar($rawWeight)) {
                    flash('Bobot kriteria harus berupa angka nol atau lebih.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
                $weight = trim((string) $rawWeight);
                if ($weight !== '' && !preg_match('/\A\d+(?:\.\d{1,2})?\z/', $weight)) {
                    flash('Bobot kriteria harus berupa angka nol atau lebih.', 'error');
                    redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
                }
            }
        }
        foreach ($allowed as $key) {
            $rows = array_values(array_filter((array) ($incoming[$key] ?? []), 'is_array'));
            $existingSessions = array_values(array_filter($rps['konten']['rincianSesi'] ?? [], 'is_array'));
            $content[$key] = [];
            foreach ($rows as $rowIndex => $row) {
                foreach ($row as $field => $value) {
                    $row[$field] = is_scalar($value) ? trim((string) $value) : '';
                }
                if ($key === 'rincianSesi') {
                    $hasCriteriaWeights = array_key_exists('bobotKriteriaUnjukKerja', $row)
                        || array_key_exists('bobotKriteriaTugas', $row);
                    $workWeight = $row['bobotKriteriaUnjukKerja'] ?? '';
                    $taskWeight = $row['bobotKriteriaTugas'] ?? '';
                    $existingSession = $existingSessions[$rowIndex] ?? [];
                    $hasExistingCriteriaWeights = trim((string) ($existingSession['bobotKriteriaUnjukKerja'] ?? '')) !== ''
                        || trim((string) ($existingSession['bobotKriteriaTugas'] ?? '')) !== '';
                    if ($hasCriteriaWeights && ($workWeight !== '' || $taskWeight !== '')) {
                        $row['bobot'] = rtrim(rtrim(number_format((float) $workWeight + (float) $taskWeight, 2, '.', ''), '0'), '.');
                    } elseif ($hasCriteriaWeights) {
                        $row['bobot'] = $hasExistingCriteriaWeights ? '' : ($existingSession['bobot'] ?? '');
                    } else {
                        $row['bobot'] = $existingSession['bobot'] ?? '';
                    }
                }
                if (array_filter($row, static fn($value) => $value !== '') !== []) {
                    $content[$key][] = $row;
                }
            }
        }
        $singkat = post_string('singkat');
        $content['deskripsi'] = ['singkat' => $singkat];
        $content['prasyarat'] = post_string('prasyarat');
        $content['mediaPembelajaran'] = post_string('mediaPembelajaran', (string) ($content['mediaPembelajaran'] ?? 'E-learning'));
        $content['sumberBelajar'] = post_string('sumberBelajar', (string) ($content['sumberBelajar'] ?? 'Buku, Modul Praktikum, Referensi Elektronik'));
        $content['contributions'] = is_array($content['contributions'] ?? null) ? $content['contributions'] : [];
        $contribution = $content['contributions'][$user['id']] ?? ['count' => 0];
        $content['contributions'][$user['id']] = [
            'count' => (int) ($contribution['count'] ?? 0) + 1,
            'lastAt' => date(DATE_ATOM),
        ];

        $missing = [];
        $weightErrors = [];
        if ($action === 'submit_content') {
            if ($singkat === '') {
                $missing[] = 'deskripsi singkat';
            }
            foreach ([
                'cpl' => 'CPL', 'ikCpl' => 'IK-CPL', 'tujuan' => 'CPMK',
                'kad' => 'Sub-CPMK', 'pokokBahasan' => 'pokok bahasan', 'rincianSesi' => 'rincian sesi',
                'penilaian' => 'penilaian', 'referensiUtama' => 'referensi utama',
            ] as $key => $label) {
                if (!$content[$key]) {
                    $missing[] = $label;
                }
            }
            if (!empty($content['rincianSesi'])) {
                $requiredSessionFieldLabels = [
                    'minggu' => 'Minggu ke-',
                    'kad' => 'Sub-CPMK',
                    'pokokBahasan' => 'Pokok bahasan',
                    'pustaka' => 'Sumber modul',
                    'modalitas' => 'Modalitas',
                    'bentuk' => 'Bentuk pembelajaran',
                    'strategi' => 'Strategi pembelajaran',
                    'metode' => 'Metode pembelajaran',
                    'pengalaman' => 'Pengalaman belajar mahasiswa',
                    'indikator' => 'Indikator penilaian',
                ];
                $totalSessionWeight = 0.0;
                foreach ($content['rincianSesi'] as $sIdx => $sRow) {
                    $totalSessionWeight += (float) ($sRow['bobot'] ?? 0);
                    $missingSessionFields = [];
                    foreach ($requiredSessionFieldLabels as $reqKey => $reqLabel) {
                        if (trim((string) ($sRow[$reqKey] ?? '')) === '') {
                            $missingSessionFields[] = $reqLabel;
                        }
                    }
                    if ($missingSessionFields) {
                        $weightErrors[] = 'Sesi ' . ($sIdx + 1) . ' wajib mengisi: ' . implode(', ', $missingSessionFields);
                    }
                    $hasDurasiDaring = trim((string) ($sRow['durasiDaring'] ?? '')) !== '';
                    $hasDurasiLuring = trim((string) ($sRow['durasiLuring'] ?? '')) !== '';
                    if (!$hasDurasiDaring && !$hasDurasiLuring) {
                        $weightErrors[] = 'Sesi ' . ($sIdx + 1) . ' wajib mengisi minimal salah satu antara Durasi daring (online) atau Durasi luring (offline)';
                    }
                    $hasUnjukKerja = trim((string) ($sRow['kriteriaUnjukKerja'] ?? '')) !== '';
                    $hasTugas = trim((string) ($sRow['kriteriaTugas'] ?? '')) !== '';
                    $hasLegacyCriteria = trim((string) ($sRow['kriteria'] ?? '')) !== '';
                    if (!$hasUnjukKerja && !$hasTugas && !$hasLegacyCriteria) {
                        $weightErrors[] = 'Sesi ' . ($sIdx + 1) . ' wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas';
                    }
                }
                $totalSessionWeight = round($totalSessionWeight, 2);
                if (abs($totalSessionWeight - 100.0) > 0.001) {
                    $weightErrors[] = 'Total bobot seluruh sesi pertemuan adalah ' . $totalSessionWeight . '% (harus tepat 100%)';
                }
            }
            if (!empty($content['penilaian'])) {
                $totalAssessmentWeight = 0.0;
                foreach ($content['penilaian'] as $pRow) {
                    $totalAssessmentWeight += (float) ($pRow['bobot'] ?? 0);
                }
                $totalAssessmentWeight = round($totalAssessmentWeight, 2);
                if (abs($totalAssessmentWeight - 100.0) > 0.001) {
                    $weightErrors[] = 'Total bobot tabel penilaian adalah ' . $totalAssessmentWeight . '% (harus tepat 100%)';
                }
            }
        }
        $stmt = $pdo->prepare('UPDATE rps SET konten_json = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([json_store($content), today(), $rps['id']]);
        $hasSubmitErrors = (bool) ($missing || $weightErrors);
        $historyAction = $action === 'submit_content'
            ? ($hasSubmitErrors ? 'Konten disimpan; pengajuan belum lengkap' : 'RPS diajukan ke Koops')
            : 'Konten RPS disimpan';
        record_rps_history($rps['id'], $user, $historyAction);

        if ($action === 'submit_content') {
            if ($hasSubmitErrors) {
                $errParts = [];
                if ($missing) {
                    $errParts[] = 'Lengkapi dulu: ' . implode(', ', $missing);
                }
                if ($weightErrors) {
                    $errParts[] = implode('; ', $weightErrors);
                }
                flash(implode('. ', $errParts) . '.', 'error');
                redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
            }
            $sigReadiness = check_rps_signature_readiness($rps);
            $dpInfo = $sigReadiness['dosenPengembang'];
            $pmInfo = $sigReadiness['penjaminanMutu'];
            $sigBlockErrors = [];

            if (!$dpInfo['hasSignature']) {
                $dpDisplay = $dpInfo['name'] !== '' ? $dpInfo['name'] : 'Dosen Pengembang';
                $sigBlockErrors[] = 'Gagal mengajukan RPS: ' . $dpDisplay . ' (Dosen Pengembang) belum mengunggah tanda tangan digital di halaman Profil';
                if (!empty($dpInfo['user']['id']) && $dpInfo['user']['id'] !== $user['id']) {
                    notify_users(
                        [(string) $dpInfo['user']['id']],
                        'Pengajuan RPS ' . ($rps['identitas']['namaMK'] ?? '') . ' tertahan karena tanda tangan digital Anda (Dosen Pengembang) belum diunggah di menu Profil.',
                        'index.php?page=profile'
                    );
                }
            }

            if (!$pmInfo['hasSignature']) {
                $pmDisplay = $pmInfo['name'] !== '' ? $pmInfo['name'] : 'Penjaminan Mutu P2AI';
                $notifiedNote = '';
                if (!empty($pmInfo['user']['id'])) {
                    notify_users(
                        [(string) $pmInfo['user']['id']],
                        'Pengingat: Mohon unggah tanda tangan digital di menu Profil untuk otorisasi Penjaminan Mutu pada RPS ' . ($rps['identitas']['namaMK'] ?? '') . '.',
                        'index.php?page=profile'
                    );
                    $notifiedNote = ' Notifikasi pengingat telah dikirim ke akun yang bersangkutan';
                }
                $sigBlockErrors[] = 'Pengajuan ditahan: ' . $pmDisplay . ' (Penjaminan Mutu P2AI) belum mengunggah tanda tangan digital di halaman Profil.' . $notifiedNote;
            }

            if ($sigBlockErrors) {
                flash(implode('. ', $sigBlockErrors) . '.', 'error');
                redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
            }

            $authData = is_array($rps['otorisasi'] ?? null) ? $rps['otorisasi'] : [];
            $authSigs = is_array($authData['signatures'] ?? null) ? $authData['signatures'] : [];
            $pmSig = find_user_signature_by_name((string) ($authData['penjaminanMutu'] ?? ''));
            if ($pmSig) {
                $authSigs['penjaminanMutu'] = $pmSig;
            } else {
                unset($authSigs['penjaminanMutu']);
            }
            $dpSig = find_user_signature_by_name((string) ($authData['dosenPengembang'] ?? ''));
            if ($dpSig) {
                $authSigs['dosenPengembang'] = $dpSig;
            } else {
                unset($authSigs['dosenPengembang']);
            }
            $authData['signatures'] = $authSigs;
            $stmt = $pdo->prepare("UPDATE rps SET status = 'submitted', otorisasi_json = ?, updated_at = ?, lock_user_id = NULL, lock_at = NULL WHERE id = ?");
            $stmt->execute([json_store($authData), today(), $rps['id']]);
            $koopsIds = array_column(all_users('koops'), 'id');
            notify_users($koopsIds, 'RPS ' . $rps['identitas']['namaMK'] . ' menunggu review.', 'index.php?page=detail&id=' . rawurlencode($rps['id']));
            notify_users(array_values(array_diff($rps['assignedTo'], [$user['id']])), $user['nama'] . ' mengajukan RPS ' . $rps['identitas']['namaMK'] . ' ke Koops.', 'index.php?page=detail&id=' . rawurlencode($rps['id']));
            flash('RPS diajukan ke koordinator prodi.');
            redirect('index.php?page=list');
        }
        $sessionWarnings = [];
        $draftRequiredLabels = [
            'minggu' => 'Minggu ke-',
            'kad' => 'Sub-CPMK',
            'pokokBahasan' => 'Pokok bahasan',
            'pustaka' => 'Sumber modul',
            'modalitas' => 'Modalitas',
            'bentuk' => 'Bentuk pembelajaran',
            'strategi' => 'Strategi pembelajaran',
            'metode' => 'Metode pembelajaran',
            'pengalaman' => 'Pengalaman belajar mahasiswa',
            'indikator' => 'Indikator penilaian',
        ];
        foreach ($content['rincianSesi'] ?? [] as $sIdx => $sRow) {
            $emptyFields = [];
            foreach ($draftRequiredLabels as $fKey => $fLabel) {
                if (trim((string) ($sRow[$fKey] ?? '')) === '') {
                    $emptyFields[] = $fLabel;
                }
            }
            if ($emptyFields) {
                $sessionWarnings[] = 'Sesi ' . ($sIdx + 1) . ' belum mengisi ' . implode(', ', $emptyFields);
            }
            if (
                trim((string) ($sRow['durasiDaring'] ?? '')) === ''
                && trim((string) ($sRow['durasiLuring'] ?? '')) === ''
            ) {
                $sessionWarnings[] = 'Sesi ' . ($sIdx + 1) . ' belum mengisi Durasi daring maupun Durasi luring (wajib isi minimal salah satu)';
            }
            if (
                trim((string) ($sRow['kriteriaUnjukKerja'] ?? '')) === ''
                && trim((string) ($sRow['kriteriaTugas'] ?? '')) === ''
                && trim((string) ($sRow['kriteria'] ?? '')) === ''
            ) {
                $sessionWarnings[] = 'Sesi ' . ($sIdx + 1) . ' belum mengisi Kriteria unjuk kerja maupun Kriteria tugas (wajib isi minimal salah satu)';
            }
        }
        if ($sessionWarnings) {
            flash('Draft disimpan, namun masih ada kolom wajib yang kosong: ' . implode('; ', $sessionWarnings) . '.', 'error');
        } else {
            flash('Draft disimpan.');
        }
        redirect('index.php?page=content&id=' . rawurlencode($rps['id']));
    }

    if ($action === 'review') {
        require_role(['koops']);
        $rps = fetch_rps(post_string('id'));
        $decision = post_string('decision');
        if (!$rps || $rps['status'] !== 'submitted' || !in_array($decision, ['approved', 'revisi'], true)) {
            redirect('index.php?page=unauthorized');
        }
        $checklistValues = array_map('intval', (array) ($_POST['checklist'] ?? []));
        $checklist = [];
        for ($i = 0; $i < 9; $i++) {
            $checklist[(string) $i] = in_array($i, $checklistValues, true);
        }
        $notes = [];
        $noteFormValues = [];
        foreach ((array) ($_POST['notes'] ?? []) as $note) {
            if (!is_array($note)) {
                continue;
            }
            $rawText = $note['teks'] ?? '';
            $formText = is_scalar($rawText) ? (string) $rawText : '';
            $noteFormValues[] = $formText;
            $text = trim($formText);
            if ($text !== '') {
                $notes[] = ['teks' => $text];
            }
        }
        $_SESSION['review_form'][$rps['id']] = [
            'checklist' => $checklist,
            'notes' => $noteFormValues,
        ];
        if ($decision === 'approved' && count(array_filter($checklist)) !== 9) {
            flash('Semua poin checklist harus terpenuhi sebelum menyetujui.', 'error');
            redirect('index.php?page=detail&id=' . rawurlencode($rps['id']));
        }
        if ($decision === 'approved') {
            $sigReadiness = check_rps_signature_readiness($rps);
            $missingSigs = [];
            foreach ($sigReadiness as $sKey => $sInfo) {
                if (!$sInfo['hasSignature']) {
                    $officialName = $sInfo['name'] !== '' ? $sInfo['name'] : '-';
                    $missingSigs[] = $sInfo['roleLabel'] . ' (' . $officialName . ')';
                    if (!empty($sInfo['user']['id']) && $sInfo['user']['id'] !== $user['id']) {
                        notify_users(
                            [(string) $sInfo['user']['id']],
                            'Pengesahan RPS ' . ($rps['identitas']['namaMK'] ?? '') . ' tertahan: mohon segera unggah tanda tangan digital Anda (' . $sInfo['roleLabel'] . ') di menu Profil.',
                            'index.php?page=profile'
                        );
                    }
                }
            }
            if ($missingSigs) {
                flash('Pengesahan RPS ditahan karena tanda tangan digital belum diunggah pada profil: ' . implode(', ', $missingSigs) . '.', 'error');
                redirect('index.php?page=detail&id=' . rawurlencode($rps['id']));
            }
        }
        if ($decision === 'revisi' && !$notes) {
            flash('Isi minimal satu pesan revisi dan sebutkan bagian yang perlu diperbaiki.', 'error');
            redirect('index.php?page=detail&id=' . rawurlencode($rps['id']));
        }
        unset($_SESSION['review_form'][$rps['id']]);
        $review = $rps['review'];
        $review['checklist'] = $checklist;
        $review['catatan'] = $decision === 'revisi' ? $notes : [];
        $review['reviewedBy'] = $user['nama'];
        $review['reviewedAt'] = today();
        $review['status'] = $decision;
        $review['history'][] = [
            'tanggal' => today(), 'reviewer' => $user['nama'], 'aksi' => $decision,
            'catatan' => $decision === 'revisi' ? $notes : [],
        ];
        $authData = is_array($rps['otorisasi'] ?? null) ? $rps['otorisasi'] : [];
        if ($decision === 'approved') {
            $authSigs = is_array($authData['signatures'] ?? null) ? $authData['signatures'] : [];
            $pmSig = find_user_signature_by_name((string) ($authData['penjaminanMutu'] ?? ''), 'dosen');
            $dpSig = $authSigs['dosenPengembang'] ?? find_user_signature_by_name((string) ($authData['dosenPengembang'] ?? ''));
            $kpSig = !empty($user['signature_photo'])
                ? (string) $user['signature_photo']
                : find_user_signature_by_name((string) ($authData['ketuaProdi'] ?? ''), 'koops');
            if ($pmSig) {
                $authSigs['penjaminanMutu'] = $pmSig;
            }
            if ($dpSig) {
                $authSigs['dosenPengembang'] = $dpSig;
            }
            if ($kpSig) {
                $authSigs['ketuaProdi'] = $kpSig;
            }
            $authData['signatures'] = $authSigs;
        }
        $stmt = $pdo->prepare('UPDATE rps SET status = ?, otorisasi_json = ?, review_json = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$decision, json_store($authData), json_store($review), today(), $rps['id']]);
        record_rps_history($rps['id'], $user, $decision === 'approved' ? 'RPS disetujui' : 'RPS dikembalikan untuk revisi');
        notify_users($rps['assignedTo'], $decision === 'approved'
            ? 'RPS ' . $rps['identitas']['namaMK'] . ' disetujui.'
            : 'RPS ' . $rps['identitas']['namaMK'] . ' perlu revisi (' . count($notes) . ' catatan).',
            'index.php?page=detail&id=' . rawurlencode($rps['id']));
        flash($decision === 'approved' ? 'RPS disetujui.' : 'RPS dikembalikan ke tim dosen.');
        redirect('index.php?page=list&status=submitted');
    }


if ($action === 'change_password') {
    $userId = $_SESSION['user_id'] ?? '';

    if ($userId === '') {
        flash('Silakan login terlebih dahulu.', 'error');
        redirect('index.php?page=login');
    }

    $passwordLama = (string) ($_POST['password_lama'] ?? '');
    $passwordBaru = (string) ($_POST['password_baru'] ?? '');
    $konfirmasi = (string) ($_POST['konfirmasi_password'] ?? '');

    $stmt = $pdo->prepare(
        'SELECT password_hash FROM users WHERE id = ?'
    );
    $stmt->execute([$userId]);
    $akun = $stmt->fetch();

    if (
        !$akun ||
        !password_verify($passwordLama, $akun['password_hash'])
    ) {
        flash('Password lama tidak sesuai.', 'error');
        redirect('index.php?page=dashboard');
    }

    if (strlen($passwordBaru) < 8) {
        flash('Password baru minimal 8 karakter.', 'error');
        redirect('index.php?page=dashboard');
    }

    if ($passwordBaru !== $konfirmasi) {
        flash('Konfirmasi password tidak cocok.', 'error');
        redirect('index.php?page=dashboard');
    }

    $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?'
    );
    $stmt->execute([$hash, $userId]);

    flash('Password berhasil diubah.');
    redirect('index.php?page=dashboard');
}

if ($action === 'reset_user_password') {
    require_role(['admin']);

    $targetId = post_string('user_id');
    $passwordBaru = (string) ($_POST['password_baru'] ?? '');

    if ($targetId === '' || strlen($passwordBaru) < 8) {
        flash('Pilih akun dan masukkan password minimal 8 karakter.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
    $stmt->execute([$targetId]);

    if (!$stmt->fetch()) {
        flash('Akun tidak ditemukan.', 'error');
        redirect('index.php?page=users');
    }

    $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?'
    );
    $stmt->execute([$hash, $targetId]);

    flash('Password akun berhasil direset.');
    redirect('index.php?page=users');
}

if ($action === 'update_user_role') {
    require_role(['admin']);

    $targetId = post_string('user_id');
    $role = post_string('role');
    $allowedRoles = ['dosen', 'koops', 'admin'];

    if ($targetId === '' || !in_array($role, $allowedRoles, true)) {
        flash('Pilih akun dan role yang valid.', 'error');
        redirect('index.php?page=users');
    }

    if ($targetId === $user['id']) {
        flash('Role akun yang sedang digunakan tidak dapat diubah.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$targetId]);
    $targetUser = $stmt->fetch();

    if (!$targetUser) {
        flash('Akun tidak ditemukan.', 'error');
        redirect('index.php?page=users');
    }

    if ($targetUser['role'] === 'admin' && $role !== 'admin') {
        $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        if ((int) $stmt->fetchColumn() <= 1) {
            flash('Role admin terakhir tidak dapat diubah.', 'error');
            redirect('index.php?page=users');
        }
    }

    $stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
    $stmt->execute([$role, $targetId]);

    flash('Role pengguna berhasil diperbarui.');
    redirect('index.php?page=users');
}

if ($action === 'upload_profile_photo') {
    $profileUser = require_role(['admin', 'dosen', 'koops']);
    $upload = $_FILES['profile_photo'] ?? null;

    if (!is_array($upload) || !isset($upload['error']) || !is_int($upload['error'])) {
        flash('Pilih foto profil untuk diunggah.', 'error');
        redirect('index.php?page=profile');
    }

    if ($upload['error'] !== UPLOAD_ERR_OK) {
        $message = match ($upload['error']) {
            UPLOAD_ERR_NO_FILE => 'Pilih foto profil untuk diunggah.',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran foto melebihi batas upload server.',
            UPLOAD_ERR_PARTIAL => 'Foto hanya terunggah sebagian. Silakan coba lagi.',
            default => 'Foto gagal diunggah. Silakan coba lagi.',
        };
        flash($message, 'error');
        redirect('index.php?page=profile');
    }

    $temporaryPath = $upload['tmp_name'] ?? '';
    $fileSize = $upload['size'] ?? 0;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        flash('File foto tidak valid.', 'error');
        redirect('index.php?page=profile');
    }
    if (!is_int($fileSize) || $fileSize < 1 || $fileSize > 2 * 1024 * 1024) {
        flash('Ukuran foto maksimal 2 MB.', 'error');
        redirect('index.php?page=profile');
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($fileInfo === false) {
        flash('Validasi foto tidak dapat dijalankan pada server ini.', 'error');
        redirect('index.php?page=profile');
    }
    $mimeType = finfo_file($fileInfo, $temporaryPath);
    finfo_close($fileInfo);

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mimeType) || !isset($extensions[$mimeType])) {
        flash('Format foto harus JPG, PNG, atau WebP.', 'error');
        redirect('index.php?page=profile');
    }
    $imageInfo = @getimagesize($temporaryPath);
    if ($imageInfo === false || ($imageInfo['mime'] ?? null) !== $mimeType) {
        flash('File yang dipilih bukan gambar yang valid.', 'error');
        redirect('index.php?page=profile');
    }

    $photoDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'profile-photos';
    if (!is_dir($photoDirectory) && !mkdir($photoDirectory, 0755, true) && !is_dir($photoDirectory)) {
        flash('Folder penyimpanan foto tidak dapat dibuat.', 'error');
        redirect('index.php?page=profile');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    $relativePath = 'public/profile-photos/' . $filename;
    $destination = $photoDirectory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        flash('Foto gagal disimpan. Silakan coba lagi.', 'error');
        redirect('index.php?page=profile');
    }

    $stmt = $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ?');
    $stmt->execute([$relativePath, $profileUser['id']]);

    $oldPhoto = $profileUser['profile_photo'] ?? null;
    if (
        is_string($oldPhoto)
        && preg_match('/\Apublic\/profile-photos\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $oldPhoto)
    ) {
        $oldPhotoPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPhoto);
        if (is_file($oldPhotoPath)) {
            unlink($oldPhotoPath);
        }
    }

    flash('Foto profil berhasil diperbarui.');
    redirect('index.php?page=profile');
}

if ($action === 'delete_profile_photo') {
    $profileUser = require_role(['admin', 'dosen', 'koops']);
    $oldPhoto = $profileUser['profile_photo'] ?? null;
    $stmt = $pdo->prepare('UPDATE users SET profile_photo = NULL WHERE id = ?');
    $stmt->execute([$profileUser['id']]);
    if (
        is_string($oldPhoto)
        && preg_match('/\Apublic\/profile-photos\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $oldPhoto)
    ) {
        $oldPhotoPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPhoto);
        if (is_file($oldPhotoPath)) {
            @unlink($oldPhotoPath);
        }
    }
    flash('Foto profil berhasil dihapus.');
    redirect('index.php?page=profile');
}

if ($action === 'upload_signature_photo') {
    $sigUser = require_role(['dosen', 'koops']);
    $upload = $_FILES['signature_photo'] ?? null;
    $transparentData = post_string('signature_transparent_data');

    $savedPath = save_transparent_signature_file(is_array($upload) ? $upload : null, $transparentData);
    if ($savedPath === null) {
        flash('Gagal mengunggah tanda tangan. Pilih file gambar PNG, JPG, atau WebP (maks. 2 MB).', 'error');
        redirect('index.php?page=profile');
    }

    $stmt = $pdo->prepare('UPDATE users SET signature_photo = ? WHERE id = ?');
    $stmt->execute([$savedPath, $sigUser['id']]);

    $oldSig = $sigUser['signature_photo'] ?? null;
    $protectedDefaults = [
        'public/signatures/a1b2c3d4e5f60718293a4b5c6d7e8f01.png',
        'public/signatures/b2c3d4e5f60718293a4b5c6d7e8f01a2.png',
        'public/signatures/c3d4e5f60718293a4b5c6d7e8f01a2b3.png',
    ];
    if (
        is_string($oldSig)
        && !in_array($oldSig, $protectedDefaults, true)
        && preg_match('/\Apublic\/signatures\/[a-f0-9]{32}\.png\z/', $oldSig)
    ) {
        $oldSigPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldSig);
        if (is_file($oldSigPath)) {
            @unlink($oldSigPath);
        }
    }

    flash('Tanda tangan digital transparan berhasil disimpan dan siap digunakan otomatis pada pengesahan RPS.');
    redirect('index.php?page=profile');
}

if ($action === 'delete_signature_photo') {
    $sigUser = require_role(['dosen', 'koops']);
    $oldSig = $sigUser['signature_photo'] ?? null;
    $stmt = $pdo->prepare('UPDATE users SET signature_photo = NULL WHERE id = ?');
    $stmt->execute([$sigUser['id']]);
    if (
        is_string($oldSig)
        && preg_match('/\Apublic\/signatures\/[a-f0-9]{32}\.png\z/', $oldSig)
    ) {
        $oldSigPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldSig);
        if (is_file($oldSigPath)) {
            @unlink($oldSigPath);
        }
    }
    flash('Tanda tangan digital dihapus.');
    redirect('index.php?page=profile');
}

if ($action === 'add_user') {
    require_role(['admin']);

    $nama = post_string('nama');
    $username = post_string('username');
    $password = (string) ($_POST['password'] ?? '');
    $role = post_string('role', 'dosen');

    if (
        $nama === '' ||
        $username === '' ||
        strlen($password) < 8 ||
        !in_array($role, ['admin', 'dosen', 'koops'], true)
    ) {
        flash(
            'Isi semua data dengan benar. Password minimal 8 karakter.',
            'error'
        );
        redirect('index.php?page=users');
    }

    if (strlen($username) > 80 || strlen($nama) > 180) {
        flash('Nama atau username terlalu panjang.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM users WHERE username = ?'
    );
    $stmt->execute([$username]);

    if ((int) $stmt->fetchColumn() > 0) {
        flash('Username sudah dipakai.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (id, nama, username, password_hash, role)
         VALUES (?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        new_id('u'),
        $nama,
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $role
    ]);

    flash('Pengguna berhasil ditambahkan.');
    redirect('index.php?page=users');
}

if ($action === 'update_user_identity') {
    require_role(['admin']);

    $targetId = post_string('user_id');
    $nama = post_string('nama');
    $username = post_string('username');

    if ($targetId === '' || $nama === '' || $username === '') {
        flash('Nama dan username wajib diisi.', 'error');
        redirect('index.php?page=users');
    }

    if (strlen($nama) > 180 || strlen($username) > 80) {
        flash('Nama atau username terlalu panjang.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
    $stmt->execute([$targetId]);
    if (!$stmt->fetch()) {
        flash('Akun tidak ditemukan.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
    $stmt->execute([$username, $targetId]);
    if ((int) $stmt->fetchColumn() > 0) {
        flash('Username sudah dipakai.', 'error');
        redirect('index.php?page=users');
    }

    $stmt = $pdo->prepare('UPDATE users SET nama = ?, username = ? WHERE id = ?');
    $stmt->execute([$nama, $username, $targetId]);

    flash('Nama dan username berhasil diperbarui.');
    redirect('index.php?page=users');
}


    if ($action === 'delete_user') {
        require_role(['admin']);
        $target = post_string('id');
        if ($target === $user['id']) {
            flash('Akun yang sedang digunakan tidak dapat dihapus.', 'error');
        } else {
            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$target]);
            flash('Pengguna dihapus.');
        }
        redirect('index.php?page=users');
    }

    http_response_code(400);
    exit('Aksi tidak dikenal.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_post($user);
}

if ($page === 'forgot_password') {
    render_forgot_password();
    exit;
}

if ($page === 'login' && $user) {
    redirect('index.php?page=dashboard');
}

function nav_links(array $user): array
{
    $links = [
        'admin' => [
            ['Dashboard', 'index.php?page=dashboard'],
            ['Kelola RPS', 'index.php?page=list'],
            ['Kelola User', 'index.php?page=users'],
            ['Profil', 'index.php?page=profile'],
        ],
        'dosen' => [
            ['Dashboard', 'index.php?page=dashboard'],
            ['RPS Tim Saya', 'index.php?page=list'],
            ['Draft', 'index.php?page=list&status=draft'],
            ['Submitted', 'index.php?page=list&status=submitted'],
            ['Revisi', 'index.php?page=list&status=revisi'],
            ['Profil', 'index.php?page=profile'],
        ],
        'koops' => [
            ['Dashboard', 'index.php?page=dashboard'],
            ['Perlu Review', 'index.php?page=list&status=submitted'],
            ['Riwayat Review', 'index.php?page=list&riwayat=1'],
            ['Semua RPS', 'index.php?page=list'],
            ['Statistik', 'index.php?page=stats'],
            ['Unggah File', 'index.php?page=notifications'],
            ['Profil', 'index.php?page=profile'],
        ],
    ];
    return $links[$user['role']] ?? [];
}

function nav_is_active(string $href): bool
{
    $hrefQuery = [];
    parse_str((string) parse_url($href, PHP_URL_QUERY), $hrefQuery);
    $currentPage = (string) ($_GET['page'] ?? 'dashboard');
    if (($hrefQuery['page'] ?? '') !== $currentPage) {
        return false;
    }
    foreach (['status', 'riwayat'] as $filter) {
        if (($hrefQuery[$filter] ?? null) !== ($_GET[$filter] ?? null)) {
            return false;
        }
    }
    return true;
}

function render_header(string $title, array $user): void
{
    $flash = take_flash();
    $notifications = notifications_for($user['id']);
    $unread = notify_count($user['id']);
    $currentPage = (string) ($_GET['page'] ?? 'dashboard');
    $profilePhoto = profile_photo_url($user);
    $guideFiles = [
        'admin' => 'Buku Panduan RPS TMJ sebagai Admin.pdf',
        'dosen' => 'Buku Panduan WEB RPS TMJ Sebagai Dosen Pengampu.pdf',
        'koops' => 'Buku Panduan WEB RPS TMJ Sebagai Koordinator Prodi Koops.pdf',
    ];
    $guideFile = $guideFiles[$user['role']] ?? null;
    ?>
    <!doctype html>
    <html lang="id">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?= e($title) ?> · Sistem Manajemen RPS</title>
      <link rel="icon" href="public/logo-tmj.png">
      <link rel="stylesheet" href="assets/css/app.css?v=<?= (string) filemtime(__DIR__ . '/assets/css/app.css') ?>">
      <script src="assets/js/guide.js?v=<?= (string) filemtime(__DIR__ . '/assets/js/guide.js') ?>" defer></script>
    </head>
    <body>
    <div class="app-shell">
      <input class="menu-toggle" type="checkbox" id="menu-toggle" aria-label="Tampilkan menu">
      <aside class="sidebar">
        <a class="brand" href="index.php?page=dashboard">
          <img src="public/logo-tmj.png" alt="Logo TMJ">
          <span><strong>TMJ</strong><small>Sistem Manajemen RPS</small></span>
        </a>
        <nav class="nav-menu" aria-label="Navigasi utama">
          <?php foreach (nav_links($user) as [$label, $href]): ?>
            <a class="nav-link<?= nav_is_active($href) ? ' active' : '' ?>" href="<?= e($href) ?>"><span class="nav-mark"></span><?= e($label) ?></a>
          <?php endforeach; ?>
        </nav>
      </aside>
      <label class="menu-backdrop" for="menu-toggle" aria-label="Tutup menu"></label>
      <div class="main-column">
        <header class="topbar">
          <div class="topbar-start">
            <label class="mobile-menu" for="menu-toggle" aria-label="Tampilkan menu">☰</label>
            <button class="button button-outline guide-trigger" type="button" data-guide-open aria-haspopup="dialog" aria-controls="user-guide">Panduan</button>
            <?php if ($user['role'] === 'admin'): ?>
              <button class="button button-outline guide-trigger" type="button" data-video-guide-open aria-haspopup="dialog" aria-controls="admin-video-guide">Video Panduan</button>
            <?php endif; ?>
          </div>
          <div class="top-actions">
            <details class="notification-menu">
              <summary aria-label="Notifikasi">🔔<?php if ($unread): ?><span class="badge-count"><?= $unread ?></span><?php endif; ?></summary>
              <div class="notification-popover">
                <div class="notification-head"><strong>Notifikasi</strong>
                  <?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_notifications_read"><input type="hidden" name="return_page" value="<?= e($currentPage) ?>"><button class="text-button">Tandai dibaca</button></form><?php endif; ?>
                </div>
                <?php if (!$notifications): ?><p class="muted pad">Belum ada notifikasi.</p>
                <?php else: foreach ($notifications as $notification): ?>
                  <a class="notification-item<?= !$notification['is_read'] ? ' unread' : '' ?>" href="<?= e($notification['link'] ?: 'index.php?page=dashboard') ?>">
                    <span><?= e($notification['message']) ?></span><small><?= e(format_date($notification['created_at'])) ?></small>
                  </a>
                <?php endforeach; endif; ?>
              </div>
            </details>
            <a class="top-profile" href="index.php?page=profile">
              <span class="user-summary"><strong><?= e($user['nama']) ?></strong><small><?= e(role_label($user['role'])) ?></small></span>
              <span class="top-profile-avatar"><?php if ($profilePhoto !== null): ?><img src="<?= e($profilePhoto) ?>" alt=""><?php else: ?><?= e(strtoupper(substr((string) $user['nama'], 0, 1))) ?><?php endif; ?></span>
            </a>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="icon-button" aria-label="Keluar" title="Keluar">↪</button></form>
          </div>
        </header>
        <dialog class="guide-dialog" id="user-guide" aria-labelledby="user-guide-title">
          <div class="guide-dialog-heading">
            <div><p class="muted">Panduan penggunaan</p><h2 id="user-guide-title">Panduan <?= e(role_label($user['role'])) ?></h2></div>
            <button class="icon-button" type="button" data-guide-close aria-label="Tutup panduan"><span aria-hidden="true">×</span></button>
          </div>
          <div class="guide-dialog-body">
            <p class="muted">Gunakan panduan berikut sesuai peran Anda sebagai <?= e(role_label($user['role'])) ?>.</p>
            <?php if ($guideFile !== null && is_file(__DIR__ . DIRECTORY_SEPARATOR . $guideFile)): ?>
              <a class="button button-primary" href="index.php?page=guide">Buka Panduan</a>
            <?php else: ?>
              <p class="alert alert-error">File PDF panduan untuk role ini tidak ditemukan.</p>
            <?php endif; ?>
          </div>
        </dialog>
        <?php if ($user['role'] === 'admin'): ?>
        <dialog class="guide-dialog video-guide-dialog" id="admin-video-guide" aria-labelledby="admin-video-guide-title">
          <div class="guide-dialog-heading">
            <div><p class="muted">Panduan penggunaan</p><h2 id="admin-video-guide-title">Video Panduan Admin</h2></div>
            <button class="icon-button" type="button" data-video-guide-close aria-label="Tutup video panduan"><span aria-hidden="true">×</span></button>
          </div>
          <div class="guide-dialog-body">
            <video class="video-guide-player" controls preload="metadata">
              <source src="presen.mp4" type="video/mp4">
              Browser Anda tidak mendukung pemutaran video.
            </video>
          </div>
        </dialog>
        <?php endif; ?>
        <main class="content">
          <?php if ($flash): ?><div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
        </main>
        <?php if (!in_array((string) ($_GET['page'] ?? ''), ['content', 'identity'], true)): ?>
        <footer class="app-footer">
          <strong>Copyright © 2026 D4 Teknik Multimedia Dan Jaringan</strong>
          <span>Politeknik Negeri Ujung Pandang</span>
        </footer>
        <?php endif; ?>
      </div>
    </div>
    </body>
    </html>
    <?php
}

function render_status(string $status): void
{
    [$label, $color] = status_meta($status);
    echo '<span class="status-badge" style="--status-color:' . e($color) . '">' . e($label) . '</span>';
}

function render_list_table(array $rows, array $user): void
{
    if (!$rows) {
        echo '<section class="empty-state card"><h2>Belum ada RPS yang cocok</h2><p class="muted">Ubah kata kunci atau filter semester.</p></section>';
        return;
    }
    ?>
    <div class="card table-wrap"><table>
      <thead><tr><th>Mata kuliah</th><th>Kode dokumen</th><th>Smt</th><th>Status</th><th>Terakhir diubah</th><th></th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr>
          <td class="strong"><?= e($r['identitas']['namaMK'] ?? '-') ?></td>
          <td><?= e($r['kode_dokumen']) ?></td><td><?= e($r['identitas']['semester'] ?? '-') ?></td>
          <td><?php render_status($r['status']); ?></td><td><?php render_last_edit($r['lastEdit'] ?? null); ?></td>
          <td class="actions-cell"><div class="actions-cell__controls">
            <a class="text-link" href="index.php?page=detail&id=<?= e(rawurlencode($r['id'])) ?>">Buka</a>
            <?php if ($user['role'] === 'admin'): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_rps"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button class="danger-link" aria-label="Hapus RPS">Hapus</button></form>
            <?php endif; ?>
          </div>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php
}

function render_last_edit(?array $edit): void
{
    if (!$edit) {
        echo '<span class="edit-meta muted">Belum ada riwayat perubahan</span>';
        return;
    }
    echo '<span class="edit-meta"><strong>' . e($edit['actor_name']) . '</strong><small>' . e(format_datetime($edit['created_at'])) . '</small></span>';
}

function render_rps_history(array $history): void
{
    ?>
    <section class="card edit-history">
      <h2>Riwayat perubahan</h2>
      <?php if (!$history): ?>
        <p class="muted">Riwayat perubahan sebelum fitur ini diaktifkan tidak tersedia.</p>
      <?php else: ?>
        <ol class="history-list">
          <?php foreach ($history as $entry): ?>
            <li class="history-item">
              <strong><?= e(format_datetime($entry['created_at'] ?? null)) ?> · <?= e($entry['actor_name'] ?? 'Pengguna') ?></strong>
              <p><?= e($entry['action'] ?? 'RPS diperbarui') ?></p>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>
    <?php
}

function render_reference_section(string $title, array $items, string $key, bool $required = true): void
{
    $references = [];
    foreach ($items as $item) {
        if (is_array($item) && is_scalar($item['teks'] ?? null)) {
            $reference = trim((string) $item['teks']);
            if ($reference !== '') {
                $references[] = $reference;
            }
        }
    }
    $referenceText = implode("\n", $references);
    ?>
    <section class="card form-list">
      <div class="section-heading"><div><h2><?= field_label_html($title, $required, !$required) ?></h2><p class="muted">Tekan “Tambah referensi” untuk mulai mengisi. Maksimal satu kolom; daftar dapat ditulis dalam beberapa baris.</p></div></div>
      <div class="reference-editor" data-reference-editor>
        <div class="reference-editor-fields" data-reference-fields<?= $referenceText === '' ? ' hidden' : '' ?>>
          <label class="field-wrap">
            <span class="label"><?= e($key === 'referensiUtama' ? 'Pustaka utama' : 'Pustaka pendukung') ?></span>
            <textarea class="field" rows="4" name="content[<?= e($key) ?>][0][teks]" data-reference-text><?= e($referenceText) ?></textarea>
          </label>
        </div>
        <button class="button <?= $referenceText !== '' ? 'button-danger' : 'button-outline' ?> reference-editor-toggle" type="button" data-reference-toggle aria-expanded="<?= $referenceText !== '' ? 'true' : 'false' ?>"><?= $referenceText !== '' ? 'Hapus referensi' : '＋ Tambah referensi' ?></button>
      </div>
    </section>
    <?php
}

function render_content_section(string $title, array $items, array $columns, string $key, int $maxRows = 0, bool $sectionRequired = true, string $footerHtml = ''): void
{
    $items = array_values(array_filter($items, static function ($item): bool {
        return is_array($item) && array_filter($item, static fn($value): bool => is_scalar($value) && trim((string) $value) !== '') !== [];
    }));
    $target = 'content-rows-' . $key;
    ?>
    <section class="card form-list">
      <div class="section-heading"><div><h2><?= field_label_html($title, $sectionRequired, !$sectionRequired) ?></h2><p class="muted">Isi baris yang diperlukan; biarkan baris lain kosong.</p></div></div>
      <div class="dynamic-rows" id="<?= e($target) ?>" data-next-index="<?= count($items) ?>" data-row-label="Baris"<?= $maxRows > 0 ? ' data-max-rows="' . $maxRows . '"' : '' ?>>
      <?php foreach ($items as $index => $item):
          $summary = '';
          foreach ($columns as $column) {
              $field = $column[0];
              if (is_scalar($item[$field] ?? null) && trim((string) $item[$field]) !== '') {
                  $summary = trim((string) $item[$field]);
                  break;
              }
          }
          ?>
        <details class="content-entry" data-row-index="<?= $index ?>">
          <summary><strong>Baris <?= $index + 1 ?></strong><span><?= e($summary !== '' ? $summary : 'Buka untuk mengubah isian') ?></span></summary>
          <div class="dynamic-row"><div class="dynamic-fields<?= count($columns) === 1 ? ' dynamic-fields-single' : '' ?>">
          <?php foreach ($columns as $column): [$field, $label, $type] = array_pad($column, 3, 'text'); $placeholder = $column[3] ?? ''; $colReq = (bool) ($column[4] ?? false); $colOpt = (bool) ($column[5] ?? false); $value = $item[$field] ?? ''; $minimum = $type === 'number' ? ((in_array($key, ['cpl', 'ikCpl', 'tujuan', 'kad', 'pokokBahasan'], true) && in_array($field, ['kode', 'cplKode'], true)) || ($key === 'penilaian' && in_array($field, ['kad', 'cpl'], true)) ? 1 : 0) : null; ?>
            <label class="field-wrap"><span class="label"><?= field_label_html($label, $colReq, $colOpt) ?></span>
              <?php if (in_array($field, ['deskripsi', 'teks', 'nama', 'bentuk'], true)): ?>
                <textarea class="field" rows="2" name="content[<?= e($key) ?>][<?= $index ?>][<?= e($field) ?>]"<?= $placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '' ?>><?= e($value) ?></textarea>
              <?php else: ?>
                <input class="field" type="<?= e($type ?? 'text') ?>" name="content[<?= e($key) ?>][<?= $index ?>][<?= e($field) ?>]" value="<?= e($value) ?>"<?= $minimum !== null ? ' min="' . $minimum . '" step="1"' : '' ?><?= $placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '' ?>>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
          </div></div>
        </details>
      <?php endforeach; ?>
      </div>
      <template data-row-template="<?= e($target) ?>">
        <details class="content-entry" open>
          <summary><strong>Baris __ROW__</strong><span>Isian baru</span></summary>
          <div class="dynamic-row"><div class="dynamic-fields<?= count($columns) === 1 ? ' dynamic-fields-single' : '' ?>">
          <?php foreach ($columns as $column): [$field, $label, $type] = array_pad($column, 3, 'text'); $placeholder = $column[3] ?? ''; $colReq = (bool) ($column[4] ?? false); $colOpt = (bool) ($column[5] ?? false); $minimum = $type === 'number' ? ((in_array($key, ['cpl', 'ikCpl', 'tujuan', 'kad', 'pokokBahasan'], true) && in_array($field, ['kode', 'cplKode'], true)) || ($key === 'penilaian' && in_array($field, ['kad', 'cpl'], true)) ? 1 : 0) : null; ?>
            <label class="field-wrap"><span class="label"><?= field_label_html($label, $colReq, $colOpt) ?></span>
              <?php if (in_array($field, ['deskripsi', 'teks', 'nama', 'bentuk'], true)): ?>
                <textarea class="field" rows="2" name="content[<?= e($key) ?>][__INDEX__][<?= e($field) ?>]"<?= $placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '' ?>></textarea>
              <?php else: ?>
                <input class="field" type="<?= e($type ?? 'text') ?>" name="content[<?= e($key) ?>][__INDEX__][<?= e($field) ?>]"<?= $minimum !== null ? ' min="' . $minimum . '" step="1"' : '' ?><?= $placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '' ?>>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
          </div></div>
        </details>
      </template>
      <div class="dynamic-row-actions" data-row-controls="<?= e($target) ?>" data-row-label="Baris">
        <?php if ($maxRows === 0 || count($items) < $maxRows): ?>
          <button class="button button-outline add-content-row" type="button" data-add-row="<?= e($target) ?>">＋ Tambah</button>
        <?php endif; ?>
        <?php foreach ($items as $index => $_item): ?>
          <button class="button button-danger" type="button" data-remove-row data-row-target="<?= e($target) ?>" data-row-index="<?= $index ?>" aria-label="Hapus baris <?= $index + 1 ?>">Hapus Baris <?= $index + 1 ?></button>
        <?php endforeach; ?>
      </div>
      <?= $footerHtml ?>
    </section>
    <?php
}

function render_rps_sections(array $rps, array $teamNames): void
{
    $identity = $rps['identitas'];
    $content = $rps['konten'];
    $renderRows = static function (string $title, array $rows, string $keyField = 'kode', string $valueField = 'deskripsi'): void {
        ?>
        <section class="card"><h2><?= e($title) ?></h2>
          <?php if (!$rows): ?><p class="muted">Belum diisi dosen.</p>
          <?php else: foreach ($rows as $row): ?><div class="detail-row"><span><?= e($row[$keyField] ?? '-') ?></span><p><?= nl2br(e($row[$valueField] ?? '-')) ?></p></div><?php endforeach; endif; ?>
        </section>
        <?php
    };
    ?>
    <section class="card"><h2>Identitas mata kuliah</h2><dl class="detail-list">
      <?php foreach ([
          'Rumpun' => $identity['rumpunMK'] ?? '', 'Semester' => $identity['semester'] ?? '',
          'Tahun akademik' => $identity['tahunAkademik'] ?? '',
          'Bobot SKS' => 'T=' . ($identity['bobotTeori'] ?? 0) . '; P=' . ($identity['bobotPraktik'] ?? 0),
          'Bentuk pembelajaran' => $identity['bentukPembelajaran'] ?? '', 'Metode' => $identity['metodePembelajaran'] ?? '',
          'Strategi' => $identity['strategiPembelajaran'] ?? '', 'Modalitas' => $identity['modalitas'] ?? '',
          'Tanggal penyusunan' => format_date($identity['tanggalPenyusunan'] ?? ''),
          'Prasyarat' => $content['prasyarat'] ?? '-', 'Media pembelajaran' => $content['mediaPembelajaran'] ?? 'E-learning',
          'Sumber belajar' => $content['sumberBelajar'] ?? '',
          'Tim dosen pengampu' => implode("\n", $teamNames),
          'Penjaminan mutu' => $rps['otorisasi']['penjaminanMutu'] ?? '',
          'Dosen pengembang' => $rps['otorisasi']['dosenPengembang'] ?? '',
          'Ketua prodi' => $rps['otorisasi']['ketuaProdi'] ?? '',
      ] as $label => $value): ?>
        <div class="detail-row"><dt><?= e($label) ?></dt><dd><?= nl2br(e($value)) ?></dd></div>
      <?php endforeach; ?>
    </dl></section>
    <section class="card"><h2>Deskripsi singkat</h2><p><?= nl2br(e($content['deskripsi']['singkat'] ?? 'Belum diisi dosen.')) ?></p></section>
    <?php
    $renderRows('CPL', $content['cpl'] ?? []);
    $renderRows('IK-CPL', array_map(static function ($r) {
        if (is_array($r) && trim((string) ($r['cplKode'] ?? '')) !== '') {
            $r['kode'] = ($r['kode'] ?? '') . ' (CPL ' . trim((string) $r['cplKode']) . ')';
        }
        return $r;
    }, $content['ikCpl'] ?? []));
    $renderRows('Capaian Pembelajaran Mata Kuliah (CPMK)', $content['tujuan'] ?? []);
    $renderRows('Sub-Capaian Pembelajaran Mata Kuliah (Sub-CPMK)', $content['kad'] ?? []);
    $renderRows('Pokok bahasan', $content['pokokBahasan'] ?? [], 'kode', 'nama');
    ?>
    <section class="card table-wrap"><h2>Rincian sesi pertemuan</h2>
      <?php if (empty($content['rincianSesi'])): ?><p class="muted">Belum diisi dosen.</p>
      <?php else: ?><table><thead><tr><?php foreach (['Minggu', 'Sub-CPMK', 'Pokok bahasan', 'Modalitas / bentuk / strategi / metode', 'Durasi', 'Pengalaman belajar', 'Kriteria & bentuk', 'Indikator', 'Bobot'] as $heading): ?><th><?= e($heading) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($content['rincianSesi'] as $session): ?>
          <tr><?php foreach (['minggu', 'kad', 'pokokBahasan'] as $key): ?><td><?= e($session[$key] ?? '') ?></td><?php endforeach; ?>
            <td><?= e(implode(' / ', array_filter([$session['modalitas'] ?? '', $session['bentuk'] ?? '', $session['strategi'] ?? '', $session['metode'] ?? '', $session['mediaPembelajaran'] ?? '', $session['sumberBelajar'] ?? '']))) ?></td>
            <td><?= nl2br(e(implode("\n", array_filter([
                !empty($session['durasiLuring']) ? 'Luring: ' . $session['durasiLuring'] : '',
                !empty($session['durasiDaring']) ? 'Daring: ' . $session['durasiDaring'] : '',
            ])))) ?></td>
            <td><?= nl2br(e($session['pengalaman'] ?? '')) ?></td>
            <td><?php foreach ([
                'Kriteria unjuk kerja' => [$session['kriteriaUnjukKerja'] ?? '', $session['bobotKriteriaUnjukKerja'] ?? ''],
                'Kriteria tugas' => [$session['kriteriaTugas'] ?? '', $session['bobotKriteriaTugas'] ?? ''],
                'Bentuk' => $session['bentukPenilaian'] ?? '',
                'Kriteria & bentuk' => $session['kriteria'] ?? '',
            ] as $label => $entry): $value = is_array($entry) ? $entry[0] : $entry; $weight = is_array($entry) ? $entry[1] : ''; if (trim((string) $value) !== ''): ?><strong><?= e($label) ?>:</strong> <?= nl2br(e($value)) ?><?= $weight !== '' ? ' (' . e($weight) . '%)' : '' ?><br><?php endif; endforeach; ?></td>
            <td><?= nl2br(e($session['indikator'] ?? '')) ?></td><td><?= e($session['bobot'] ?? '') ?>%</td>
          </tr>
        <?php endforeach; ?>
      </tbody></table><?php endif; ?>
    </section>
    <?php
    $assessments = $content['penilaian'] ?? [];
    ?>
    <section class="card"><h2>Penilaian</h2>
      <?php if (!$assessments): ?><p class="muted">Belum diisi dosen.</p><?php else: foreach ($assessments as $row): ?>
        <div class="detail-row"><span><?= e(($row['kad'] ?? '') . ' (' . ($row['bobot'] ?? 0) . '%)') ?></span><p><?= e(($row['bentuk'] ?? '') . (!empty($row['cpl']) ? ' · ' . $row['cpl'] : '')) ?></p></div>
      <?php endforeach; endif; ?>
    </section>
    <?php foreach (['referensiUtama' => 'Referensi utama', 'referensiPendukung' => 'Referensi pendukung'] as $key => $label): ?>
      <section class="card"><h2><?= e($label) ?></h2>
        <?php if (empty($content[$key])): ?><p class="muted">Belum diisi dosen.</p><?php else: ?><div class="reference-list"><?php foreach ($content[$key] as $reference): ?><p><?= nl2br(e($reference['teks'] ?? '')) ?></p><?php endforeach; ?></div><?php endif; ?>
      </section>
    <?php endforeach;
}

function print_doc_row(string $label, string $value): void
{
    ?>
    <tr><th scope="row"><?= e($label) ?></th><td><?= $value !== '' ? nl2br(e($value)) : '<span class="print-empty">-</span>' ?></td></tr>
    <?php
}

function print_doc_items(array $rows, string $keyField, string $valueField): string
{
    $items = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = trim((string) ($row[$keyField] ?? ''));
        $value = trim((string) ($row[$valueField] ?? ''));
        if ($key === '' && $value === '') {
            continue;
        }
        $items[] = $keyField === $valueField
            ? $value
            : trim(($key !== '' ? $key . ': ' : '') . $value);
    }
    return implode("\n", $items);
}

function render_print_document_legacy(array $rps, array $teamNames): void
{
    $identity = $rps['identitas'];
    $authorization = $rps['otorisasi'];
    $content = $rps['konten'];
    $content['deskripsi'] = is_array($content['deskripsi'] ?? null) ? $content['deskripsi'] : [];
    $sessions = array_values(array_filter($content['rincianSesi'] ?? [], 'is_array'));
    ?>
    <article class="print-document">
      <table class="print-identity">
        <tbody>
          <tr class="print-brand-row">
            <td class="print-logo-cell"><img src="public/logo-pnup.png" alt="Logo PNUP"></td>
            <td class="print-institution">
              <strong>POLITEKNIK NEGERI UJUNG PANDANG</strong>
              <span>JURUSAN TEKNIK INFORMATIKA DAN KOMPUTER</span>
              <span>PROGRAM STUDI D4 TEKNIK MULTIMEDIA DAN JARINGAN</span>
            </td>
            <td class="print-code"><strong>KODE DOKUMEN</strong><span><?= e($rps['kode_dokumen']) ?></span></td>
          </tr>
          <tr><th colspan="3" class="print-main-title">RENCANA PEMBELAJARAN SEMESTER</th></tr>
          <tr><th colspan="3" class="print-section-title">1. Identitas Mata Kuliah</th></tr>
        </tbody>
      </table>
      <table class="print-data-table">
        <tbody>
          <?php
          print_doc_row('Nama Mata Kuliah', (string) ($identity['namaMK'] ?? ''));
          print_doc_row('Kode Mata Kuliah', (string) ($identity['kodeMK'] ?? ''));
          print_doc_row('Rumpun Mata Kuliah', (string) ($identity['rumpunMK'] ?? ''));
          print_doc_row('Semester Ke-', (string) ($identity['semester'] ?? ''));
          print_doc_row('Tahun Akademik', (string) ($identity['tahunAkademik'] ?? ''));
          print_doc_row('Bobot SKS', 'T=' . ($identity['bobotTeori'] ?? 0) . '; P=' . ($identity['bobotPraktik'] ?? 0));
          print_doc_row('Bentuk Pembelajaran', (string) ($identity['bentukPembelajaran'] ?? ''));
          print_doc_row('Metode Pembelajaran', (string) ($identity['metodePembelajaran'] ?? ''));
          print_doc_row('Strategi Pembelajaran', (string) ($identity['strategiPembelajaran'] ?? ''));
          print_doc_row('Modalitas', (string) ($identity['modalitas'] ?? ''));
          print_doc_row(
              'Tanggal Penyusunan',
              'Penetapan: ' . format_date($identity['tanggalPenyusunan'] ?? null) . "\nRev. 1:\nRev. 2:"
          );
          ?>
          <tr><th scope="row" rowspan="3">Otorisasi</th><td><strong>Penjaminan Mutu</strong><br><?= e($authorization['penjaminanMutu'] ?? '') ?></td></tr>
          <tr><td><strong>Dosen Pengembang RPS</strong><br><?= e($authorization['dosenPengembang'] ?? '') ?></td></tr>
          <tr><td><strong>Ketua Program Studi</strong><br><?= e($authorization['ketuaProdi'] ?? '') ?></td></tr>
        </tbody>
      </table>

      <table class="print-content-table">
        <tbody>
          <tr><th colspan="2" class="print-section-title">2. Deskripsi Mata Kuliah</th></tr>
          <?php
          print_doc_row('Deskripsi Singkat Mata Kuliah', (string) ($content['deskripsi']['singkat'] ?? ''));
          print_doc_row('Capaian Pembelajaran Lulusan (CPL) yang terkait', print_doc_items($content['cpl'] ?? [], 'kode', 'deskripsi'));
          print_doc_row('Indikator CPL (IK-CPL)', print_doc_items($content['ikCpl'] ?? [], 'kode', 'deskripsi'));
          print_doc_row('Capaian Pembelajaran Mata Kuliah (CPMK)', print_doc_items($content['tujuan'] ?? [], 'kode', 'deskripsi'));
          print_doc_row('Sub-Capaian Pembelajaran Mata Kuliah (Sub-CPMK)', print_doc_items($content['kad'] ?? [], 'kode', 'deskripsi'));
          print_doc_row('Pokok Bahasan (Materi Pembelajaran)', print_doc_items($content['pokokBahasan'] ?? [], 'kode', 'nama'));
          print_doc_row('Mata Kuliah Prasyarat', (string) ($content['prasyarat'] ?? '-'));
          print_doc_row('Media Pembelajaran', (string) ($content['mediaPembelajaran'] ?? ''));
          print_doc_row('Sumber Belajar', (string) ($content['sumberBelajar'] ?? ''));
          print_doc_row('Dosen Pengampu', implode("\n", $teamNames));
          ?>
          <tr><th scope="row">Penilaian</th><td>
            <?php if (empty($content['penilaian'])): ?><span class="print-empty">-</span>
            <?php else: ?><table class="print-assessment"><thead><tr><th></th>
              <?php foreach ($content['penilaian'] as $assessment): ?><th><?= e($assessment['kad'] ?? '') ?></th><?php endforeach; ?>
            </tr></thead><tbody>
              <tr><th>Bobot (%)</th><?php foreach ($content['penilaian'] as $assessment): ?><td><?= e($assessment['bobot'] ?? '') ?></td><?php endforeach; ?></tr>
              <tr><th>Bentuk Asesmen</th><?php foreach ($content['penilaian'] as $assessment): ?><td><?= nl2br(e($assessment['bentuk'] ?? '')) ?></td><?php endforeach; ?></tr>
              <tr><th>CPL</th><?php foreach ($content['penilaian'] as $assessment): ?><td><?= e($assessment['cpl'] ?? '') ?></td><?php endforeach; ?></tr>
            </tbody></table><?php endif; ?>
          </td></tr>
          <tr><th scope="row">Referensi Pustaka</th><td>
            <strong>Utama:</strong><br><?= nl2br(e(print_doc_items($content['referensiUtama'] ?? [], 'teks', 'teks') ?: '-')) ?><br>
            <strong>Pendukung:</strong><br><?= nl2br(e(print_doc_items($content['referensiPendukung'] ?? [], 'teks', 'teks') ?: '-')) ?>
          </td></tr>
        </tbody>
      </table>

      <table class="print-session-table">
        <thead>
          <tr><th colspan="9" class="print-section-title">3. Rincian Tiap Sesi Pertemuan</th></tr>
          <tr>
            <th>Mg Ke-</th>
            <th>Sub-CPMK</th>
            <th>Pokok Bahasan (Materi/Pustaka)</th>
            <th>Modalitas, Bentuk, Strategi, Metode</th>
            <th>Durasi Waktu<br>Luring (menit)<br>Daring (menit)</th>
            <th>Pengalaman Belajar Mahasiswa</th>
            <th>Kriteria dan Bentuk Penilaian</th>
            <th>Indikator Penilaian</th>
            <th>Bobot (%)</th>
          </tr>
          <tr class="print-column-numbers"><?php foreach (range(1, 9) as $column): ?><th>(<?= $column ?>)</th><?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php if (!$sessions): ?><tr><td colspan="9" class="print-empty">Belum ada rincian sesi yang diisi.</td></tr>
          <?php else: foreach ($sessions as $session):
              $learning = [];
              foreach ([
                  'modalitas' => 'Modalitas', 'bentuk' => 'Bentuk', 'strategi' => 'Strategi',
                  'metode' => 'Metode', 'mediaPembelajaran' => 'Media Pembelajaran',
                  'sumberBelajar' => 'Sumber Belajar',
              ] as $key => $label) {
                  if (!empty($session[$key])) {
                      $learning[] = $label . ': ' . $session[$key];
                  }
              }
              $durations = [];
              foreach (['durasiLuring' => 'Luring (offline)', 'durasiDaring' => 'Daring (online)'] as $key => $label) {
                  if (!empty($session[$key])) {
                      $durations[] = $label . ': ' . $session[$key];
                  }
              }
              ?>
            <tr>
              <td><?= e($session['minggu'] ?? '') ?></td>
              <td><?= nl2br(e($session['kad'] ?? '')) ?></td>
              <td><?= nl2br(e($session['pokokBahasan'] ?? '')) ?></td>
              <td><?= nl2br(e(implode("\n", $learning))) ?></td>
              <td><?= nl2br(e(implode("\n", $durations))) ?></td>
              <td><?= nl2br(e($session['pengalaman'] ?? '')) ?></td>
              <td><?= nl2br(e($session['kriteria'] ?? '')) ?></td>
              <td><?= nl2br(e($session['indikator'] ?? '')) ?></td>
              <td><?= e($session['bobot'] ?? '') ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>

      <table class="print-signatures"><tbody><tr>
        <td>Mengetahui,<br>Ketua Program Studi<br><br><br><br><u><?= e($authorization['ketuaProdi'] ?? '') ?></u></td>
        <td>Disusun oleh,<br>Dosen Pengembang RPS<br><br><br><br><u><?= e($authorization['dosenPengembang'] ?? '') ?></u></td>
      </tr></tbody></table>
    </article>
    <?php
}


function render_login(): void
{
    $flash = take_flash();
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Masuk · Sistem Manajemen RPS</title>
        <link rel="icon" type="image/png" href="public/logo-tmj.png">
        <link rel="stylesheet" href="assets/css/app.css?v=<?= (string) filemtime(__DIR__ . '/assets/css/app.css') ?>">
    </head>
    <body class="login-page">
        <div class="login-grid">
            <section class="login-intro">
                <div class="login-brand">
                    <img src="public/logo-pnup.png" alt="Logo Politeknik Negeri Ujung Pandang">
                    <img src="public/logo-tmj.png" alt="Logo TMJ">
                    <strong>D4 TEKNIK MULTIMEDIA DAN JARINGAN</strong>
                </div>

                <div class="login-copy">
                    <h1>Sistem Informasi Manajemen Rencana Pembelajaran Semester</h1>

                    <div class="role-cards">
                        <article>
                            <b>01 · Admin</b>
                            <span>Menyiapkan identitas dan tim pengampu</span>
                        </article>
                        <article>
                            <b>02 · Dosen</b>
                            <span>Melengkapi isi dan rincian pembelajaran</span>
                        </article>
                        <article>
                            <b>03 · Koops</b>
                            <span>Meninjau dan memberi persetujuan</span>
                        </article>
                    </div>
                </div>

                <footer class="login-app-footer">
                    <strong>Copyright © 2026 D4 Teknik Multimedia Dan Jaringan</strong>
                    <span>Politeknik Negeri Ujung Pandang</span>
                </footer>
            </section>

            <section class="login-form-side">
                <form method="post" class="login-card">
                    <h2>Masuk ke akun Anda</h2>
                    <p class="muted">Masukkan username dan password.</p>

                    <?php if ($flash): ?>
                        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
                            <?= e($flash['message']) ?>
                        </div>
                    <?php endif; ?>

                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="login">

                    <label class="field-wrap">
                        <span class="label">Username</span>
                        <input
                            class="field"
                            id="demo-username"
                            name="username"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </label>

                    <label class="field-wrap">
                        <span class="label">Password</span>
                        <input
                            class="field"
                            id="demo-password"
                            type="password"
                            name="password"
                            autocomplete="current-password"
                            required
                        >
                    </label>

                    <button class="button button-primary full-width" type="submit">
                        Masuk
                    </button>
                    
<p style="text-align: center; margin-top: 14px;">
    <a href="index.php?page=forgot_password">
        Lupa Password?
    </a>
</p>


                   
                </form>
            </section>
        </div>

        <script>
        document.querySelectorAll('.demo-account').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('demo-username').value = this.dataset.user;
                document.getElementById('demo-password').value = '123456';
                this.closest('form').requestSubmit();
            });
        });
        </script>
    </body>
    </html>
    <?php
}
function render_forgot_password(): void
{
    $flash = take_flash();
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Lupa Password</title>
        <link rel="icon" type="image/png" href="public/logo-tmj.png">
        <link rel="stylesheet" href="assets/css/app.css">
    </head>
    <body class="login-page">
        <div class="login-form-side">
            <form method="post" class="login-card">
                <h2>Ubah Password</h2>
                <p class="muted">Masukkan password sementara yang diberikan Admin.</p>

                <?php if ($flash): ?>
                    <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
                        <?= e($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <?= csrf_field() ?>
                <input type="hidden" name="action" value="forgot_password">

                <label class="field-wrap">
                    <span class="label">Username</span>
                    <input class="field" name="username" required>
                </label>

                <label class="field-wrap">
                    <span class="label">Password sementara</span>
                    <input class="field" type="password" name="password_sementara" required>
                </label>

                <label class="field-wrap">
                    <span class="label">Password baru (minimal 8 karakter)</span>
                    <input class="field" type="password" name="password_baru" minlength="8" required>
                </label>

                <label class="field-wrap">
                    <span class="label">Konfirmasi password baru</span>
                    <input class="field" type="password" name="konfirmasi_password" minlength="8" required>
                </label>

                <button class="button button-primary full-width" type="submit">
                    Simpan Password Baru
                </button>

                <p style="text-align:center; margin-top:14px;">
                    <a href="index.php?page=login">Kembali ke Login</a>
                </p>
            </form>
        </div>
    </body>
    </html>
    <?php
}

if ($page === 'login') {
    if ($user) {
        redirect('index.php?page=dashboard');
    }
    render_login();
    exit;
}

$user = require_login();

if ($page === 'guide') {
    $guideFile = guide_pdf_for_role((string) $user['role']);
    $guidePath = $guideFile === null
        ? null
        : __DIR__ . DIRECTORY_SEPARATOR . $guideFile;

    if ($guideFile === null || $guidePath === null || !is_file($guidePath)) {
        http_response_code(404);
        exit('File panduan untuk role ini tidak ditemukan.');
    }

    $guideTitle = 'Panduan ' . role_label((string) $user['role']);
    ?>
    <!doctype html>
    <html lang="id">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?= e($guideTitle) ?> · Sistem Manajemen RPS</title>
      <link rel="icon" type="image/png" href="public/logo-tmj.png?v=<?= (string) filemtime(__DIR__ . '/public/logo-tmj.png') ?>">
      <link rel="stylesheet" href="assets/css/app.css?v=<?= (string) filemtime(__DIR__ . '/assets/css/app.css') ?>">
    </head>
    <body class="guide-viewer">
      <header class="guide-viewer-header">
        <a class="button button-outline" href="index.php?page=dashboard">Kembali ke aplikasi</a>
        <strong><?= e($guideTitle) ?></strong>
        <a class="button button-outline" href="<?= e(rawurlencode($guideFile)) ?>" download>Unduh PDF</a>
      </header>
      <iframe class="guide-viewer-frame" title="<?= e($guideTitle) ?>" src="<?= e(rawurlencode($guideFile)) ?>"></iframe>
    </body>
    </html>
    <?php
    exit;
}

if ($page === 'content') {
    $rps = fetch_rps($id);
    if (!$rps || !can_edit_content($user, $rps)) {
        $page = 'unauthorized';
    } else {
        $lockOwner = load_editor_lock($rps, $user);
    }
}
$lockOwner = $lockOwner ?? null;

if ($page === 'identity') {
    require_role(['admin']);
}
if ($page === 'users') {
    require_role(['admin']);
}
if ($page === 'stats') {
    require_role(['koops']);
}

if ($page === 'print') {
    $rps = fetch_rps($id);
    if (!$rps || !can_view_rps($user, $rps)) {
        $page = 'unauthorized';
    } else {
        $teamMap = user_names($rps['assignedTo']);
        $teamNames = array_values(array_filter(array_map(static fn($uid) => $teamMap[$uid] ?? null, $rps['assignedTo'])));
        $showPrintButton = $user['role'] !== 'dosen' || $rps['status'] === 'approved';
        ?>
        <!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($rps['identitas']['namaMK'] ?? 'RPS') ?> · Cetak RPS</title><link rel="icon" type="image/png" href="public/logo-tmj.png"><link rel="stylesheet" href="assets/css/app.css?v=<?= (string) filemtime(__DIR__ . '/assets/css/app.css') ?>"></head><body class="print-page">
        <?php render_print_document($rps, $teamNames, $showPrintButton); ?>
        </body></html>
        <?php
        exit;
    }
}

if ($page === 'download_example') {
    if (!$user) {
        redirect('index.php?page=login');
    }
    if (!in_array($user['role'], ['dosen', 'koops'], true)) {
        redirect('index.php?page=dashboard');
    }
    $exampleId = $id;
    $stmt = db()->prepare(
        'SELECT title, original_name, stored_path FROM rps_examples WHERE id = ?'
    );
    $stmt->execute([$exampleId]);
    $example = $stmt->fetch();
    if (!$example) {
        http_response_code(404);
        exit('Contoh RPS tidak ditemukan.');
    }
    $relativePath = (string) $example['stored_path'];
    if (!preg_match('/\Apublic\/rps-examples\/[a-f0-9]{32}\.(?:pdf|doc|docx)\z/', $relativePath)) {
        http_response_code(404);
        exit('File contoh RPS tidak valid.');
    }
    $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (!is_file($filePath)) {
        http_response_code(404);
        exit('File contoh RPS tidak ditemukan.');
    }
    $extension = strtolower(pathinfo((string) $example['original_name'], PATHINFO_EXTENSION));
    $mimeTypes = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];
    header('Content-Type: ' . ($mimeTypes[$extension] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) $example['original_name']) . '"');
    header('Content-Length: ' . (string) filesize($filePath));
    readfile($filePath);
    exit;
}

render_header('Sistem Manajemen RPS', $user);

switch ($page) {
    case 'notifications':
        if ($user['role'] !== 'koops') {
            redirect('index.php?page=dashboard');
        }
        ?>
        <?php if ($user['role'] === 'koops'): ?>
        <?php $uploadedExamples = rps_examples(); ?>
        <section class="card rps-example-card">
          <h2>Unggah Contoh RPS</h2>
          <form method="post" enctype="multipart/form-data" class="rps-example-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_rps_example">
            <div class="rps-example-files" data-rps-example-files>
              <div class="rps-example-file-row"><label class="field-wrap"><span class="label">File contoh RPS</span><input class="field" type="file" name="rps_example" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></label></div>
            </div>
            <button type="submit" class="button button-primary">Unggah contoh RPS</button>
            <p class="muted">Format PDF, DOC, atau DOCX. Ukuran maksimal 10 MB.</p>
          </form>
        </section>
        <?php if ($uploadedExamples): ?>
        <section class="card rps-example-list">
          <h2>File yang sudah diunggah</h2>
          <div class="dynamic-rows">
            <?php foreach ($uploadedExamples as $example): ?>
            <div class="dynamic-row rps-example-row">
              <div><strong><?= e($example['title']) ?></strong><small class="muted"><?= e($example['original_name']) ?></small></div>
              <div class="rps-example-row-actions">
                <a class="button button-outline" href="index.php?page=download_example&id=<?= e(rawurlencode($example['id'])) ?>">Unduh</a>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_rps_example"><input type="hidden" name="example_id" value="<?= e($example['id']) ?>"><button type="submit" class="button button-danger" onclick="return confirm('Hapus file contoh RPS ini?')">Hapus</button></form>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>
        <?php endif; ?>
        <?php
        break;

    case 'dashboard':
        $rows = list_rps($user);
        $counts = array_fill_keys(['draft', 'submitted', 'approved', 'revisi'], 0);
        foreach ($rows as $row) $counts[$row['status']]++;
        $copy = ['admin' => 'Kelola kerangka RPS dan akun pengguna.', 'dosen' => 'Lengkapi RPS yang ditugaskan kepada Anda.', 'koops' => 'Review RPS yang diajukan dosen.'];
        $examples = rps_examples();
        ?>
        <div class="page-heading"><div><h1>Halo, <?= e($user['nama']) ?></h1><p class="muted"><?= e($copy[$user['role']]) ?></p></div></div>
        <?php if (in_array($user['role'], ['dosen', 'koops'], true) && signature_photo_url($user) === null): ?>
          <div class="notice-banner warning" role="alert">
            <span><strong>Perhatian: Tanda tangan digital Anda belum diunggah.</strong> Silakan unggah di menu Profil agar dokumen RPS dapat diajukan dan disahkan secara otomatis.</span>
            <a class="button button-primary" href="index.php?page=profile">Unggah TTD Sekarang →</a>
          </div>
        <?php endif; ?>

        <div class="stat-grid"><?php foreach ($counts as $status => $count): [$label, $color] = status_meta($status); ?>
          <a class="card stat-card" href="index.php?page=list&status=<?= e($status) ?>"><strong style="color:<?= e($color) ?>"><?= $count ?></strong><span><?= e($label) ?></span></a>
        <?php endforeach; ?></div>
        <?php if ($user['role'] === 'koops' && $counts['submitted'] > 0): ?><div class="notice-banner"><strong><?= $counts['submitted'] ?> RPS menunggu review Anda.</strong><a href="index.php?page=list&status=submitted">Mulai review →</a></div><?php endif; ?>
        <?php if ($rows): ?><section class="card distribution"><h2>Sebaran status RPS</h2><div class="distribution-bar"><?php foreach ($counts as $status => $count): if ($count): [$label, $color] = status_meta($status); ?><span style="width:<?= e((string) ($count / count($rows) * 100)) ?>%;background:<?= e($color) ?>" title="<?= e($label . ': ' . $count) ?>"></span><?php endif; endforeach; ?></div></section><?php endif; ?>
        <?php if ($user['role'] === 'dosen' && $examples): ?>
        <section class="card rps-example-list">
          <h2>Contoh RPS</h2>
          <div class="dynamic-rows">
            <?php foreach ($examples as $example): ?>
            <div class="dynamic-row rps-example-row">
              <div><strong><?= e($example['title']) ?></strong><small class="muted"><?= e($example['original_name']) ?></small></div>
              <a class="button button-outline" href="index.php?page=download_example&id=<?= e(rawurlencode($example['id'])) ?>">Unduh</a>
            </div>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>
        <section class="card table-wrap activity"><h2>Aktivitas terbaru</h2><?php if (!$rows): ?><p class="muted">Belum ada RPS.</p><?php else: ?><table><thead><tr><th>Mata kuliah</th><th>Terakhir diubah</th><th>Status</th></tr></thead><tbody><?php foreach (array_slice($rows, 0, 5) as $r): ?><tr><td><a class="text-link" href="index.php?page=detail&id=<?= e(rawurlencode($r['id'])) ?>"><?= e($r['identitas']['namaMK'] ?? '-') ?></a></td><td><?php render_last_edit($r['lastEdit'] ?? null); ?></td><td><?php render_status($r['status']); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
        <?php
        break;

    case 'list':
        $statusFilter = (string) ($_GET['status'] ?? '');
        $semesterFilter = (string) ($_GET['semester'] ?? '');
        $search = trim((string) ($_GET['q'] ?? ''));
        $rows = list_rps($user);
        $allRows = $rows;
        if ($statusFilter !== '') $rows = array_values(array_filter($rows, static fn($r) => $r['status'] === $statusFilter));
        if (isset($_GET['riwayat'])) $rows = array_values(array_filter($rows, static fn($r) => !empty($r['review']['history'])));
        if ($semesterFilter !== '') $rows = array_values(array_filter($rows, static fn($r) => (string) ($r['identitas']['semester'] ?? '') === $semesterFilter));
        if ($search !== '') $rows = array_values(array_filter($rows, static fn($r) => stripos(($r['identitas']['namaMK'] ?? '') . ' ' . ($r['identitas']['kodeMK'] ?? ''), $search) !== false));
        ?>
        <div class="page-heading"><h1>RPS</h1><?php if ($user['role'] === 'admin'): ?><a class="button button-primary rps-create-button" href="index.php?page=identity">＋ Buat RPS</a><?php endif; ?></div>
        <form method="get" class="filter-bar"><input type="hidden" name="page" value="list"><label class="search-field"><span aria-hidden="true">⌕</span><input class="field" name="q" placeholder="Cari nama atau kode mata kuliah" value="<?= e($search) ?>"></label>
          <select class="field select-field" name="semester"><option value="">Semua semester</option><?php for ($semester = 1; $semester <= 8; $semester++): ?><option value="<?= $semester ?>"<?= $semesterFilter === (string) $semester ? ' selected' : '' ?>>Semester <?= $semester ?></option><?php endfor; ?></select>
          <?php if (isset($_GET['riwayat'])): ?><input type="hidden" name="riwayat" value="1"><?php endif; ?><button class="button button-outline">Cari</button>
        </form>
        <nav class="status-tabs"><a class="<?= !$statusFilter && !isset($_GET['riwayat']) ? 'selected' : '' ?>" href="index.php?page=list">Semua <span><?= count($allRows) ?></span></a>
          <?php foreach (['draft', 'submitted', 'approved', 'revisi'] as $status): [$label] = status_meta($status); ?><a class="<?= $statusFilter === $status ? 'selected' : '' ?>" href="index.php?page=list&status=<?= e($status) ?>"><?= e($label) ?><span><?= count(array_filter($allRows, static fn($r) => $r['status'] === $status)) ?></span></a><?php endforeach; ?>
        </nav>
        <?php render_list_table($rows, $user); ?>
        <?php
        break;

    case 'identity':
        $rps = $id !== '' ? fetch_rps($id) : null;
        if ($id !== '' && !$rps) {
            echo '<section class="card"><h1>RPS tidak ditemukan</h1></section>';
            break;
        }
        $identity = $rps['identitas'] ?? [
            'namaMK' => '', 'kodeMK' => '', 'rumpunMK' => '', 'semester' => 1,
            'tahunAkademik' => '2025/2026', 'tanggalPenyusunan' => today(), 'bobotTeori' => 0, 'bobotPraktik' => 2,
            'bentukPembelajaran' => '', 'metodePembelajaran' => '', 'strategiPembelajaran' => '', 'modalitas' => '',
        ];
        $authorization = $rps['otorisasi'] ?? ['penjaminanMutu' => '', 'dosenPengembang' => '', 'ketuaProdi' => ''];
        $selected = $rps['assignedTo'] ?? [];
        $dosen = all_users('dosen');
        $code = $rps['kode_dokumen'] ?? generate_document_code((int) db()->query('SELECT COUNT(*) FROM rps')->fetchColumn() + 22);
        ?>
        <div class="page-heading"><div><h1><?= $rps ? 'Ubah identitas dan tim pengampu' : 'Buat RPS baru' ?></h1><p class="muted">Kode dokumen: <?= e($code) ?><?= $rps ? '' : ' (otomatis)' ?></p><?php if ($rps) render_last_edit($rps['lastEdit'] ?? null); ?></div></div>
        <form method="post" enctype="multipart/form-data" class="stack-form" data-identity-validation novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="save_identity"><?php if ($rps): ?><input type="hidden" name="id" value="<?= e($rps['id']) ?>"><?php endif; ?>
          <p class="muted required-legend"><span class="required-mark" aria-hidden="true">*</span> Menandakan kolom wajib diisi.</p>
          <div class="alert alert-error identity-validation-feedback" role="alert" aria-live="assertive" tabindex="-1" data-validation-feedback hidden></div>
          <section class="card form-grid"><h2>Identitas mata kuliah</h2>
            <?php foreach ([
                ['namaMK', 'Nama mata kuliah', 'text'], ['kodeMK', 'Kode mata kuliah', 'text'], ['rumpunMK', 'Rumpun mata kuliah', 'text'],
                ['semester', 'Semester ke-', 'number'], ['tahunAkademik', 'Tahun akademik', 'text'], ['tanggalPenyusunan', 'Tanggal penyusunan', 'date'],
                ['bobotTeori', 'Bobot SKS teori (T)', 'number'], ['bobotPraktik', 'Bobot SKS praktik (P)', 'number'],
                ['bentukPembelajaran', 'Bentuk pembelajaran', 'text'], ['metodePembelajaran', 'Metode pembelajaran', 'text'],
                ['strategiPembelajaran', 'Strategi pembelajaran', 'text'], ['modalitas', 'Modalitas', 'text'],
            ] as [$key, $label, $type]): ?>
              <label class="field-wrap"><span class="label"><?= field_label_html($label, true) ?></span><input class="field" type="<?= e($type) ?>" name="identitas[<?= e($key) ?>]" value="<?= e($identity[$key] ?? '') ?>"<?= $type === 'number' ? ' min="' . ($key === 'semester' ? '1' : '0') . '" step="1"' . ($key === 'semester' ? ' max="8"' : '') : '' ?> required></label>
            <?php endforeach; ?>
          </section>
          <section class="card"><h2><?= field_label_html('Tim dosen pengampu', true) ?></h2><p class="muted">Pilih minimal satu dosen. Dosen yang dipilih otomatis bisa mengisi konten RPS ini.</p>
            <div class="user-check-grid"><?php foreach ($dosen as $lecturer): ?><label class="check-card"><input type="checkbox" name="assignedTo[]" value="<?= e($lecturer['id']) ?>"<?= in_array($lecturer['id'], $selected, true) ? ' checked' : '' ?>><span><?= e($lecturer['nama']) ?></span></label><?php endforeach; ?></div>
          </section>
          <?php $allUsersForAuth = array_values(array_filter(all_users(), static fn($u) => ($u['role'] ?? '') !== 'admin')); ?>
          <datalist id="official-user-names">
            <?php foreach ($allUsersForAuth as $uOpt): ?><option value="<?= e($uOpt['nama']) ?>"></option><?php endforeach; ?>
          </datalist>
          <section class="card form-grid three-col">
            <div style="grid-column: 1 / -1;">
              <h2>Otorisasi</h2>
              <p class="muted" style="margin:4px 0 0;">Ketik atau pilih nama pejabat sesuai profil akunnya. Tanda tangan digital akan ditarik otomatis berdasarkan kecocokan nama dari profil Dosen Pengampu, Penjamin Mutu, dan Koordinator Prodi.</p>
            </div>
            <?php foreach (['penjaminanMutu' => 'Penjaminan mutu', 'dosenPengembang' => 'Dosen pengembang', 'ketuaProdi' => 'Ketua program studi'] as $key => $label): ?>
              <label class="field-wrap">
                <span class="label"><?= field_label_html($label, true) ?></span>
                <input class="field" list="official-user-names" name="otorisasi[<?= e($key) ?>]" value="<?= e($authorization[$key] ?? '') ?>" required>
              </label>
            <?php endforeach; ?>
          </section>
          <div class="form-actions"><button class="button button-primary"><?= $rps ? 'Simpan perubahan' : 'Buat RPS' ?></button><a class="button button-outline" href="index.php?page=list">Batal</a></div>
        </form>
        <script src="assets/js/identity-validation.js?v=<?= (string) filemtime(__DIR__ . '/assets/js/identity-validation.js') ?>" defer></script>
        <?php
        break;
        
        //rps
    case 'content':
        if (!isset($rps)) $rps = fetch_rps($id);
        if (!$rps || !can_edit_content($user, $rps)) {
            echo '<section class="card"><h1>Akses ditolak</h1><p>Anda tidak diizinkan mengubah konten RPS ini.</p></section>';
            break;
        }
        $content = $rps['konten'];
        $teamMap = user_names($rps['assignedTo']);
        $sessionFields = [
            'minggu' => 'Minggu ke-', 'kad' => 'Sub-CPMK',
            'pokokBahasan' => 'Pokok bahasan (materi pembelajaran)', 'pustaka' => 'Sumber modul',
            'modalitas' => 'Modalitas', 'bentuk' => 'Bentuk pembelajaran', 'strategi' => 'Strategi pembelajaran',
            'metode' => 'Metode pembelajaran', 'mediaPembelajaran' => 'Media pembelajaran',
            'sumberBelajar' => 'Sumber pembelajaran',
            'durasiDaring' => 'Durasi daring (online, menit)', 'durasiLuring' => 'Durasi luring (offline, menit)',
            'pengalaman' => 'Pengalaman belajar mahasiswa',
            'kriteriaUnjukKerja' => 'Kriteria unjuk kerja', 'bobotKriteriaUnjukKerja' => 'Bobot (%)',
            'kriteriaTugas' => 'Kriteria tugas', 'bobotKriteriaTugas' => 'Bobot (%)',
            'bentukPenilaian' => 'Bentuk penilaian',
            'indikator' => 'Indikator penilaian', 'bobot' => 'Bobot penilaian (%)',
        ];
        $sessionRequiredFields = ['minggu', 'kad', 'pokokBahasan', 'pustaka', 'modalitas', 'bentuk', 'strategi', 'metode', 'pengalaman', 'indikator', 'bobot'];
        $sessionOptionalFields = ['durasiDaring', 'durasiLuring', 'kriteriaUnjukKerja', 'bobotKriteriaUnjukKerja', 'kriteriaTugas', 'bobotKriteriaTugas', 'bentukPenilaian'];
        $sessionFieldGroups = [
            'modalitas' => 'Modalitas, Bentuk, Strategi dan Metode Pembelajaran',
            'durasiDaring' => 'Durasi Waktu (Isi Minimal Salah Satu)',
            'kriteriaUnjukKerja' => 'Kriteria dan Bentuk Penilaian (Isi Minimal Salah Satu Kriteria)',
            'indikator' => 'Indikator Penilaian',
        ];
        $sessionFieldHints = [
            'durasiDaring' => 'Opsional — wajib mengisi minimal salah satu antara Durasi daring atau Durasi luring.',
            'durasiLuring' => 'Opsional — wajib mengisi minimal salah satu antara Durasi daring atau Durasi luring.',
            'kriteriaUnjukKerja' => 'Opsional — wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas.',
            'kriteriaTugas' => 'Opsional — wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas.',
            'bobot' => 'Dijumlahkan otomatis dari bobot kriteria unjuk kerja dan kriteria tugas. Total seluruh sesi harus 100%.',
        ];
        $sessions = array_values(array_filter($content['rincianSesi'] ?? [], static function ($session): bool {
            return is_array($session) && array_filter($session, static fn($value): bool => is_scalar($value) && trim((string) $value) !== '') !== [];
        }));
        $sessionTarget = 'content-rows-rincianSesi';
        ?>
        <div class="page-heading"><div><h1><?= e($rps['identitas']['namaMK'] ?? 'RPS') ?></h1><p class="muted">Identitas mata kuliah dan tim pengampu diatur admin. Bagian berikut dikelola tim dosen.</p><?php render_last_edit($rps['lastEdit'] ?? null); ?></div></div>
        <div class="content-intro-stack">
          <section class="card"><h2>Dosen pengampu</h2><ul class="contribution-list"><?php foreach ($rps['assignedTo'] as $uid): ?><li><span><?= e($teamMap[$uid] ?? 'Pengguna') ?><?= $uid === $user['id'] ? ' (Anda)' : '' ?></span></li><?php endforeach; ?></ul></section>
          <?php if ($lockOwner): ?><div class="notice-banner warning lock-note"><strong>Sedang diedit oleh <?= e($lockOwner['nama']) ?>.</strong> Formulir hanya bisa dibaca sampai penguncian berakhir. Kunci berakhir otomatis setelah 8 jam atau saat pemilik keluar.</div><?php endif; ?>
          <?php if (!$lockOwner): ?><div class="notice-banner lock-note">Formulir dikunci untuk Anda. Kunci berakhir otomatis setelah 8 jam atau saat Anda keluar dari akun.</div><?php endif; ?>
          <?php
          $editorSigReadiness = check_rps_signature_readiness($rps);
          $editorMissingSigs = array_filter([
              $editorSigReadiness['dosenPengembang'],
              $editorSigReadiness['penjaminanMutu'],
          ], static fn(array $item): bool => !$item['hasSignature']);
          if ($editorMissingSigs):
          ?>
            <div class="notice-banner warning lock-note sig-info-banner" role="status">
              <span><strong>Info Otorisasi TTD:</strong> Sebelum diajukan ke Koops, pastikan TTD digital sudah terunggah pada profil: <?= e(implode(', ', array_map(static fn(array $item): string => $item['roleLabel'] . ' (' . ($item['name'] ?: '-') . ')', $editorMissingSigs))) ?>.</span>
              <?php if (signature_photo_url($user) === null): ?><a class="sig-info-link" href="index.php?page=profile">Unggah TTD saya →</a><?php endif; ?>
            </div>
          <?php endif; ?>
          <?php if ($rps['status'] === 'revisi' && !empty($rps['review']['catatan'])): ?><section class="alert alert-error"><strong>Catatan revisi dari koordinator prodi</strong><?php foreach ($rps['review']['catatan'] as $note): ?><p><?php if (trim((string) ($note['bagian'] ?? '')) !== ''): ?><b><?= e($note['bagian']) ?>:</b> <?php endif; ?><?= e($note['teks'] ?? '') ?></p><?php endforeach; ?></section><?php endif; ?>
        </div>
        <form method="post" class="stack-form content-editor">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($rps['id']) ?>">
          <p class="muted required-legend"><span class="required-mark" aria-hidden="true">*</span> Menandakan bagian/kolom wajib diisi sebelum diajukan ke Koordinator Prodi.</p>
          <fieldset class="stack-form"<?= $lockOwner ? ' disabled' : '' ?>>
            <section class="card"><label class="field-wrap"><span class="label"><?= field_label_html('Deskripsi singkat mata kuliah', true) ?></span><textarea class="field" rows="4" name="singkat"><?= e($content['deskripsi']['singkat'] ?? '') ?></textarea></label></section>
            <?php
            render_content_section('CPL yang mengait ke MK', $content['cpl'] ?? [], [['kode', 'Kode CPL', 'number', '3', true], ['deskripsi', 'Capaian pembelajaran lulusan', 'text', '', true]], 'cpl', 0, true);
            render_content_section('Indikator CPL (IK-CPL)', $content['ikCpl'] ?? [], [['kode', 'Kode IK-CPL', 'number', '3', true], ['deskripsi', 'Indikator CPL', 'text', '', true]], 'ikCpl', 0, true);
            render_content_section('Capaian Pembelajaran Mata Kuliah (CPMK)', $content['tujuan'] ?? [], [['kode', 'Kode CPMK', 'number', '1', true], ['deskripsi', 'Deskripsi Capaian Pembelajaran Mata Kuliah (CPMK)', 'text', '', true]], 'tujuan', 0, true);
            render_content_section('Sub-Capaian Pembelajaran Mata Kuliah (Sub-CPMK)', $content['kad'] ?? [], [['kode', 'Kode Sub-CPMK', 'number', '1', true], ['deskripsi', 'Deskripsi Sub-Capaian Pembelajaran Mata Kuliah (Sub-CPMK)', 'text', '', true]], 'kad', 0, true);
            render_content_section('Pokok bahasan', $content['pokokBahasan'] ?? [], [['kode', 'Kode MP', 'number', '1', true], ['nama', 'Nama pokok bahasan', 'text', '', true]], 'pokokBahasan', 0, true);
            render_content_section('Penilaian', $content['penilaian'] ?? [], [['kad', 'Kode Sub-CPMK', 'number', '1', true], ['bobot', 'Bobot %', 'number', '60', true], ['bentuk', 'Bentuk asesmen', 'text', '', true], ['cpl', 'Kode CPL', 'number', '3', true]], 'penilaian', 0, true, '<div class="weight-summary" id="assessment-total-weight-banner" role="status" aria-live="polite"></div>');
            render_reference_section('Referensi utama', $content['referensiUtama'] ?? [], 'referensiUtama', true);
            render_reference_section('Referensi pendukung', $content['referensiPendukung'] ?? [], 'referensiPendukung', false);
            ?>
            <section class="card"><label class="field-wrap"><span class="label"><?= field_label_html('Mata kuliah prasyarat', false, true) ?></span><textarea class="field" rows="2" name="prasyarat"><?= e($content['prasyarat'] ?? '') ?></textarea></label></section>
            <section class="card session-list">
              <div class="section-heading"><div><h2><?= field_label_html('Rincian sesi pertemuan', true) ?></h2><p class="muted">Tambahkan sesi yang diperlukan. Sesi boleh dikelompokkan, misalnya 1–4. Total bobot seluruh sesi wajib tepat 100%.</p></div></div>
              <div class="session-rows dynamic-rows" id="<?= e($sessionTarget) ?>" data-next-index="<?= count($sessions) ?>" data-row-label="Sesi">
                <?php foreach ($sessions as $index => $session):
                    $sessionSummary = trim((string) ($session['minggu'] ?? ''));
                    $workWeight = trim((string) ($session['bobotKriteriaUnjukKerja'] ?? ''));
                    $taskWeight = trim((string) ($session['bobotKriteriaTugas'] ?? ''));
                    $sessionTotalWeight = $workWeight !== '' || $taskWeight !== ''
                        ? rtrim(rtrim(number_format((float) $workWeight + (float) $taskWeight, 2, '.', ''), '0'), '.')
                        : (string) ($session['bobot'] ?? '');
                    if (!empty($session['pokokBahasan'])) {
                        $sessionSummary .= ($sessionSummary !== '' ? ' · ' : '') . trim((string) $session['pokokBahasan']);
                    }
                    ?>
                  <details class="content-entry session-entry" data-row-index="<?= $index ?>">
                    <summary><strong>Sesi <?= $index + 1 ?></strong><span><?= e($sessionSummary !== '' ? $sessionSummary : 'Buka untuk mengubah isian') ?></span></summary>
                    <div class="session-card"><div class="session-fields">
                    <?php foreach ($sessionFields as $key => $label): ?>
                      <?php if (isset($sessionFieldGroups[$key])): ?><h3 class="session-fields-heading"><?= e($sessionFieldGroups[$key]) ?></h3><?php endif; ?>
                      <?php
                      $sessionValue = $session[$key] ?? '';
                      if (in_array($key, ['mediaPembelajaran', 'sumberBelajar'], true) && trim((string) $sessionValue) === '') {
                          $sessionValue = $content[$key] ?? '';
                      }
                      $isReqSessionField = in_array($key, $sessionRequiredFields, true) && $key !== 'bobot';
                      ?>
                      <label class="field-wrap session-field session-field-<?= e($key) ?>">
                        <span class="label"><?= field_label_html($label, in_array($key, $sessionRequiredFields, true), in_array($key, $sessionOptionalFields, true)) ?></span>
                        <?php if (isset($sessionFieldHints[$key])): ?><small class="muted"><?= e($sessionFieldHints[$key]) ?></small><?php endif; ?>
                        <?php if (in_array($key, ['bobotKriteriaUnjukKerja', 'bobotKriteriaTugas'], true)): ?>
                          <input class="field session-weight-input" type="number" min="0" step="0.01" name="content[rincianSesi][<?= $index ?>][<?= e($key) ?>]" value="<?= e($session[$key] ?? '') ?>">
                        <?php elseif ($key === 'bobot'): ?>
                          <input class="field session-weight-total" type="number" min="0" step="0.01" name="content[rincianSesi][<?= $index ?>][bobot]" value="<?= e($sessionTotalWeight) ?>" readonly>
                        <?php elseif (in_array($key, ['mediaPembelajaran', 'sumberBelajar'], true)): ?>
                          <textarea class="field" rows="2" name="content[rincianSesi][<?= $index ?>][<?= e($key) ?>]"><?= e($sessionValue) ?></textarea>
                        <?php else: ?>
                          <textarea class="field" rows="<?= $key === 'minggu' ? 1 : 2 ?>" name="content[rincianSesi][<?= $index ?>][<?= e($key) ?>]"<?= $isReqSessionField ? ' data-session-required="' . e($key) . '" data-field-label="' . e($label) . '"' : '' ?>><?= e($session[$key] ?? '') ?></textarea>
                        <?php endif; ?>
                      </label>
                      <?php if ($key === 'pustaka'): ?>
                        <div class="weight-summary is-invalid session-criteria-warning" data-pustaka-warning role="alert" hidden></div>
                      <?php endif; ?>
                      <?php if ($key === 'durasiLuring'): ?>
                        <div class="weight-summary is-invalid session-criteria-warning" data-duration-warning role="alert" hidden>Peringatan: Wajib mengisi minimal salah satu antara Durasi daring (online) atau Durasi luring (offline) pada sesi ini.</div>
                      <?php endif; ?>
                      <?php if ($key === 'pengalaman'): ?>
                        <div class="weight-summary is-invalid session-criteria-warning" data-learning-warning role="alert" hidden></div>
                      <?php endif; ?>
                      <?php if ($key === 'bentukPenilaian'): ?>
                        <div class="weight-summary is-invalid session-criteria-warning" data-criteria-warning role="alert" hidden>Peringatan: Wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas pada sesi ini.</div>
                      <?php endif; ?>
                    <?php endforeach; ?>
                    </div></div>
                  </details>
                <?php endforeach; ?>
              </div>
              <template data-row-template="<?= e($sessionTarget) ?>">
                <details class="content-entry session-entry" open>
                  <summary><strong>Sesi __ROW__</strong><span>Sesi baru</span></summary>
                  <div class="session-card"><div class="session-fields">
                  <?php foreach ($sessionFields as $key => $label):
                    $isReqSessionField = in_array($key, $sessionRequiredFields, true) && $key !== 'bobot';
                    ?>
                    <?php if (isset($sessionFieldGroups[$key])): ?><h3 class="session-fields-heading"><?= e($sessionFieldGroups[$key]) ?></h3><?php endif; ?>
                    <label class="field-wrap session-field session-field-<?= e($key) ?>">
                      <span class="label"><?= field_label_html($label, in_array($key, $sessionRequiredFields, true), in_array($key, $sessionOptionalFields, true)) ?></span>
                      <?php if (isset($sessionFieldHints[$key])): ?><small class="muted"><?= e($sessionFieldHints[$key]) ?></small><?php endif; ?>
                      <?php if (in_array($key, ['bobotKriteriaUnjukKerja', 'bobotKriteriaTugas'], true)): ?>
                        <input class="field session-weight-input" type="number" min="0" step="0.01" name="content[rincianSesi][__INDEX__][<?= e($key) ?>]">
                      <?php elseif ($key === 'bobot'): ?>
                        <input class="field session-weight-total" type="number" min="0" step="0.01" name="content[rincianSesi][__INDEX__][bobot]" readonly>
                      <?php elseif ($key === 'mediaPembelajaran'): ?>
                        <textarea class="field" rows="2" name="content[rincianSesi][__INDEX__][mediaPembelajaran]"><?= e($content['mediaPembelajaran'] ?? '') ?></textarea>
                      <?php elseif ($key === 'sumberBelajar'): ?>
                        <textarea class="field" rows="2" name="content[rincianSesi][__INDEX__][sumberBelajar]"><?= e($content['sumberBelajar'] ?? '') ?></textarea>
                      <?php else: ?>
                        <textarea class="field" rows="<?= $key === 'minggu' ? 1 : 2 ?>" name="content[rincianSesi][__INDEX__][<?= e($key) ?>]"<?= $isReqSessionField ? ' data-session-required="' . e($key) . '" data-field-label="' . e($label) . '"' : '' ?>></textarea>
                      <?php endif; ?>
                    </label>
                    <?php if ($key === 'pustaka'): ?>
                      <div class="weight-summary is-invalid session-criteria-warning" data-pustaka-warning role="alert" hidden></div>
                    <?php endif; ?>
                    <?php if ($key === 'durasiLuring'): ?>
                      <div class="weight-summary is-invalid session-criteria-warning" data-duration-warning role="alert" hidden>Peringatan: Wajib mengisi minimal salah satu antara Durasi daring (online) atau Durasi luring (offline) pada sesi ini.</div>
                    <?php endif; ?>
                    <?php if ($key === 'pengalaman'): ?>
                      <div class="weight-summary is-invalid session-criteria-warning" data-learning-warning role="alert" hidden></div>
                    <?php endif; ?>
                    <?php if ($key === 'bentukPenilaian'): ?>
                      <div class="weight-summary is-invalid session-criteria-warning" data-criteria-warning role="alert" hidden>Peringatan: Wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas pada sesi ini.</div>
                    <?php endif; ?>
                  <?php endforeach; ?>
                  </div></div>
                </details>
              </template>
              <div class="session-actions dynamic-row-actions" data-row-controls="<?= e($sessionTarget) ?>" data-row-label="Sesi">
                <button class="button button-outline add-content-row" type="button" data-add-row="<?= e($sessionTarget) ?>">＋ Tambah sesi</button>
                <?php foreach ($sessions as $index => $_session): ?>
                  <button class="button button-danger" type="button" data-remove-row data-row-target="<?= e($sessionTarget) ?>" data-row-index="<?= $index ?>" aria-label="Hapus sesi <?= $index + 1 ?>">Hapus Sesi <?= $index + 1 ?></button>
                <?php endforeach; ?>
              </div>
              <div class="weight-summary" id="session-total-weight-banner" role="status" aria-live="polite"></div>
            </section>
          </fieldset>
          <div class="form-actions"><?php if (!$lockOwner): ?><button class="button button-primary" name="action" value="save_content">Simpan draft</button><button class="button button-accent" name="action" value="submit_content">Ajukan ke Koops</button><?php endif; ?><a class="button button-outline" href="index.php?page=detail&id=<?= e(rawurlencode($rps['id'])) ?>">Kembali</a></div>
        </form>
        <script src="assets/js/content-editor.js?v=<?= (string) filemtime(__DIR__ . '/assets/js/content-editor.js') ?>" defer></script>
        <?php
        break;

    case 'detail':
        $rps = fetch_rps($id);
        if (!$rps || !can_view_rps($user, $rps)) {
            echo '<section class="card"><h1>Akses ditolak</h1><p>Anda tidak memiliki izin untuk melihat RPS ini.</p></section>';
            break;
        }
        $reviewFormState = [];
        if ($user['role'] === 'koops' && $rps['status'] === 'submitted') {
            $reviewFormState = $_SESSION['review_form'][$rps['id']] ?? [];
            unset($_SESSION['review_form'][$rps['id']]);
        }
        $reviewFormChecklist = is_array($reviewFormState['checklist'] ?? null)
            ? $reviewFormState['checklist']
            : [];
        $reviewFormNotes = is_array($reviewFormState['notes'] ?? null)
            ? array_values($reviewFormState['notes'])
            : [];
        if (!$reviewFormNotes) {
            $reviewFormNotes = [''];
        }
        $teamMap = user_names($rps['assignedTo']);
        $teamNames = array_values(array_filter(array_map(static fn($uid) => $teamMap[$uid] ?? null, $rps['assignedTo'])));
        ?>
        <div class="page-heading detail-heading"><div><h1><?= e($rps['identitas']['namaMK'] ?? '-') ?></h1><p class="muted"><?= e($rps['kode_dokumen']) ?> · <?php render_status($rps['status']); ?></p><?php render_last_edit($rps['lastEdit'] ?? null); ?></div><div class="form-actions">
          <?php if ($user['role'] === 'admin'): ?><a class="button button-outline" href="index.php?page=identity&id=<?= e(rawurlencode($rps['id'])) ?>">Ubah identitas & tim</a><?php endif; ?>
          <?php if (can_edit_content($user, $rps)): ?><a class="button button-primary" href="index.php?page=content&id=<?= e(rawurlencode($rps['id'])) ?>">Isi konten RPS</a><?php endif; ?>
          <?php if ($user['role'] === 'dosen' && $rps['status'] !== 'approved'): ?><a class="button button-outline" href="index.php?page=print&amp;id=<?= e(rawurlencode($rps['id'])) ?>">Lihat pratinjau RPS</a><?php else: ?><a class="button button-outline" href="index.php?page=print&amp;id=<?= e(rawurlencode($rps['id'])) ?>">Cetak / PDF</a><?php endif; ?>
        </div></div>
        <?php if ($user['role'] === 'dosen' && $rps['status'] !== 'approved'): ?><div class="notice-banner">Pratinjau dapat dilihat. Tombol cetak atau simpan PDF tersedia setelah RPS disetujui koordinator prodi.</div><?php endif; ?>
        <?php if ($rps['status'] === 'revisi' && !empty($rps['review']['catatan']) && in_array($user['role'], ['dosen', 'koops', 'admin'], true)): ?><section class="alert alert-error"><strong>Catatan revisi dari <?= e($rps['review']['reviewedBy'] ?? 'koordinator prodi') ?></strong><?php foreach ($rps['review']['catatan'] as $note): ?><p><?php if (trim((string) ($note['bagian'] ?? '')) !== ''): ?><b><?= e($note['bagian']) ?>:</b> <?php endif; ?><?= e($note['teks'] ?? '') ?></p><?php endforeach; ?></section><?php endif; ?>
        <?php render_rps_sections($rps, $teamNames); ?>
        <?php render_rps_history($rps['editHistory'] ?? []); ?>
        <?php if ($user['role'] === 'koops' && $rps['status'] === 'submitted'):
            $checklist = ['Kelengkapan Identitas Mata Kuliah', 'Kelengkapan CPL & IK-CPL', 'Kelengkapan CPMK & Sub-CPMK', 'Kelengkapan Pokok Bahasan', 'Kelengkapan Rincian Sesi (16 minggu)', 'Kelengkapan Penilaian', 'Kelengkapan Referensi', 'Kesesuaian Format Tabel', 'Kesesuaian Standar PNUP'];
            ?>
          <section class="card review-card"><h2>Review format RPS</h2><form method="post" class="stack-form"><?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?= e($rps['id']) ?>">
            <h3>Checklist standar PNUP</h3><div class="checklist-grid"><?php foreach ($checklist as $index => $label): ?><label class="check-card"><input type="checkbox" name="checklist[]" value="<?= $index ?>"<?= !empty($reviewFormChecklist[(string) $index]) ? ' checked' : '' ?>><span><?= e($label) ?></span></label><?php endforeach; ?></div>
            <div><div class="section-heading"><h3>Pesan revisi</h3></div><p class="muted">Sebutkan bagian yang perlu diperbaiki dalam pesan. Wajib mengisi minimal satu pesan jika meminta revisi.</p>
              <div class="note-list" id="review-note-list">
                <?php foreach ($reviewFormNotes as $index => $noteText): ?>
                <div class="note-row" data-review-note-row>
                  <textarea class="field" rows="2" name="notes[<?= (int) $index ?>][teks]" placeholder="Tulis bagian yang perlu diperbaiki beserta pesan revisi"><?= e(is_scalar($noteText) ? $noteText : '') ?></textarea>
                  <div class="note-row-actions">
                    <button class="button button-danger" type="button" data-remove-review-note aria-label="Hapus catatan revisi">Hapus</button>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
              <template id="review-note-template"><div class="note-row" data-review-note-row>
                <textarea class="field" rows="2" name="notes[__INDEX__][teks]" placeholder="Tulis bagian yang perlu diperbaiki beserta pesan revisi"></textarea>
                <div class="note-row-actions">
                  <button class="button button-danger" type="button" data-remove-review-note aria-label="Hapus catatan revisi">Hapus</button>
                </div>
              </div></template>
              <div class="note-actions" id="review-note-actions"><button class="button button-outline add-content-row" type="button" id="add-review-note">＋ Tambah catatan</button></div>
            </div>
            <?php $reviewSigReadiness = check_rps_signature_readiness($rps); ?>
            <div class="sig-readiness-box">
              <div class="sig-readiness-head">
                <strong>Status Kelengkapan Tanda Tangan Digital Otorisasi</strong>
                <span class="muted">Ketiga tanda tangan wajib tersedia sebelum RPS disetujui.</span>
              </div>
              <div class="sig-readiness-grid">
                <?php foreach ($reviewSigReadiness as $sItem): ?>
                  <div class="sig-readiness-item <?= $sItem['hasSignature'] ? 'is-ready' : 'is-missing' ?>">
                    <div>
                      <small class="muted"><?= e($sItem['roleLabel']) ?></small>
                      <strong><?= e($sItem['name'] !== '' ? $sItem['name'] : '-') ?></strong>
                    </div>
                    <?php if ($sItem['hasSignature']): ?>
                      <span class="sig-pill is-ready">✓ TTD Siap</span>
                    <?php else: ?>
                      <span class="sig-pill is-missing">✕ TTD Belum Diunggah</span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
              <?php if (!$reviewSigReadiness['ketuaProdi']['hasSignature'] && signature_photo_url($user) === null): ?>
                <p class="sig-readiness-action">Tanda tangan digital Anda (Ketua Program Studi) belum terunggah. <a href="index.php?page=profile">Unggah di menu Profil →</a></p>
              <?php endif; ?>
            </div>
            <div class="form-actions"><button class="button button-success" name="decision" value="approved">Setujui RPS</button><button class="button button-danger" name="decision" value="revisi">Minta revisi</button></div>
          </form></section>
          <script src="assets/js/review-notes.js?v=<?= (string) filemtime(__DIR__ . '/assets/js/review-notes.js') ?>" defer></script>
        <?php endif; ?>
        <?php if (!empty($rps['review']['history'])): ?><section class="card"><h2>Riwayat review</h2><?php foreach ($rps['review']['history'] as $review): ?><div class="history-item"><strong><?= e(format_date($review['tanggal'] ?? '')) ?> · <?= e($review['reviewer'] ?? '') ?> · <?= ($review['aksi'] ?? '') === 'approved' ? 'Disetujui' : 'Revisi' ?></strong><?php foreach (($review['catatan'] ?? []) as $note): ?><p class="muted"><?php if (trim((string) ($note['bagian'] ?? '')) !== ''): ?><b><?= e($note['bagian']) ?>:</b> <?php endif; ?><?= e($note['teks'] ?? '') ?></p><?php endforeach; ?></div><?php endforeach; ?></section><?php endif; ?>
        <?php
        break;

    case 'users':
        $users = all_users();
        ?>
        <div class="page-heading"><h1>Kelola user</h1></div>
        <p class="muted required-legend"><span class="required-mark" aria-hidden="true">*</span> Menandakan kolom wajib diisi.</p>
        <form method="post" class="card user-create-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_user">
          <label class="field-wrap"><span class="label"><?= field_label_html('Nama lengkap', true) ?></span><input class="field" name="nama" required></label>
          <label class="field-wrap"><span class="label"><?= field_label_html('Username', true) ?></span><input class="field" name="username" required></label>
          <label class="field-wrap"><span class="label"><?= field_label_html('Password (min. 8 karakter)', true) ?></span><input class="field" type="password" name="password" minlength="8" required></label>
          <label class="field-wrap"><span class="label"><?= field_label_html('Role', true) ?></span><select class="field" name="role"><option value="dosen">Dosen Pengampu</option><option value="koops">Koordinator Prodi</option><option value="admin">Admin</option></select></label>
          <button class="button button-primary">Tambah user</button>
        </form>
        <div class="card table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th></th></tr></thead><tbody><?php foreach ($users as $target): ?><tr><td class="strong"><?= e($target['nama']) ?></td><td><?= e($target['username']) ?></td><td><?= e(role_label($target['role'])) ?></td><td class="actions-cell">
    <div class="user-actions">
                <details class="user-edit">
                    <summary class="button button-outline user-edit-toggle" aria-label="Ubah nama dan username <?= e($target['nama']) ?>" title="Ubah nama dan username">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"></path></svg>
                    </summary>
                    <form method="post" class="user-edit-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_user_identity">
                        <input type="hidden" name="user_id" value="<?= e($target['id']) ?>">
                        <label class="field-wrap">
                            <span class="label"><?= field_label_html('Nama lengkap', true) ?></span>
                            <input class="field" name="nama" maxlength="180" value="<?= e($target['nama']) ?>" required>
                        </label>
                        <label class="field-wrap">
                            <span class="label"><?= field_label_html('Username', true) ?></span>
                            <input class="field" name="username" maxlength="80" value="<?= e($target['username']) ?>" required>
                        </label>
                        <button type="submit" class="button button-primary user-edit-save">Simpan</button>
                    </form>
                </details>
        <?php if ($target['id'] !== $user['id']): ?>
        <form method="post" class="user-delete-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_user">
            <input type="hidden" name="id" value="<?= e($target['id']) ?>">
            <button type="submit" class="danger-link">Hapus</button>
        </form>

        <form method="post" class="user-reset-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_user_password">
            <input type="hidden" name="user_id" value="<?= e($target['id']) ?>">
            <input
                class="field"
                type="password"
                name="password_baru"
                placeholder="Password baru"
                minlength="8"
                required
            >
            <button type="submit" class="button button-primary user-reset-button">
                Reset Password
            </button>
        </form>

        <form method="post" class="user-role-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_user_role">
            <input type="hidden" name="user_id" value="<?= e($target['id']) ?>">
            <select class="field" name="role" aria-label="Role baru untuk <?= e($target['nama']) ?>">
                <option value="dosen" <?= $target['role'] === 'dosen' ? 'selected' : '' ?>>Dosen Pengampu</option>
                <option value="koops" <?= $target['role'] === 'koops' ? 'selected' : '' ?>>Koordinator Prodi</option>
                <option value="admin" <?= $target['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
            <button type="submit" class="button button-outline user-role-button">Ubah Role</button>
        </form>
<?php endif; ?>
    </div>
</td></tr><?php endforeach; ?></tbody></table></div>
        <?php
        break;

    case 'profile':
        ?>
        <div class="page-heading"><h1>Profil Pengguna</h1></div>
        <?php
        $profilePhoto = profile_photo_url($user);
        $signaturePhoto = signature_photo_url($user);
        ?>
        <div class="stack-form">
            <section class="card profile-card">
                <div class="profile-avatar"><?php if ($profilePhoto !== null): ?><img src="<?= e($profilePhoto) ?>" alt="Foto profil <?= e($user['nama']) ?>"><?php else: ?><span>Foto profil belum diunggah</span><?php endif; ?></div>
                <div class="profile-details">
                    <p class="eyebrow">Nama lengkap</p><h2><?= e($user['nama']) ?></h2>
                    <p class="eyebrow">Username</p><p><?= e($user['username']) ?></p>
                    <p class="eyebrow">Role akses</p><span class="status-badge"><?= e(role_label($user['role'])) ?></span>
                    <form method="post" enctype="multipart/form-data" class="profile-upload-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="upload_profile_photo">
                        <label class="field-wrap">
                            <span class="label">Foto profil</span>
                            <input class="field" type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" required>
                        </label>
                        <p class="muted">Format JPG, PNG, atau WebP. Ukuran maksimal 2 MB.</p>
                        <button type="submit" class="button button-primary">Unggah foto</button>
                    </form>
                    <?php if ($profilePhoto !== null): ?>
                    <form method="post" style="margin-top:10px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_profile_photo">
                        <button type="submit" class="button button-danger">Hapus foto</button>
                    </form>
                    <?php endif; ?>
                </div>
            </section>

            <?php if (in_array($user['role'], ['dosen', 'koops'], true)): ?>
            <section class="card" data-signature-wrap>
                <div class="section-heading">
                    <div>
                        <p class="eyebrow" style="margin-top:0;">Otorisasi Dokumen RPS</p>
                        <h2 style="margin:0 0 4px;">Tanda Tangan Digital (Otomatis Transparan)</h2>
                        <p class="muted" style="margin:0;">Unggah satu kali. Background putih pada foto kertas (JPG/PNG) otomatis dihapus menjadi transparan dan dipanggil otomatis sesuai nama profil Anda pada bagian Otorisasi RPS.</p>
                    </div>
                </div>
                <div class="signature-preview-box">
                    <img src="<?= e($signaturePhoto ?? '') ?>" alt="Tanda tangan digital <?= e($user['nama']) ?>" data-signature-preview<?= $signaturePhoto === null ? ' hidden' : '' ?>>
                    <span class="muted" data-signature-empty<?= $signaturePhoto !== null ? ' hidden' : '' ?>>Belum ada tanda tangan digital yang disimpan</span>
                </div>
                <form method="post" enctype="multipart/form-data" class="profile-upload-form" style="margin-top:16px; padding-top:16px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_signature_photo">
                    <input type="hidden" name="signature_transparent_data" data-signature-data>
                    <label class="field-wrap">
                        <span class="label">Pilih file tanda tangan (PNG / JPG / JPEG)</span>
                        <input class="field" type="file" name="signature_photo" accept="image/png,image/jpeg,image/webp" data-signature-input required>
                    </label>
                    <p class="muted">Latar putih kertas otomatis dibersihkan menjadi PNG transparan.</p>
                    <button type="submit" class="button button-primary">Simpan TTD</button>
                </form>
                <?php if ($signaturePhoto !== null): ?>
                <form method="post" style="margin-top:10px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_signature_photo">
                    <button type="submit" class="button button-danger">Hapus TTD</button>
                </form>
                <?php endif; ?>
            </section>
            <script src="assets/js/signature-upload.js?v=<?= (string) filemtime(__DIR__ . '/assets/js/signature-upload.js') ?>" defer></script>
            <?php endif; ?>
        </div>
        <?php
        break;

    case 'stats':
        $users = all_users('dosen');
        $rows = list_rps();
        $statuses = ['draft', 'submitted', 'approved', 'revisi'];
        $groups = [];
        foreach ($users as $lecturer) {
            $mine = array_values(array_filter($rows, static fn($r) => in_array($lecturer['id'], $r['assignedTo'], true)));
            $groups[] = ['label' => $lecturer['nama'], 'items' => $mine];
        }
        $semesters = [];
        foreach ($rows as $row) $semesters[(string) ($row['identitas']['semester'] ?? '')][] = $row;
        ksort($semesters, SORT_NUMERIC);
        foreach ($semesters as $semester => $items) $groups[] = ['label' => 'Semester ' . $semester, 'items' => $items];
        ?>
        <div class="page-heading"><h1>Statistik RPS</h1></div>
        <?php foreach (['Per dosen' => array_slice($groups, 0, count($users)), 'Per semester' => array_slice($groups, count($users))] as $title => $group): ?>
          <section class="card table-wrap stats-table"><h2><?= e($title) ?></h2><table><thead><tr><th><?= $title === 'Per dosen' ? 'Dosen' : 'Semester' ?></th><th>Total</th><?php foreach ($statuses as $status): [$label] = status_meta($status); ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
            <?php foreach ($group as $item): ?><tr><td class="strong"><?= e($item['label']) ?></td><td><?= count($item['items']) ?></td><?php foreach ($statuses as $status): ?><td><?= count(array_filter($item['items'], static fn($r) => $r['status'] === $status)) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
          </tbody></table></section>
        <?php endforeach; ?>
        <?php
        break;

    case 'unauthorized':
        ?><section class="card simple-page"><h1>Akses ditolak</h1><p class="muted">Role Anda tidak punya izin membuka halaman ini.</p><a class="text-link" href="index.php?page=dashboard">Kembali ke beranda</a></section><?php
        break;

    default:
        http_response_code(404);
        ?><section class="card simple-page"><h1>Halaman tidak ditemukan</h1><p class="muted">Alamat yang Anda buka tidak ada.</p><a class="text-link" href="index.php?page=dashboard">Kembali ke beranda</a></section><?php
}

render_footer();
