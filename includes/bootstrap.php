<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------- Helpers ---------- */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function redirect(string $path) { header('Location: ' . url($path)); exit; }
function money($n): string { return '฿' . number_format((float)$n, 2); }

/* ---------- Flash messages ---------- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg]; }
function get_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'; }
function csrf_verify(): void {
    $t = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        exit('Session หมดอายุหรือคำขอไม่ถูกต้อง (CSRF) กรุณารีเฟรชหน้าแล้วลองใหม่');
    }
}

/* ---------- Auth & Roles ---------- */
const STAFF_ROLES = ['super_admin', 'admin', 'staff'];

function current_user(): ?array {
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare("SELECT id, role, full_name, email, phone, avatar, status FROM users WHERE id = ?");
            $st->execute([$_SESSION['user_id']]);
            $u = $st->fetch();
            if ($u && $u['status'] === 'active') $user = $u;
            else unset($_SESSION['user_id']);          // บัญชีถูกระงับ/ลบ → หลุดจากระบบ
        }
    }
    return $user;
}
function is_logged_in(): bool { return current_user() !== null; }
function has_role(string ...$roles): bool { $u = current_user(); return $u && in_array($u['role'], $roles, true); }
function role_home(string $role): string { return in_array($role, STAFF_ROLES, true) ? 'admin/index.php' : 'frontend/index.php'; }

function login_user(array $u): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
}
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
function require_login(): array {
    $u = current_user();
    if (!$u) { flash('warning', 'กรุณาเข้าสู่ระบบก่อน'); redirect('frontend/login.php'); }
    return $u;
}
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('<h3 style="font-family:sans-serif;padding:2rem">403 — คุณไม่มีสิทธิ์เข้าถึงหน้านี้</h3>');
    }
    return $u;
}

/* ---------- Upload (ตรวจประเภทจริงของไฟล์ + ขนาด) ---------- */
function save_image(array $file, string $subdir): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > MAX_UPLOAD_BYTES) throw new RuntimeException('ไฟล์ใหญ่เกิน 2MB หรืออัปโหลดไม่สำเร็จ');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) throw new RuntimeException('รองรับเฉพาะไฟล์ JPG, PNG, WEBP');
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    $dir = UPLOAD_PATH . '/' . $subdir;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ');
    return "$subdir/$name";
}
require_once __DIR__ . '/functions.php';
