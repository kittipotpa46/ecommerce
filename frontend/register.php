<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (is_logged_in()) redirect(role_home(current_user()['role']));

$errors = []; $old = ['full_name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = ['full_name' => trim($_POST['full_name'] ?? ''), 'email' => strtolower(trim($_POST['email'] ?? '')), 'phone' => trim($_POST['phone'] ?? '')];
    $pass = $_POST['password'] ?? ''; $pass2 = $_POST['password2'] ?? '';

    if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 150) $errors[] = 'กรุณากรอกชื่อ-นามสกุล (2–150 ตัวอักษร)';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    if ($old['phone'] !== '' && !preg_match('/^[0-9\-]{9,15}$/', $old['phone'])) $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
    if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) $errors[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัว และมีทั้งตัวอักษรและตัวเลข';
    if ($pass !== $pass2) $errors[] = 'การยืนยันรหัสผ่านไม่ตรงกัน';

    if (!$errors) {
        $pdo = db();
        $chk = $pdo->prepare("SELECT 1 FROM users WHERE email = ?"); $chk->execute([$old['email']]);
        if ($chk->fetch()) {
            $errors[] = 'อีเมลนี้ถูกใช้งานแล้ว';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO users (role, full_name, email, phone, password_hash) VALUES ('customer', ?, ?, ?, ?)")
                    ->execute([$old['full_name'], $old['email'], $old['phone'] ?: null, password_hash($pass, PASSWORD_DEFAULT)]);
                $uid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO carts (user_id) VALUES (?)")->execute([$uid]);
                $pdo->commit();
                login_user(['id' => $uid]);
                flash('success', 'สมัครสมาชิกสำเร็จ ยินดีต้อนรับครับ');
                redirect('frontend/index.php');
            } catch (Throwable $ex) {
                $pdo->rollBack();
                $errors[] = APP_DEBUG ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่';
            }
        }
    }
}
$pageTitle = 'สมัครสมาชิก';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container"><div class="card auth-card">
  <div class="auth-head"><i class="fa-solid fa-user-plus fa-2x mb-2"></i><h4 class="mb-0">สมัครสมาชิก</h4></div>
  <div class="card-body p-4">
    <?php if ($errors): ?><div class="alert alert-danger mb-3"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" data-once><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">ชื่อ-นามสกุล</label><input name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required></div>
      <div class="mb-3"><label class="form-label">อีเมล</label><input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required></div>
      <div class="mb-3"><label class="form-label">เบอร์โทร (ไม่บังคับ)</label><input name="phone" class="form-control" value="<?= e($old['phone']) ?>"></div>
      <div class="mb-3"><label class="form-label">รหัสผ่าน</label><input type="password" name="password" class="form-control" required minlength="8"><div class="form-text">อย่างน้อย 8 ตัว มีตัวอักษรและตัวเลข</div></div>
      <div class="mb-3"><label class="form-label">ยืนยันรหัสผ่าน</label><input type="password" name="password2" class="form-control" required></div>
      <button class="btn btn-primary w-100" type="submit">สมัครสมาชิก</button>
    </form>
    <div class="text-center mt-3 small">มีบัญชีแล้ว? <a href="<?= url('frontend/login.php') ?>">เข้าสู่ระบบ</a></div>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
