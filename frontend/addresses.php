<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login(); $uid = (int)$user['id']; $pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $d = [];
        foreach (['recipient_name','phone','address_line','subdistrict','district','province','postcode'] as $k) $d[$k] = trim($_POST[$k] ?? '');
        if (mb_strlen($d['recipient_name']) < 2) $errors[] = 'กรุณากรอกชื่อผู้รับ';
        if (!preg_match('/^[0-9\-]{9,15}$/', $d['phone'])) $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
        if ($d['address_line'] === '') $errors[] = 'กรุณากรอกที่อยู่';
        if ($d['province'] === '') $errors[] = 'กรุณากรอกจังหวัด';
        if (!preg_match('/^\d{5}$/', $d['postcode'])) $errors[] = 'รหัสไปรษณีย์ต้องเป็นตัวเลข 5 หลัก';
        if (!$errors) {
            $pdo->beginTransaction();
            try {
                $count = $pdo->prepare("SELECT COUNT(*) FROM user_addresses WHERE user_id=?"); $count->execute([$uid]);
                $wantDefault = !empty($_POST['is_default']) || (int)$count->fetchColumn() === 0;
                if ($wantDefault) $pdo->prepare("UPDATE user_addresses SET is_default=0 WHERE user_id=?")->execute([$uid]);
                if ($id) {
                    $st = $pdo->prepare("UPDATE user_addresses SET recipient_name=?,phone=?,address_line=?,subdistrict=?,district=?,province=?,postcode=?" . ($wantDefault ? ",is_default=1" : "") . " WHERE id=? AND user_id=?");
                    $st->execute([...array_values($d), $id, $uid]);
                } else {
                    $st = $pdo->prepare("INSERT INTO user_addresses (recipient_name,phone,address_line,subdistrict,district,province,postcode,user_id,is_default) VALUES (?,?,?,?,?,?,?,?,?)");
                    $st->execute([...array_values($d), $uid, $wantDefault ? 1 : 0]);
                }
                $pdo->commit();
                flash('success', 'บันทึกที่อยู่เรียบร้อยแล้ว'); redirect('frontend/addresses.php');
            } catch (PDOException $ex) { $pdo->rollBack(); $errors[] = APP_DEBUG ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่'; }
        }
    } elseif ($action === 'default') {
        $pdo->beginTransaction();
        $own = $pdo->prepare("SELECT 1 FROM user_addresses WHERE id=? AND user_id=?"); $own->execute([$id, $uid]);
        if ($own->fetch()) {
            $pdo->prepare("UPDATE user_addresses SET is_default=0 WHERE user_id=?")->execute([$uid]);
            $pdo->prepare("UPDATE user_addresses SET is_default=1 WHERE id=? AND user_id=?")->execute([$id, $uid]);
        }
        $pdo->commit(); flash('success', 'ตั้งเป็นที่อยู่หลักแล้ว'); redirect('frontend/addresses.php');
    } elseif ($action === 'delete') {
        $pdo->beginTransaction();
        $row = $pdo->prepare("SELECT is_default FROM user_addresses WHERE id=? AND user_id=?"); $row->execute([$id, $uid]);
        $r = $row->fetch();
        if ($r) {
            $pdo->prepare("DELETE FROM user_addresses WHERE id=? AND user_id=?")->execute([$id, $uid]);
            if ($r['is_default']) $pdo->prepare("UPDATE user_addresses SET is_default=1 WHERE user_id=? ORDER BY id LIMIT 1")->execute([$uid]);
        }
        $pdo->commit(); flash('success', 'ลบที่อยู่แล้ว'); redirect('frontend/addresses.php');
    }
}

$list = $pdo->prepare("SELECT * FROM user_addresses WHERE user_id=? ORDER BY is_default DESC, id DESC"); $list->execute([$uid]);
$addresses = $list->fetchAll();
$pageTitle = 'ที่อยู่จัดส่ง'; $accountPage = 'addresses';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4"><div class="row g-4">
  <div class="col-lg-3"><?php require __DIR__ . '/../includes/account_nav.php'; ?></div>
  <div class="col-lg-9">
    <div class="d-flex justify-content-between align-items-center mb-3"><h4 class="mb-0">ที่อยู่จัดส่ง</h4>
      <button class="btn btn-primary" id="btnAdd"><i class="fa fa-plus me-1"></i>เพิ่มที่อยู่</button></div>
    <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

    <?php if (!$addresses): ?>
      <div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-solid fa-location-dot fa-3x mb-3"></i><p class="mb-0">ยังไม่มีที่อยู่จัดส่ง กด “เพิ่มที่อยู่” เพื่อเริ่มต้น</p></div>
    <?php endif; ?>
    <div class="row g-3">
    <?php foreach ($addresses as $a): ?>
      <div class="col-md-6"><div class="card h-100 shadow-sm <?= $a['is_default'] ? 'border-primary' : '' ?>"><div class="card-body">
        <div class="d-flex justify-content-between"><strong><?= e($a['recipient_name']) ?></strong><?php if ($a['is_default']): ?><span class="badge bg-primary">ที่อยู่หลัก</span><?php endif; ?></div>
        <div class="small text-secondary mb-2"><i class="fa fa-phone me-1"></i><?= e($a['phone']) ?></div>
        <div class="small"><?= e($a['address_line']) ?> <?= e($a['subdistrict']) ?> <?= e($a['district']) ?> <?= e($a['province']) ?> <?= e($a['postcode']) ?></div>
      </div>
      <div class="card-footer bg-white d-flex gap-2 flex-wrap">
        <button class="btn btn-sm btn-outline-primary btn-edit" data-json="<?= e(json_encode($a, JSON_UNESCAPED_UNICODE)) ?>"><i class="fa fa-pen"></i> แก้ไข</button>
        <?php if (!$a['is_default']): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="default"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm btn-outline-secondary">ตั้งเป็นหลัก</button></form>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('ยืนยันการลบที่อยู่นี้?')" class="ms-auto"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa fa-trash"></i></button></form>
      </div></div></div>
    <?php endforeach; ?>
    </div>
  </div>
</div></div>

<div class="modal fade" id="addrModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content" data-once>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="f_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="addrTitle">เพิ่มที่อยู่</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-6"><label class="form-label">ชื่อผู้รับ *</label><input name="recipient_name" id="f_recipient_name" class="form-control" required></div>
    <div class="col-md-6"><label class="form-label">เบอร์โทร *</label><input name="phone" id="f_phone" class="form-control" required></div>
    <div class="col-12"><label class="form-label">ที่อยู่ (บ้านเลขที่ ถนน ซอย) *</label><input name="address_line" id="f_address_line" class="form-control" required></div>
    <div class="col-md-6"><label class="form-label">ตำบล/แขวง</label><input name="subdistrict" id="f_subdistrict" class="form-control"></div>
    <div class="col-md-6"><label class="form-label">อำเภอ/เขต</label><input name="district" id="f_district" class="form-control"></div>
    <div class="col-md-6"><label class="form-label">จังหวัด *</label><input name="province" id="f_province" class="form-control" required></div>
    <div class="col-md-6"><label class="form-label">รหัสไปรษณีย์ *</label><input name="postcode" id="f_postcode" class="form-control" maxlength="5" pattern="\d{5}" required></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="f_is_default"><label class="form-check-label" for="f_is_default">ตั้งเป็นที่อยู่หลัก</label></div></div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit">บันทึก</button></div>
</form></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = new bootstrap.Modal(document.getElementById('addrModal'));
  const fields = ['recipient_name','phone','address_line','subdistrict','district','province','postcode'];
  const fill = (a) => { document.getElementById('f_id').value = a ? a.id : 0;
    fields.forEach(k => document.getElementById('f_' + k).value = a ? (a[k] ?? '') : '');
    document.getElementById('f_is_default').checked = a ? a.is_default == 1 : false;
    document.getElementById('addrTitle').textContent = a ? 'แก้ไขที่อยู่' : 'เพิ่มที่อยู่'; modal.show(); };
  document.getElementById('btnAdd').onclick = () => fill(null);
  document.querySelectorAll('.btn-edit').forEach(b => b.onclick = () => fill(JSON.parse(b.dataset.json)));
  <?php if ($errors): ?>modal.show();<?php endif; ?>
});
</script>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
