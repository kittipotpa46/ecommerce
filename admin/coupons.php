<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin']; require_role(...$allowedRoles); $pdo = db(); $errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $action = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($action === 'toggle') {
        $pdo->prepare("UPDATE coupons SET is_active=1-is_active WHERE id=?")->execute([$id]); flash('success', 'เปลี่ยนสถานะคูปองแล้ว'); redirect('admin/coupons.php');
    } elseif ($action === 'delete') {
        $u = $pdo->prepare("SELECT used_count FROM coupons WHERE id=?"); $u->execute([$id]);
        if ((int)$u->fetchColumn() > 0) { $pdo->prepare("UPDATE coupons SET is_active=0 WHERE id=?")->execute([$id]); flash('warning', 'คูปองนี้เคยถูกใช้แล้ว จึงไม่ลบ — ระบบปิดใช้งานให้แทน'); }
        else { $pdo->prepare("DELETE FROM coupons WHERE id=?")->execute([$id]); flash('success', 'ลบคูปองแล้ว'); }
        redirect('admin/coupons.php');
    } elseif ($action === 'save') {
        $old = null; if ($id) { $o = $pdo->prepare("SELECT * FROM coupons WHERE id=?"); $o->execute([$id]); $old = $o->fetch(); if (!$old) $errors[] = 'ไม่พบคูปอง'; }
        $code = $old ? $old['code'] : strtoupper(trim($_POST['code'] ?? ''));
        $type = ($_POST['discount_type'] ?? '') === 'fixed' ? 'fixed' : 'percent'; $val = (float)($_POST['discount_value'] ?? 0);
        $min = max(0, (float)($_POST['min_order'] ?? 0)); $maxUses = ($_POST['max_uses'] ?? '') !== '' ? (int)$_POST['max_uses'] : null;
        $s = strtotime(str_replace('T', ' ', $_POST['start_date'] ?? '')); $e = strtotime(str_replace('T', ' ', $_POST['end_date'] ?? ''));
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) $errors[] = 'รหัสคูปองใช้ A-Z, 0-9, - และ _ (3–40 ตัว)';
        else { $d = $pdo->prepare("SELECT 1 FROM coupons WHERE code=? AND id<>?"); $d->execute([$code, $id]); if ($d->fetch()) $errors[] = 'รหัสคูปองนี้ถูกใช้แล้ว'; }
        if ($val <= 0 || ($type === 'percent' && $val > 100)) $errors[] = $type === 'percent' ? 'เปอร์เซ็นต์ส่วนลดต้องอยู่ระหว่าง 0–100' : 'จำนวนเงินส่วนลดต้องมากกว่า 0';
        if (!$s || !$e || $e <= $s) $errors[] = 'วันที่สิ้นสุดต้องมากกว่าวันที่เริ่มต้น';
        if ($maxUses !== null && ($maxUses < 1 || ($old && $maxUses < (int)$old['used_count']))) $errors[] = 'จำนวนสิทธิ์ต้องไม่น้อยกว่าจำนวนที่ถูกใช้แล้ว';
        if (!$errors) {
            $vals = [mb_substr(trim($_POST['description'] ?? ''), 0, 255), $type, $val, $min, $maxUses, date('Y-m-d H:i:s', $s), date('Y-m-d H:i:s', $e), !empty($_POST['is_active']) ? 1 : 0];
            if ($id) $pdo->prepare("UPDATE coupons SET description=?, discount_type=?, discount_value=?, min_order=?, max_uses=?, start_date=?, end_date=?, is_active=? WHERE id=?")->execute([...$vals, $id]);
            else $pdo->prepare("INSERT INTO coupons (description, discount_type, discount_value, min_order, max_uses, start_date, end_date, is_active, code) VALUES (?,?,?,?,?,?,?,?,?)")->execute([...$vals, $code]);
            flash('success', 'บันทึกคูปองแล้ว'); redirect('admin/coupons.php');
        }
    }
}
$rows = $pdo->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll();
$stateOf = function (array $c): array {
    if (!$c['is_active']) return ['ปิดใช้งาน', 'secondary']; if (time() < strtotime($c['start_date'])) return ['ยังไม่เริ่ม', 'info'];
    if (time() > strtotime($c['end_date'])) return ['หมดอายุ', 'dark']; if ($c['max_uses'] !== null && $c['used_count'] >= $c['max_uses']) return ['ใช้ครบแล้ว', 'warning']; return ['ใช้งานได้', 'success'];
};
$pageTitle = 'โปรโมชั่นและคูปอง'; $activeMenu = 'coupons';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><span class="text-secondary">คูปองทั้งหมด <?= count($rows) ?> รายการ</span><button class="btn btn-primary" id="btnAdd"><i class="fa fa-plus me-1"></i>สร้างคูปอง</button></div>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>โค้ด</th><th>ส่วนลด</th><th>ขั้นต่ำ</th><th>ใช้แล้ว / สิทธิ์</th><th>ระยะเวลา</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead><tbody>
  <?php foreach ($rows as $c): [$lb, $cl] = $stateOf($c); $c['start_local'] = date('Y-m-d\TH:i', strtotime($c['start_date'])); $c['end_local'] = date('Y-m-d\TH:i', strtotime($c['end_date'])); ?>
    <tr><td><strong><?= e($c['code']) ?></strong><div class="small text-secondary"><?= e($c['description']) ?></div></td>
      <td><?= $c['discount_type'] === 'percent' ? e(rtrim(rtrim($c['discount_value'], '0'), '.')) . '%' : money($c['discount_value']) ?></td><td><?= money($c['min_order']) ?></td>
      <td><?= (int)$c['used_count'] ?> / <?= $c['max_uses'] === null ? '∞' : (int)$c['max_uses'] ?></td>
      <td class="small"><?= e(date('d/m/y H:i', strtotime($c['start_date']))) ?> – <?= e(date('d/m/y H:i', strtotime($c['end_date']))) ?></td>
      <td><span class="badge bg-<?= $cl ?> <?= $cl === 'warning' ? 'text-dark' : '' ?>"><?= $lb ?></span></td>
      <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary btn-edit" data-json="<?= e(json_encode($c, JSON_UNESCAPED_UNICODE)) ?>"><i class="fa fa-pen"></i></button>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="เปิด/ปิด"><i class="fa fa-power-off"></i></button></form>
        <form method="post" class="d-inline" onsubmit="return confirm('ลบคูปอง <?= e($c['code']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa fa-trash"></i></button></form></td></tr>
  <?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-5">ยังไม่มีคูปอง</td></tr><?php endif; ?></tbody></table></div></div>

<div class="modal fade" id="cModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content" data-once><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="c_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="cTitle">สร้างคูปอง</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-4"><label class="form-label">รหัสคูปอง *</label><input name="code" id="c_code" class="form-control text-uppercase" required maxlength="40"></div>
    <div class="col-md-8"><label class="form-label">คำอธิบาย</label><input name="description" id="c_desc" class="form-control" maxlength="255"></div>
    <div class="col-md-4"><label class="form-label">ประเภทส่วนลด</label><select name="discount_type" id="c_type" class="form-select"><option value="percent">เปอร์เซ็นต์ (%)</option><option value="fixed">จำนวนเงิน (฿)</option></select></div>
    <div class="col-md-4"><label class="form-label">มูลค่าส่วนลด *</label><input type="number" step="0.01" min="0.01" name="discount_value" id="c_val" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">ยอดสั่งซื้อขั้นต่ำ (฿)</label><input type="number" step="0.01" min="0" name="min_order" id="c_min" class="form-control" value="0"></div>
    <div class="col-md-4"><label class="form-label">วันเริ่มต้น *</label><input type="datetime-local" name="start_date" id="c_start" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">วันสิ้นสุด *</label><input type="datetime-local" name="end_date" id="c_end" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">จำนวนสิทธิ์ (ว่าง = ไม่จำกัด)</label><input type="number" min="1" name="max_uses" id="c_max" class="form-control"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="c_active" checked><label class="form-check-label" for="c_active">เปิดใช้งาน</label></div><div class="form-text">ลูกค้าใช้คูปองแต่ละโค้ดได้คนละ 1 ครั้ง</div></div>
  </div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit">บันทึก</button></div></form></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = new bootstrap.Modal(document.getElementById('cModal')), $ = id => document.getElementById(id);
  const fill = c => { $('c_id').value = c ? c.id : 0; $('c_code').value = c ? c.code : ''; $('c_code').readOnly = !!c; $('c_desc').value = c ? c.description || '' : '';
    $('c_type').value = c ? c.discount_type : 'percent'; $('c_val').value = c ? parseFloat(c.discount_value) : ''; $('c_min').value = c ? parseFloat(c.min_order) : 0;
    const now = new Date(), pad = n => String(n).padStart(2, '0'), loc = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    $('c_start').value = c ? c.start_local : loc(now); $('c_end').value = c ? c.end_local : loc(new Date(now.getTime() + 30 * 864e5));
    $('c_max').value = c && c.max_uses !== null ? c.max_uses : ''; $('c_active').checked = c ? c.is_active == 1 : true; $('cTitle').textContent = c ? 'แก้ไขคูปอง' : 'สร้างคูปอง'; modal.show(); };
  $('btnAdd').onclick = () => fill(null); document.querySelectorAll('.btn-edit').forEach(b => b.onclick = () => fill(JSON.parse(b.dataset.json)));
  <?php if ($errors): ?>modal.show();<?php endif; ?>
});
</script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
