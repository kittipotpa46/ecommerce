<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (is_logged_in()) redirect('frontend/account.php');
$done = false; $devLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $st = db()->prepare("SELECT id FROM users WHERE email=? AND status='active'"); $st->execute([$email]);
    if ($uid = $st->fetchColumn()) {
        $token = bin2hex(random_bytes(32));
        // เก็บเฉพาะค่า hash ของ token ในฐานข้อมูล
        db()->prepare("UPDATE users SET reset_token=?, reset_expires=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?")->execute([hash('sha256', $token), $uid]);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $link = $scheme . '://' . $_SERVER['HTTP_HOST'] . url('frontend/reset_password.php') . '?token=' . $token;
        // TODO ตอนขึ้นใช้งานจริง: ส่ง $link ทางอีเมลด้วย SMTP (เช่น PHPMailer)
        if (APP_DEBUG) $devLink = $link;
    }
    $done = true;   // ตอบข้อความเดียวกันเสมอ เพื่อไม่เปิดเผยว่าอีเมลนี้มีในระบบหรือไม่
}
$pageTitle = 'ลืมรหัสผ่าน';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container"><div class="card auth-card">
  <div class="auth-head"><i class="fa-solid fa-key fa-2x mb-2"></i><h4 class="mb-0">ลืมรหัสผ่าน</h4></div>
  <div class="card-body p-4">
  <?php if ($done): ?>
    <div class="alert alert-success">หากอีเมลนี้มีอยู่ในระบบ เราได้สร้างลิงก์สำหรับตั้งรหัสผ่านใหม่แล้ว (ลิงก์มีอายุ 1 ชั่วโมง)</div>
    <?php if ($devLink): ?><div class="alert alert-warning small"><strong>โหมดพัฒนา (XAMPP ไม่มีเซิร์ฟเวอร์อีเมล):</strong> คลิกลิงก์นี้เพื่อทดสอบ<br><a href="<?= e($devLink) ?>" class="text-break"><?= e($devLink) ?></a></div><?php endif; ?>
  <?php else: ?>
    <p class="text-secondary small">กรอกอีเมลที่ใช้สมัคร เพื่อรับลิงก์ตั้งรหัสผ่านใหม่</p>
    <form method="post" data-once><?= csrf_field() ?>
      <div class="mb-3"><input type="email" name="email" class="form-control" placeholder="อีเมล" required autofocus></div>
      <button class="btn btn-primary w-100" type="submit">ขอลิงก์ตั้งรหัสผ่านใหม่</button>
    </form>
  <?php endif; ?>
    <div class="text-center mt-3 small"><a href="<?= url('frontend/login.php') ?>">กลับไปหน้าเข้าสู่ระบบ</a></div>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
