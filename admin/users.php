<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin']; $me = require_role(...$allowedRoles); $pdo = db(); $errors = [];
$roleNames = ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'staff' => 'Staff'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $role = $_POST['role'] ?? ''; $status = ($_POST['status'] ?? '') === 'suspended' ? 'suspended' : 'active'; $pass = $_POST['password'] ?? '';
    $old = null; if ($id) { $o = $pdo->prepare("SELECT * FROM users WHERE id=? AND role<>'customer'"); $o->execute([$id]); $old = $o->fetch(); if (!$old) $errors[] = 'ไม่พบผู้ใช้งาน'; }
    if (!isset($roleNames[$role])) $errors[] = 'บทบาทไม่ถูกต้อง';
    if (mb_strlen($name) < 2) $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
    if ($old && $old['id'] == $me['id']) { $role = $old['role']; $status = 'active'; }          // ห้ามแก้บทบาท/ระงับตัวเอง
    if (!$old) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
        else { $d = $pdo->prepare("SELECT 1 FROM users WHERE email=?"); $d->execute([$email]); if ($d->fetch()) $errors[] = 'อีเมลนี้ถูกใช้แล้ว'; }
        if ($pass === '') $errors[] = 'กรุณากำหนดรหัสผ่าน';
    }
    if ($pass !== '' && (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass))) $errors[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัว และมีทั้งตัวอักษรและตัวเลข';
    if ($old && $old['role'] === 'super_admin' && ($role !== 'super_admin' || $status !== 'active')) {   // ต้องเหลือ Super Admin ที่ใช้งานได้อย่างน้อย 1 คน
        $n = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role='super_admin' AND status='active' AND id<>?"); $n->execute([$id]);
        if ((int)$n->fetchColumn() < 1) $errors[] = 'ต้องมี Super Admin ที่ใช้งานได้อย่างน้อย 1 คน';
    }
    if (!$errors) {
        if ($old) {
            $pdo->prepare("UPDATE users SET full_name=?, role=?, status=? WHERE id=?")->execute([$name, $role, $status, $id]);
            if ($pass !== '') $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
        } else {
            $pdo->prepare("INSERT INTO users (role, full_name, email, password_hash, status) VALUES (?,?,?,?,?)")->execute([$role, $name, $email, password_hash($pass, PASSWORD_DEFAULT), $status]);
        }
        flash('success', 'บันทึกผู้ใช้งานแล้ว'); redirect('admin/users.php');
    }
}
$rows = $pdo->query("SELECT * FROM users WHERE role<>'customer' ORDER BY FIELD(role,'super_admin','admin','staff'), id")->fetchAll();
$pageTitle = 'ผู้ใช้งานและสิทธิ์'; $activeMenu = 'users';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><span class="text-secondary">บัญชีผู้ดูแลระบบและเจ้าหน้าที่ <?= count($rows) ?> บัญชี</span><button class="btn btn-primary" id="btnAdd"><i class="fa fa-user-plus me-1"></i>เพิ่มผู้ใช้งาน</button></div>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="row g-3 mb-3 small">
  <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><span class="badge bg-danger mb-1">Super Admin</span><div>เข้าถึงทุกฟังก์ชัน จัดการบัญชีผู้ดูแลและสิทธิ์ ตั้งค่าระบบ</div></div></div></div>
  <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><span class="badge bg-primary mb-1">Admin</span><div>สินค้า หมวดหมู่ สต็อก คำสั่งซื้อ ตรวจสอบชำระเงิน ลูกค้า คูปอง และรายงาน</div></div></div></div>
  <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><span class="badge bg-secondary mb-1">Staff</span><div>จัดการคำสั่งซื้อที่ได้รับมอบหมาย ตรวจสลิป เตรียมสินค้า บันทึกการจัดส่ง</div></div></div></div></div>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>ชื่อ</th><th>อีเมล</th><th>บทบาท</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="text-end">จัดการ</th></tr></thead><tbody>
  <?php foreach ($rows as $u): ?><tr><td class="fw-bold"><?= e($u['full_name']) ?><?= $u['id'] == $me['id'] ? ' <span class="badge bg-light text-dark border">คุณ</span>' : '' ?></td><td class="small"><?= e($u['email']) ?></td>
    <td><span class="badge bg-<?= ['super_admin' => 'danger', 'admin' => 'primary', 'staff' => 'secondary'][$u['role']] ?>"><?= $roleNames[$u['role']] ?></span></td>
    <td><?= $u['status'] === 'active' ? '<span class="badge bg-success">ใช้งาน</span>' : '<span class="badge bg-danger">ระงับ</span>' ?></td><td class="small"><?= e(date('d/m/Y', strtotime($u['created_at']))) ?></td>
    <td class="text-end"><button class="btn btn-sm btn-outline-primary btn-edit" data-json="<?= e(json_encode(['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role'], 'status' => $u['status'], 'self' => $u['id'] == $me['id']], JSON_UNESCAPED_UNICODE)) ?>"><i class="fa fa-pen"></i></button></td></tr><?php endforeach; ?></tbody></table></div></div>

<div class="modal fade" id="uModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content" data-once><?= csrf_field() ?><input type="hidden" name="id" id="u_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="uTitle">เพิ่มผู้ใช้งาน</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="mb-3"><label class="form-label">ชื่อ-นามสกุล *</label><input name="full_name" id="u_name" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">อีเมล *</label><input type="email" name="email" id="u_email" class="form-control" required></div>
    <div class="row g-3 mb-3"><div class="col-6"><label class="form-label">บทบาท</label><select name="role" id="u_role" class="form-select"><?php foreach ($roleNames as $k => $lb): ?><option value="<?= $k ?>"><?= $lb ?></option><?php endforeach; ?></select></div>
      <div class="col-6"><label class="form-label">สถานะ</label><select name="status" id="u_status" class="form-select"><option value="active">ใช้งาน</option><option value="suspended">ระงับ</option></select></div></div>
    <div><label class="form-label" id="u_plabel">รหัสผ่าน *</label><input type="password" name="password" id="u_pass" class="form-control" autocomplete="new-password"><div class="form-text" id="u_phint">อย่างน้อย 8 ตัว มีตัวอักษรและตัวเลข</div></div>
    <div class="form-text text-warning d-none mt-2" id="u_selfnote">บัญชีของคุณเอง: ไม่สามารถเปลี่ยนบทบาทหรือระงับตัวเองได้</div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit">บันทึก</button></div></form></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = new bootstrap.Modal(document.getElementById('uModal')), $ = id => document.getElementById(id);
  const fill = u => { $('u_id').value = u ? u.id : 0; $('u_name').value = u ? u.full_name : ''; $('u_email').value = u ? u.email : ''; $('u_email').disabled = !!u;
    $('u_role').value = u ? u.role : 'staff'; $('u_status').value = u ? u.status : 'active'; $('u_role').disabled = $('u_status').disabled = !!(u && u.self);
    $('u_pass').value = ''; $('u_pass').required = !u; $('u_plabel').textContent = u ? 'รีเซ็ตรหัสผ่าน (เว้นว่างหากไม่เปลี่ยน)' : 'รหัสผ่าน *';
    $('u_selfnote').classList.toggle('d-none', !(u && u.self)); $('uTitle').textContent = u ? 'แก้ไขผู้ใช้งาน' : 'เพิ่มผู้ใช้งาน'; modal.show(); };
  $('btnAdd').onclick = () => fill(null); document.querySelectorAll('.btn-edit').forEach(b => b.onclick = () => fill(JSON.parse(b.dataset.json)));
  <?php if ($errors): ?>modal.show();<?php endif; ?>
});
</script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
