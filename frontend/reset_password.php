<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$hash = hash('sha256', $token);
$st = db()->prepare("SELECT id FROM users WHERE reset_token=? AND reset_expires > NOW() AND status='active'");
$st->execute([$hash]);
$uid = $token !== '' ? $st->fetchColumn() : false;
$errors = [];

if ($uid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $p = $_POST['password'] ?? ''; $p2 = $_POST['password2'] ?? '';
    if (strlen($p) < 8 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) $errors[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัว และมีทั้งตัวอักษรและตัวเลข';
    if ($p !== $p2) $errors[] = 'การยืนยันรหัสผ่านไม่ตรงกัน';
    if (!$errors) {
        db()->prepare("UPDATE users SET password_hash=?, reset_token=NULL, reset_expires=NULL WHERE id=?")->execute([password_hash($p, PASSWORD_DEFAULT), $uid]);
        flash('success', 'ตั้งรหัสผ่านใหม่สำเร็จ กรุณาเข้าสู่ระบบ');
        redirect('frontend/login.php');
    }
}
$pageTitle = 'ตั้งรหัสผ่านใหม่';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container"><div class="card auth-card">
  <div class="auth-head"><i class="fa-solid fa-shield-halved fa-2x mb-2"></i><h4 class="mb-0">ตั้งรหัสผ่านใหม่</h4></div>
  <div class="card-body p-4">
  <?php if (!$uid): ?>
    <div class="alert alert-danger">ลิงก์ไม่ถูกต้องหรือหมดอายุแล้ว</div>
    <a class="btn btn-primary w-100" href="<?= url('frontend/forgot_password.php') ?>">ขอลิงก์ใหม่</a>
  <?php else: ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" data-once><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="mb-3"><label class="form-label">รหัสผ่านใหม่</label><input type="password" name="password" class="form-control" minlength="8" required></div>
      <div class="mb-3"><label class="form-label">ยืนยันรหัสผ่านใหม่</label><input type="password" name="password2" class="form-control" required></div>
      <button class="btn btn-primary w-100" type="submit">บันทึกรหัสผ่านใหม่</button>
    </form>
  <?php endif; ?>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
