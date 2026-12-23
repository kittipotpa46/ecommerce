<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$errors = ['profile' => [], 'password' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name = trim($_POST['full_name'] ?? ''); $phone = trim($_POST['phone'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) $errors['profile'][] = 'กรุณากรอกชื่อ-นามสกุล (2–150 ตัวอักษร)';
        if ($phone !== '' && !preg_match('/^[0-9\-]{9,15}$/', $phone)) $errors['profile'][] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
        $newAvatar = null;
        if (!$errors['profile']) {
            try { $newAvatar = save_image($_FILES['avatar'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'avatars'); }
            catch (RuntimeException $ex) { $errors['profile'][] = $ex->getMessage(); }
        }
        if (!$errors['profile']) {
            db()->prepare("UPDATE users SET full_name=?, phone=?, avatar=COALESCE(?, avatar) WHERE id=?")
                ->execute([$name, $phone ?: null, $newAvatar, $user['id']]);
            if ($newAvatar && $user['avatar'] && is_file(UPLOAD_PATH . '/' . $user['avatar'])) @unlink(UPLOAD_PATH . '/' . $user['avatar']);
            flash('success', 'บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว');
            redirect('frontend/account.php');
        }
    }

    if ($action === 'password') {
        $cur = $_POST['current_password'] ?? ''; $new = $_POST['new_password'] ?? ''; $new2 = $_POST['new_password2'] ?? '';
        $hash = db()->prepare("SELECT password_hash FROM users WHERE id=?"); $hash->execute([$user['id']]);
        if (!password_verify($cur, (string)$hash->fetchColumn())) $errors['password'][] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) $errors['password'][] = 'รหัสผ่านใหม่ต้องยาวอย่างน้อย 8 ตัว และมีทั้งตัวอักษรและตัวเลข';
        if ($new !== $new2) $errors['password'][] = 'การยืนยันรหัสผ่านใหม่ไม่ตรงกัน';
        if (!$errors['password']) {
            db()->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว');
            redirect('frontend/account.php');
        }
    }
}
$pageTitle = 'ข้อมูลส่วนตัว'; $accountPage = 'account';
require __DIR__ . '/../includes/frontend_header.php';
$avatar = $user['avatar'] ? url('assets/uploads/' . $user['avatar']) : null;
?>
<div class="container py-4"><div class="row g-4">
  <div class="col-lg-3"><?php require __DIR__ . '/../includes/account_nav.php'; ?></div>
  <div class="col-lg-9">
    <div class="card shadow-sm mb-4"><div class="card-header bg-white fw-bold">ข้อมูลส่วนตัว</div><div class="card-body">
      <?php if ($errors['profile']): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors['profile'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data" data-once><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="d-flex align-items-center mb-3">
          <?php if ($avatar): ?><img src="<?= e($avatar) ?>" class="rounded-circle border me-3" width="80" height="80" style="object-fit:cover" alt="avatar" id="avatarPreview">
          <?php else: ?><img src="" class="rounded-circle border me-3 d-none" width="80" height="80" style="object-fit:cover" id="avatarPreview" alt="avatar"><div class="rounded-circle bg-secondary-subtle text-secondary d-flex align-items-center justify-content-center me-3" style="width:80px;height:80px" id="avatarPlaceholder"><i class="fa-solid fa-user fa-2x"></i></div><?php endif; ?>
          <div><label class="form-label mb-1">รูปโปรไฟล์</label><input type="file" name="avatar" id="avatarInput" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG / PNG / WEBP ไม่เกิน 2MB</div></div>
        </div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">ชื่อ-นามสกุล</label><input name="full_name" class="form-control" value="<?= e($_POST['full_name'] ?? $user['full_name']) ?>" required></div>
          <div class="col-md-6"><label class="form-label">เบอร์โทร</label><input name="phone" class="form-control" value="<?= e($_POST['phone'] ?? $user['phone']) ?>"></div>
          <div class="col-12"><label class="form-label">อีเมล</label><input class="form-control" value="<?= e($user['email']) ?>" disabled><div class="form-text">อีเมลใช้เป็นบัญชีเข้าสู่ระบบ จึงไม่สามารถแก้ไขได้</div></div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">บันทึกข้อมูล</button>
      </form>
    </div></div>

    <div class="card shadow-sm"><div class="card-header bg-white fw-bold">เปลี่ยนรหัสผ่าน</div><div class="card-body">
      <?php if ($errors['password']): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors['password'] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" data-once><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label">รหัสผ่านปัจจุบัน</label><input type="password" name="current_password" class="form-control" required></div>
          <div class="col-md-4"><label class="form-label">รหัสผ่านใหม่</label><input type="password" name="new_password" class="form-control" minlength="8" required></div>
          <div class="col-md-4"><label class="form-label">ยืนยันรหัสผ่านใหม่</label><input type="password" name="new_password2" class="form-control" required></div>
        </div>
        <button class="btn btn-outline-primary mt-3" type="submit">เปลี่ยนรหัสผ่าน</button>
      </form>
    </div></div>
  </div>
</div></div>
<script>
document.getElementById('avatarInput').addEventListener('change', function () {
  const f = this.files[0]; if (!f) return;
  if (f.size > 2 * 1024 * 1024) { alert('ไฟล์ใหญ่เกิน 2MB'); this.value = ''; return; }
  const p = document.getElementById('avatarPreview'); p.src = URL.createObjectURL(f); p.classList.remove('d-none');
  const ph = document.getElementById('avatarPlaceholder'); if (ph) ph.remove();
});
</script>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
