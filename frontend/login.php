<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (is_logged_in()) redirect(role_home(current_user()['role']));

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';
    $_SESSION['login_fail'] = $_SESSION['login_fail'] ?? ['n' => 0, 't' => time()];
    if ($_SESSION['login_fail']['n'] >= 5 && time() - $_SESSION['login_fail']['t'] < 300) {
        $error = 'พยายามเข้าสู่ระบบผิดหลายครั้ง กรุณารอ 5 นาทีแล้วลองใหม่';
    } else {
        $st = db()->prepare("SELECT * FROM users WHERE email = ?");
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && password_verify($pass, $u['password_hash'])) {
            if ($u['status'] !== 'active') {
                $error = 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อผู้ดูแลระบบ';
            } else {
                unset($_SESSION['login_fail']);
                login_user($u);
                flash('success', 'ยินดีต้อนรับ ' . $u['full_name']);
                redirect(role_home($u['role']));
            }
        } else {
            $_SESSION['login_fail']['n']++; $_SESSION['login_fail']['t'] = time();
            $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
$pageTitle = 'เข้าสู่ระบบ';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container"><div class="card auth-card">
  <div class="auth-head"><i class="fa-solid fa-lock fa-2x mb-2"></i><h4 class="mb-0">เข้าสู่ระบบ</h4></div>
  <div class="card-body p-4">
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" data-once><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">อีเมล</label><input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" required autofocus></div>
      <div class="mb-1"><label class="form-label">รหัสผ่าน</label><input type="password" name="password" class="form-control" required></div>
      <div class="text-end mb-3 small"><a href="<?= url('frontend/forgot_password.php') ?>">ลืมรหัสผ่าน?</a></div>
      <button class="btn btn-primary w-100" type="submit">เข้าสู่ระบบ</button>
    </form>
    <div class="text-center mt-3 small">ยังไม่มีบัญชี? <a href="<?= url('frontend/register.php') ?>">สมัครสมาชิก</a></div>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
