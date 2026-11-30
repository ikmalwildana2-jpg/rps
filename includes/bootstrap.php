<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_start();
}

date_default_timezone_set('Asia/Makassar');

function db(): PDO
{
    static $pdo = null;
    static $historyTableReady = false;
    static $profilePhotoColumnReady = false;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (!$historyTableReady) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS rps_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rps_id VARCHAR(40) NOT NULL,
    user_id VARCHAR(40) NULL,
    actor_name VARCHAR(180) NOT NULL,
    action VARCHAR(180) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_rps_history_latest (rps_id, created_at, id),
    CONSTRAINT fk_rps_history_rps
        FOREIGN KEY (rps_id) REFERENCES rps(id) ON DELETE CASCADE,
    CONSTRAINT fk_rps_history_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        $historyTableReady = true;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS rps_examples (
    id VARCHAR(40) NOT NULL,
    title VARCHAR(180) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    uploaded_by VARCHAR(40) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_rps_examples_latest (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    if (!$profilePhotoColumnReady) {
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo'")->fetch()) {
            $pdo->exec('ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL');
        }
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'signature_photo'")->fetch()) {
            $pdo->exec('ALTER TABLE users ADD COLUMN signature_photo VARCHAR(255) NULL');
        }
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'must_change_password'")->fetch()) {
            $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
        }

        $profilePhotoColumnReady = true;
    }
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_data(?string $value): array
{
    if (!$value) {
        return [];
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
}

function json_store(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function today(): string
{
    return date('Y-m-d');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $given = $_POST['csrf'] ?? '';
    if (!is_string($given) || !hash_equals(csrf_token(), $given)) {
        http_response_code(419);
        exit('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
    }
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($value) ? $value : null;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, nama, username, role, profile_photo, signature_photo FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('index.php?page=login');
    }
    return $user;
}

function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        redirect('index.php?page=unauthorized');
    }
    return $user;
}

function role_label(string $role): string
{
    return ['admin' => 'Admin', 'dosen' => 'Dosen Pengampu', 'koops' => 'Koordinator Prodi'][$role] ?? $role;
}

function status_meta(string $status): array
{
    return [
        'draft' => ['Draft', '#6B7280'],
        'submitted' => ['Menunggu review', '#0072CE'],
        'approved' => ['Disetujui', '#047857'],
        'revisi' => ['Revisi', '#C62828'],
    ][$status] ?? ['Tidak diketahui', '#6B7280'];
}

function format_date(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $time = strtotime($value);
    return $time ? date('j M Y', $time) : '-';
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $time = strtotime($value);
    return $time ? date('j M Y, H:i', $time) : '-';
}

function record_rps_history(string $rpsId, array $user, string $action): void
{
    $stmt = db()->prepare('INSERT INTO rps_history (rps_id, user_id, actor_name, action, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$rpsId, $user['id'], $user['nama'], $action, date('Y-m-d H:i:s')]);
}

function rps_history(string $rpsId, int $limit = 20): array
{
    $stmt = db()->prepare('SELECT actor_name, action, created_at FROM rps_history WHERE rps_id = ? ORDER BY created_at DESC, id DESC LIMIT ?');
    $stmt->bindValue(1, $rpsId, PDO::PARAM_STR);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function generate_document_code(int $n): string
{
    return '426P21109' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
}

function new_id(string $prefix): string
{
    return $prefix . bin2hex(random_bytes(8));
}


function fetch_rps(string $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM rps WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['identitas'] = json_data($row['identitas_json']);
    $row['otorisasi'] = json_data($row['otorisasi_json']);
    $row['konten'] = json_data($row['konten_json']);
    $row['review'] = json_data($row['review_json']);
    $stmt = db()->prepare('SELECT user_id FROM rps_assignments WHERE rps_id = ? ORDER BY user_id');
    $stmt->execute([$id]);
    $row['assignedTo'] = array_column($stmt->fetchAll(), 'user_id');
    $row['editHistory'] = rps_history($id);
    $row['lastEdit'] = $row['editHistory'][0] ?? null;
    return $row;
}

function list_rps(?array $user = null): array
{
    if ($user && $user['role'] === 'dosen') {
        $stmt = db()->prepare('SELECT r.* FROM rps r INNER JOIN rps_assignments a ON a.rps_id = r.id WHERE a.user_id = ? ORDER BY r.updated_at DESC, r.id');
        $stmt->execute([$user['id']]);
        $raw = $stmt->fetchAll();
    } else {
        $raw = db()->query('SELECT * FROM rps ORDER BY updated_at DESC, id')->fetchAll();
    }
    $rows = [];
    foreach ($raw as $row) {
        $row['identitas'] = json_data($row['identitas_json']);
        $row['otorisasi'] = json_data($row['otorisasi_json']);
        $row['konten'] = json_data($row['konten_json']);
        $row['review'] = json_data($row['review_json']);
        $stmt = db()->prepare('SELECT user_id FROM rps_assignments WHERE rps_id = ? ORDER BY user_id');
        $stmt->execute([$row['id']]);
        $row['assignedTo'] = array_column($stmt->fetchAll(), 'user_id');
        $row['lastEdit'] = rps_history($row['id'], 1)[0] ?? null;
        $rows[] = $row;
    }
    return $rows;
}

function can_view_rps(array $user, array $rps): bool
{
    return $user['role'] !== 'dosen' || in_array($user['id'], $rps['assignedTo'], true);
}

function can_edit_content(array $user, array $rps): bool
{
    return $user['role'] === 'dosen'
        && in_array($user['id'], $rps['assignedTo'], true)
        && in_array($rps['status'], ['draft', 'revisi'], true);
}

function notify_users(array $userIds, string $message, string $link): void
{
    $userIds = array_values(array_unique(array_filter($userIds, 'is_string')));
    if (!$userIds) {
        return;
    }
    $insert = db()->prepare('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)');
    foreach ($userIds as $userId) {
        $insert->execute([$userId, $message, $link]);
    }
}

function all_users(?string $role = null): array
{
    if ($role !== null) {
        $stmt = db()->prepare('SELECT id, nama, username, role, signature_photo FROM users WHERE role = ? ORDER BY nama');
        $stmt->execute([$role]);
        return $stmt->fetchAll();
    }
    return db()->query('SELECT id, nama, username, role, signature_photo FROM users ORDER BY nama')->fetchAll();
}

function user_names(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id, nama FROM users WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['id']] = $row['nama'];
    }
    return $map;
}

function notify_count(string $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function notifications_for(string $userId): array
{
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 30');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function rps_examples(): array
{
    return db()->query(
        'SELECT id, title, original_name, stored_path, uploaded_by, created_at
         FROM rps_examples
         ORDER BY created_at DESC, id DESC
         LIMIT 20'
    )->fetchAll();
}


function valid_signature_path(?string $path): ?string
{
    if (!is_string($path) || !preg_match('/\Apublic\/signatures\/[a-f0-9]{32}\.png\z/', $path)) {
        return null;
    }
    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (!is_file($fullPath)) {
        return null;
    }
    return $path . '?v=' . (string) filemtime($fullPath);
}

function signature_photo_url(array $user): ?string
{
    return valid_signature_path($user['signature_photo'] ?? null);
}

function normalize_person_name(string $name): string
{
    $lower = mb_strtolower(trim($name), 'UTF-8');
    return (string) preg_replace('/[^a-z0-9]+/u', '', $lower);
}

function base_person_name(string $name): string
{
    $parts = explode(',', trim($name), 2);
    $base = trim($parts[0] ?? $name);
    $base = (string) preg_replace('/\b(?:dr|ir|prof|hj|h)\.?\s*/iu', '', $base);
    return normalize_person_name($base);
}

function find_user_by_name(string $targetName): ?array
{
    $normTarget = normalize_person_name($targetName);
    $baseTarget = base_person_name($targetName);
    if ($normTarget === '') {
        return null;
    }
    $users = all_users();
    // 1. Exact normalized match against user name
    foreach ($users as $u) {
        if ($normTarget !== '' && normalize_person_name((string) $u['nama']) === $normTarget) {
            return $u;
        }
    }
    // 2. Base name match (ignoring academic title punctuation differences)
    foreach ($users as $u) {
        if ($baseTarget !== '' && base_person_name((string) $u['nama']) === $baseTarget) {
            return $u;
        }
    }
    return null;
}

function find_user_signature_by_name(string $targetName): ?string
{
    $matched = find_user_by_name($targetName);
    if ($matched && !empty($matched['signature_photo'])) {
        return (string) $matched['signature_photo'];
    }
    return null;
}

function check_rps_signature_readiness(array $rps): array
{
    $auth = is_array($rps['otorisasi'] ?? null) ? $rps['otorisasi'] : [];
    $roles = [
        'dosenPengembang' => 'Dosen Pengembang RPS',
        'penjaminanMutu' => 'Penjaminan Mutu (P2AI)',
        'ketuaProdi' => 'Ketua Program Studi (Koops)',
    ];
    $status = [];
    foreach ($roles as $key => $label) {
        $name = trim((string) ($auth[$key] ?? ''));
        $matchedUser = $name !== '' ? find_user_by_name($name) : null;
        $sigPath = ($matchedUser && !empty($matchedUser['signature_photo']))
            ? valid_signature_path((string) $matchedUser['signature_photo'])
            : null;
        $status[$key] = [
            'roleLabel' => $label,
            'name' => $name,
            'user' => $matchedUser,
            'hasSignature' => $sigPath !== null,
            'signatureUrl' => $sigPath,
        ];
    }
    return $status;
}

function resolve_rps_signatures(array $rps): array
{
    $status = (string) ($rps['status'] ?? 'draft');
    $auth = is_array($rps['otorisasi'] ?? null) ? $rps['otorisasi'] : [];

    $result = [
        'penjaminanMutu' => null,
        'dosenPengembang' => null,
        'ketuaProdi' => null,
    ];

    // Status draft or revisi: signatures are not yet stamped on the official sheet
    if (!in_array($status, ['submitted', 'approved'], true)) {
        return $result;
    }

    // 1. Penjaminan Mutu & Dosen Pengembang signatures appear automatically once submitted to Koops (submitted OR approved)
    $pmPath = find_user_signature_by_name((string) ($auth['penjaminanMutu'] ?? ''));
    $result['penjaminanMutu'] = is_string($pmPath) ? valid_signature_path($pmPath) : null;

    $dpPath = find_user_signature_by_name((string) ($auth['dosenPengembang'] ?? ''));
    $result['dosenPengembang'] = is_string($dpPath) ? valid_signature_path($dpPath) : null;

    // 2. Ketua Prodi (Koops) signature appears automatically once Koops approves (approved)
    if ($status === 'approved') {
        $kpPath = find_user_signature_by_name((string) ($auth['ketuaProdi'] ?? ''));
        $result['ketuaProdi'] = is_string($kpPath) ? valid_signature_path($kpPath) : null;
    }

    return $result;
}

function save_transparent_signature_file(?array $upload, string $transparentDataUrl = ''): ?string
{
    $sigDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'signatures';
    if (!is_dir($sigDir) && !mkdir($sigDir, 0755, true) && !is_dir($sigDir)) {
        return null;
    }

    $filename = bin2hex(random_bytes(16)) . '.png';
    $relativePath = 'public/signatures/' . $filename;
    $destination = $sigDir . DIRECTORY_SEPARATOR . $filename;

    // 1. If client-side HTML5 Canvas already produced a transparent PNG data URL, validate & save it
    if (preg_match('/\Adata:image\/png;base64,([A-Za-z0-9+\/=]+)\z/', trim($transparentDataUrl), $matches)) {
        $decoded = base64_decode($matches[1], true);
        if ($decoded !== false && strlen($decoded) > 64 && strlen($decoded) <= 3 * 1024 * 1024) {
            if (substr($decoded, 0, 8) === "\x89PNG\r\n\x1a\n") {
                if (file_put_contents($destination, $decoded) !== false) {
                    return $relativePath;
                }
            }
        }
    }

    // 2. Fallback: Server-side processing from uploaded file
    if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmpPath = $upload['tmp_name'] ?? '';
    $fileSize = $upload['size'] ?? 0;
    if (!is_string($tmpPath) || !is_uploaded_file($tmpPath) || !is_int($fileSize) || $fileSize < 1 || $fileSize > 2 * 1024 * 1024) {
        return null;
    }
    $imageInfo = @getimagesize($tmpPath);
    if ($imageInfo === false) {
        return null;
    }
    $mime = $imageInfo['mime'] ?? '';
    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
        return null;
    }

    // If GD is available, strip white background on the server too
    if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default => false,
        };
        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $out = imagecreatetruecolor($w, $h);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            $trans = imagecolorallocatealpha($out, 255, 255, 255, 127);
            imagefilledrectangle($out, 0, 0, $w, $h, $trans);

            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $rgba = imagecolorat($src, $x, $y);
                    $a = ($rgba >> 24) & 0x7F;
                    if ($a >= 120) {
                        continue;
                    }
                    $r = ($rgba >> 16) & 0xFF;
                    $g = ($rgba >> 8) & 0xFF;
                    $b = $rgba & 0xFF;
                    $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                    if ($lum >= 215) {
                        continue;
                    } elseif ($lum > 165) {
                        $ratio = (215.0 - $lum) / (215.0 - 165.0);
                        $newAlpha = (int) round(127 - ((127 - $a) * $ratio));
                        $newAlpha = max(0, min(127, $newAlpha));
                        $col = imagecolorallocatealpha($out, $r, $g, $b, $newAlpha);
                        imagesetpixel($out, $x, $y, $col);
                    } else {
                        $dr = max(0, (int) round($r * 0.75));
                        $dg = max(0, (int) round($g * 0.75));
                        $db = max(0, (int) round($b * 0.85));
                        $col = imagecolorallocatealpha($out, $dr, $dg, $db, $a);
                        imagesetpixel($out, $x, $y, $col);
                    }
                }
            }
            $ok = imagepng($out, $destination, 9);
            imagedestroy($src);
            imagedestroy($out);
            if ($ok) {
                return $relativePath;
            }
        }
    }

    if (move_uploaded_file($tmpPath, $destination)) {
        return $relativePath;
    }
    return null;
}
