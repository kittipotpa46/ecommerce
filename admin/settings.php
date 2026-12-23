<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$allowedRoles = ['super_admin']; require_role(...$allowedRoles); $pdo = db(); $errors = [];
$cancelable = ['pending_payment', 'pending_verify', 'paid', 'preparing'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name = trim($_POST['shop_name'] ?? ''); $email = trim($_POST['shop_email'] ?? ''); $phone = trim($_POST['shop_phone'] ?? '');
    if ($name === '' || mb_strlen($name) > 80) $errors[] = 'กรุณากรอกชื่อร้าน (ไม่เกิน 80 ตัวอักษร)';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    $cancel = array_values(array_intersect($cancelable, $_POST['cancel_status'] ?? []));
    if (!$errors) {
        $up = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
        foreach (['shop_name' => $name, 'shop_email' => $email, 'shop_phone' => mb_substr($phone, 0, 30), 'shop_address' => mb_substr(trim($_POST['shop_address'] ?? ''), 0, 255), 'cancel_allowed_status' => implode(',', $cancel)] as $k => $v) $up->execute([$k, $v]);
        flash('success', 'บันทึกการตั้งค่าระบบแล้ว'); redirect('admin/settings.php');
    }
}
$cancelNow = array_map('trim', explode(',', get_setting('cancel_allowed_status', 'pending_payment,pending_verify')));
$pageTitle = 'ตั้งค่าระบบ'; $activeMenu = 'settings';
require __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" class="row g-3" data-once><?= csrf_field() ?>
  <div class="col-lg-7"><div class="card stat-card"><div class="card-header bg-white fw-bold">ข้อมูลร้านค้า</div><div class="card-body row g-3">
    <div class="col-12"><label class="form-label">ชื่อร้าน *</label><input name="shop_name" class="form-control" value="<?= e($_POST['shop_name'] ?? get_setting('shop_name', SITE_NAME)) ?>" required></div>
    <div class="col-md-6"><label class="form-label">เบอร์โทรร้าน</label><input name="shop_phone" class="form-control" value="<?= e($_POST['shop_phone'] ?? get_setting('shop_phone')) ?>"></div>
    <div class="col-md-6"><label class="form-label">อีเมลร้าน</label><input name="shop_email" class="form-control" value="<?= e($_POST['shop_email'] ?? get_setting('shop_email')) ?>"></div>
    <div class="col-12"><label class="form-label">ที่อยู่ร้าน (แสดงบนใบสั่งซื้อ/ใบเสร็จ/ใบปะหน้า)</label><textarea name="shop_address" rows="2" class="form-control"><?= e($_POST['shop_address'] ?? get_setting('shop_address')) ?></textarea></div></div></div></div>
  <div class="col-lg-5"><div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">เงื่อนไขการยกเลิกคำสั่งซื้อโดยลูกค้า</div><div class="card-body">
    <div class="small text-secondary mb-2">ลูกค้ายกเลิกเองได้เมื่อคำสั่งซื้ออยู่ในสถานะ:</div>
    <?php foreach ($cancelable as $s): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="cancel_status[]" value="<?= $s ?>" id="cs_<?= $s ?>" <?= in_array($s, $cancelNow, true) ? 'checked' : '' ?>><label class="form-check-label" for="cs_<?= $s ?>"><?= e(order_status_map()[$s][0]) ?></label></div><?php endforeach; ?></div></div>
    <div class="card stat-card"><div class="card-body small">ตั้งค่าอื่นๆ อยู่ที่: <a href="<?= url('admin/payments.php') ?>">บัญชีธนาคาร/PromptPay</a> · <a href="<?= url('admin/shipping.php') ?>">ค่าจัดส่ง/ขนส่ง</a> · <a href="<?= url('admin/users.php') ?>">ผู้ใช้งานและสิทธิ์</a></div></div></div>
  <div class="col-12"><button class="btn btn-primary"><i class="fa fa-save me-1"></i>บันทึกการตั้งค่า</button></div>
</form>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
