<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin'];
require_role(...$allowedRoles);
$pdo = db(); $errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? ''); $parent = (int)($_POST['parent_id'] ?? 0) ?: null;
        $sort = (int)($_POST['sort_order'] ?? 0); $active = !empty($_POST['is_active']) ? 1 : 0;
        $old = null;
        if ($id) { $o = $pdo->prepare("SELECT * FROM categories WHERE id=?"); $o->execute([$id]); $old = $o->fetch(); if (!$old) $errors[] = 'ไม่พบหมวดหมู่'; }
        if ($name === '' || mb_strlen($name) > 120) $errors[] = 'กรุณากรอกชื่อหมวดหมู่ (ไม่เกิน 120 ตัวอักษร)';
        if ($parent) { // รองรับ 2 ระดับ: หมวดหลัก > หมวดย่อย
            $pc = $pdo->prepare("SELECT parent_id FROM categories WHERE id=?"); $pc->execute([$parent]); $pr = $pc->fetch();
            if (!$pr || $pr['parent_id'] || $parent === $id) $errors[] = 'หมวดหลักที่เลือกไม่ถูกต้อง';
            if ($id) { $ch = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE parent_id=?"); $ch->execute([$id]); if ($ch->fetchColumn() > 0) $errors[] = 'หมวดหมู่ที่มีหมวดย่อยอยู่ ไม่สามารถย้ายไปเป็นหมวดย่อยได้'; }
        }
        $img = null;
        if (!$errors) { try { $img = save_image($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'categories'); } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); } }
        if (!$errors) {
            if ($id) {
                $pdo->prepare("UPDATE categories SET name=?, parent_id=?, sort_order=?, is_active=?, slug=?, image=COALESCE(?, image) WHERE id=?")
                    ->execute([$name, $parent, $sort, $active, make_slug($pdo, $name, $id), $img, $id]);
                if ($img) remove_upload($old['image']);
            } else {
                $pdo->prepare("INSERT INTO categories (name, parent_id, sort_order, is_active, slug, image) VALUES (?,?,?,?,?,?)")
                    ->execute([$name, $parent, $sort, $active, make_slug($pdo, $name), $img]);
            }
            flash('success', 'บันทึกหมวดหมู่เรียบร้อยแล้ว'); redirect('admin/categories.php');
        }
    } elseif ($action === 'delete') {
        $o = $pdo->prepare("SELECT image FROM categories WHERE id=?"); $o->execute([$id]);
        if ($row = $o->fetch()) {
            $pdo->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);   // สินค้า/หมวดย่อยจะถูกตั้งเป็น "ไม่มีหมวด" อัตโนมัติ (ON DELETE SET NULL)
            remove_upload($row['image']);
            flash('success', 'ลบหมวดหมู่แล้ว');
        }
        redirect('admin/categories.php');
    }
}

$rows = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS pcount FROM categories c ORDER BY c.sort_order, c.name")->fetchAll();
$kids = []; $tops = [];
foreach ($rows as $r) { if ($r['parent_id']) $kids[$r['parent_id']][] = $r; else $tops[] = $r; }
$flat = [];
foreach ($tops as $t) { $flat[] = [$t, 0]; foreach ($kids[$t['id']] ?? [] as $k) $flat[] = [$k, 1]; }
$topOptions = array_filter($rows, fn($r) => !$r['parent_id']);

$pageTitle = 'จัดการหมวดหมู่'; $activeMenu = 'categories';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><span class="text-secondary">ทั้งหมด <?= count($rows) ?> หมวดหมู่</span>
  <button class="btn btn-primary" id="btnAdd"><i class="fa fa-plus me-1"></i>เพิ่มหมวดหมู่</button></div>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th style="width:70px">รูป</th><th>ชื่อหมวดหมู่</th><th>จำนวนสินค้า</th><th>ลำดับ</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
  <tbody>
  <?php foreach ($flat as [$c, $lvl]): ?>
    <tr>
      <td><img src="<?= e(img_url($c['image'] ? $c['image'] : null)) ?>" width="48" height="48" class="rounded border" style="object-fit:cover" alt=""></td>
      <td><?= $lvl ? '<span class="text-secondary ms-3">└</span> ' : '<strong>' ?><?= e($c['name']) ?><?= $lvl ? '' : '</strong>' ?></td>
      <td><?= (int)$c['pcount'] ?></td><td><?= (int)$c['sort_order'] ?></td>
      <td><?= $c['is_active'] ? '<span class="badge bg-success">แสดง</span>' : '<span class="badge bg-secondary">ซ่อน</span>' ?></td>
      <td class="text-end text-nowrap">
        <button class="btn btn-sm btn-outline-primary btn-edit" data-json="<?= e(json_encode($c, JSON_UNESCAPED_UNICODE)) ?>"><i class="fa fa-pen"></i></button>
        <form method="post" class="d-inline" onsubmit="return confirm('ลบหมวดหมู่ “<?= e($c['name']) ?>”?\nสินค้าและหมวดย่อยในหมวดนี้จะกลายเป็น ไม่มีหมวด')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa fa-trash"></i></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$flat): ?><tr><td colspan="6" class="text-center text-secondary py-5">ยังไม่มีหมวดหมู่</td></tr><?php endif; ?>
  </tbody></table></div></div>

<div class="modal fade" id="catModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content" data-once>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="c_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="catTitle">เพิ่มหมวดหมู่</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label">ชื่อหมวดหมู่ *</label><input name="name" id="c_name" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">หมวดหมู่หลัก</label><select name="parent_id" id="c_parent" class="form-select"><option value="0">— ไม่มี (เป็นหมวดหลัก) —</option>
      <?php foreach ($topOptions as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="row g-3 mb-3"><div class="col-6"><label class="form-label">ลำดับการแสดง</label><input type="number" name="sort_order" id="c_sort" class="form-control" value="0"></div>
      <div class="col-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="c_active" checked><label class="form-check-label" for="c_active">แสดงในหน้าร้าน</label></div></div></div>
    <div><label class="form-label">รูปภาพหมวดหมู่</label><input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp"><div class="form-text">ไม่เกิน 2MB — เว้นว่างไว้หากไม่ต้องการเปลี่ยนรูป</div></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit">บันทึก</button></div>
</form></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = new bootstrap.Modal(document.getElementById('catModal'));
  const fill = (c) => {
    document.getElementById('c_id').value = c ? c.id : 0;
    document.getElementById('c_name').value = c ? c.name : '';
    document.getElementById('c_parent').value = c && c.parent_id ? c.parent_id : 0;
    document.getElementById('c_sort').value = c ? c.sort_order : 0;
    document.getElementById('c_active').checked = c ? c.is_active == 1 : true;
    document.querySelectorAll('#c_parent option').forEach(o => o.disabled = c && o.value == c.id);
    document.getElementById('catTitle').textContent = c ? 'แก้ไขหมวดหมู่' : 'เพิ่มหมวดหมู่'; modal.show();
  };
  document.getElementById('btnAdd').onclick = () => fill(null);
  document.querySelectorAll('.btn-edit').forEach(b => b.onclick = () => fill(JSON.parse(b.dataset.json)));
  <?php if ($errors): ?>modal.show();<?php endif; ?>
});
</script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
