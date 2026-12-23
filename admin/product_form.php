<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin'];
$me = require_role(...$allowedRoles);
$pdo = db(); $errors = [];
const MAX_IMAGES = 8;

$id = (int)($_GET['id'] ?? 0); $product = null;
if ($id) {
    $s = $pdo->prepare("SELECT * FROM products WHERE id=?"); $s->execute([$id]); $product = $s->fetch();
    if (!$product) { flash('danger', 'ไม่พบสินค้า'); redirect('admin/products.php'); }
}
$imgStmt = $pdo->prepare("SELECT * FROM product_images WHERE product_id=? ORDER BY is_primary DESC, sort_order, id");
$varStmt = $pdo->prepare("SELECT * FROM product_variants WHERE product_id=? ORDER BY id");
$images = []; $variants = [];
if ($id) { $imgStmt->execute([$id]); $images = $imgStmt->fetchAll(); $varStmt->execute([$id]); $variants = $varStmt->fetchAll(); }

$f = $product ?? ['sku' => '', 'name' => '', 'category_id' => '', 'description' => '', 'price' => '', 'sale_price' => '', 'stock' => 0, 'min_stock' => 5, 'is_featured' => 0, 'status' => 'active'];
$vrows = $variants;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $f = [
        'sku' => trim($_POST['sku'] ?? ''), 'name' => trim($_POST['name'] ?? ''), 'category_id' => (int)($_POST['category_id'] ?? 0),
        'description' => trim($_POST['description'] ?? ''), 'price' => $_POST['price'] ?? '', 'sale_price' => trim($_POST['sale_price'] ?? ''),
        'stock' => (int)($_POST['initial_stock'] ?? 0), 'min_stock' => (int)($_POST['min_stock'] ?? 0),
        'is_featured' => !empty($_POST['is_featured']) ? 1 : 0, 'status' => ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active',
    ];
    // --- ตัวเลือกสินค้า ---
    $vrows = [];
    foreach (($_POST['v_name'] ?? []) as $i => $vn) {
        $vn = trim($vn); $vv = trim($_POST['v_value'][$i] ?? '');
        if ($vn === '' && $vv === '') continue;
        if ($vn === '' || $vv === '') { $errors[] = 'ตัวเลือกสินค้าต้องกรอกทั้งชื่อ (เช่น สี) และค่า (เช่น แดง)'; continue; }
        $vrows[] = ['id' => (int)($_POST['v_id'][$i] ?? 0), 'variant_name' => $vn, 'variant_value' => $vv,
                    'sku' => trim($_POST['v_sku'][$i] ?? ''), 'extra_price' => (float)($_POST['v_extra'][$i] ?? 0), 'stock' => max(0, (int)($_POST['v_stock'][$i] ?? 0))];
    }
    // --- ตรวจสอบข้อมูล ---
    if (!preg_match('/^[A-Za-z0-9\-_]{2,50}$/', $f['sku'])) $errors[] = 'SKU ใช้ได้เฉพาะ A-Z, 0-9, - และ _ (2–50 ตัว)';
    else { $u = $pdo->prepare("SELECT 1 FROM products WHERE sku=? AND id<>?"); $u->execute([$f['sku'], $id]); if ($u->fetch()) $errors[] = 'SKU นี้ถูกใช้แล้ว'; }
    if ($f['name'] === '' || mb_strlen($f['name']) > 200) $errors[] = 'กรุณากรอกชื่อสินค้า (ไม่เกิน 200 ตัวอักษร)';
    if (!is_numeric($f['price']) || (float)$f['price'] <= 0) $errors[] = 'ราคาขายต้องมากกว่า 0';
    $sale = null;
    if ($f['sale_price'] !== '') {
        if (!is_numeric($f['sale_price']) || (float)$f['sale_price'] < 0 || (float)$f['sale_price'] >= (float)$f['price']) $errors[] = 'ราคาส่วนลดต้องน้อยกว่าราคาขาย';
        else $sale = (float)$f['sale_price'];
    }
    if ($f['min_stock'] < 0 || $f['stock'] < 0) $errors[] = 'จำนวนสต็อกต้องไม่ติดลบ';
    if ($f['category_id']) { $c = $pdo->prepare("SELECT 1 FROM categories WHERE id=?"); $c->execute([$f['category_id']]); if (!$c->fetch()) $errors[] = 'หมวดหมู่ไม่ถูกต้อง'; }

    // --- ไฟล์รูปใหม่ ---
    $newFiles = [];
    if (!empty($_FILES['images']['name'][0])) {
        foreach ($_FILES['images']['name'] as $i => $_) {
            $newFiles[] = ['name' => $_FILES['images']['name'][$i], 'tmp_name' => $_FILES['images']['tmp_name'][$i], 'error' => $_FILES['images']['error'][$i], 'size' => $_FILES['images']['size'][$i]];
        }
    }
    $delIds = array_map('intval', $_POST['del_img'] ?? []);
    $remain = count(array_filter($images, fn($im) => !in_array((int)$im['id'], $delIds, true)));
    if ($remain + count($newFiles) > MAX_IMAGES) $errors[] = 'อัปโหลดรูปได้สูงสุด ' . MAX_IMAGES . ' รูปต่อสินค้า';

    if (!$errors) {
        $saved = []; $toUnlink = [];
        $pdo->beginTransaction();
        try {
            $vals = [$f['sku'], $f['name'], $f['category_id'] ?: null, $f['description'], (float)$f['price'], $sale, $f['min_stock'], $f['is_featured'], $f['status']];
            if ($id) {
                $pdo->prepare("UPDATE products SET sku=?, name=?, category_id=?, description=?, price=?, sale_price=?, min_stock=?, is_featured=?, status=? WHERE id=?")->execute([...$vals, $id]);
            } else {
                $pdo->prepare("INSERT INTO products (sku, name, category_id, description, price, sale_price, min_stock, is_featured, status, stock) VALUES (?,?,?,?,?,?,?,?,?,0)")->execute($vals);
                $id = (int)$pdo->lastInsertId();
            }
            // รูปภาพ: ลบ → เพิ่ม → กำหนดรูปหลัก
            foreach ($delIds as $di) {
                $r = $pdo->prepare("SELECT image_path FROM product_images WHERE id=? AND product_id=?"); $r->execute([$di, $id]);
                if ($p = $r->fetchColumn()) { $pdo->prepare("DELETE FROM product_images WHERE id=?")->execute([$di]); $toUnlink[] = $p; }
            }
            foreach ($newFiles as $nf) {
                $path = save_image($nf, 'products');
                if ($path) { $saved[] = $path; $pdo->prepare("INSERT INTO product_images (product_id, image_path) VALUES (?,?)")->execute([$id, $path]); }
            }
            $primary = (int)($_POST['primary_img'] ?? 0);
            $has = $pdo->prepare("SELECT id FROM product_images WHERE product_id=? ORDER BY id"); $has->execute([$id]); $ids = $has->fetchAll(PDO::FETCH_COLUMN);
            if ($ids) {
                $primary = in_array($primary, array_map('intval', $ids), true) ? $primary : (int)$ids[0];
                $pdo->prepare("UPDATE product_images SET is_primary = (id=?) WHERE product_id=?")->execute([$primary, $id]);
            }
            // ตัวเลือกสินค้า
            $keep = array_filter(array_column($vrows, 'id'));
            foreach ($variants as $ov) {
                if (!in_array((int)$ov['id'], $keep, true)) {
                    if ((int)$ov['stock'] > 0) stock_adjust($pdo, $id, (int)$ov['id'], -(int)$ov['stock'], 'adjust', null, 'ลบตัวเลือกสินค้า', (int)$me['id']);
                    $pdo->prepare("DELETE FROM product_variants WHERE id=? AND product_id=?")->execute([$ov['id'], $id]);
                }
            }
            foreach ($vrows as $v) {
                if ($v['id']) {
                    $pdo->prepare("UPDATE product_variants SET variant_name=?, variant_value=?, sku=?, extra_price=? WHERE id=? AND product_id=?")
                        ->execute([$v['variant_name'], $v['variant_value'], $v['sku'] ?: null, $v['extra_price'], $v['id'], $id]);
                } else {
                    $pdo->prepare("INSERT INTO product_variants (product_id, variant_name, variant_value, sku, extra_price, stock) VALUES (?,?,?,?,?,0)")
                        ->execute([$id, $v['variant_name'], $v['variant_value'], $v['sku'] ?: null, $v['extra_price']]);
                    if ($v['stock'] > 0) stock_adjust($pdo, $id, (int)$pdo->lastInsertId(), $v['stock'], 'in', null, 'สต็อกเริ่มต้น', (int)$me['id']);
                }
            }
            if ($vrows) {
                $pdo->prepare("UPDATE products SET stock=(SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id=?) WHERE id=?")->execute([$id, $id]);
            } elseif (!$product && $f['stock'] > 0) {
                stock_adjust($pdo, $id, null, $f['stock'], 'in', null, 'สต็อกเริ่มต้น', (int)$me['id']);
            }
            $pdo->commit();
            foreach ($toUnlink as $p) remove_upload($p);
            flash('success', 'บันทึกสินค้าเรียบร้อยแล้ว'); redirect('admin/products.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            foreach ($saved as $p) remove_upload($p);
            $errors[] = APP_DEBUG ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่';
            if (!$product) $id = 0;
        }
    }
}

$pageTitle = $product ? 'แก้ไขสินค้า' : 'เพิ่มสินค้าใหม่'; $activeMenu = 'products';
require __DIR__ . '/../includes/admin_header.php';
$hasVariants = count($vrows) > 0;
$vrowHtml = function (array $v) {
    $isNew = empty($v['id']);
    ob_start(); ?>
    <div class="row g-2 align-items-end variant-row mb-2">
      <input type="hidden" name="v_id[]" value="<?= (int)($v['id'] ?? 0) ?>">
      <div class="col-6 col-md-2"><label class="form-label small mb-0">ชื่อตัวเลือก</label><input name="v_name[]" class="form-control form-control-sm" placeholder="เช่น สี" value="<?= e($v['variant_name'] ?? '') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-0">ค่า</label><input name="v_value[]" class="form-control form-control-sm" placeholder="เช่น แดง" value="<?= e($v['variant_value'] ?? '') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-0">SKU ตัวเลือก</label><input name="v_sku[]" class="form-control form-control-sm" value="<?= e($v['sku'] ?? '') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-0">ราคาเพิ่ม</label><input type="number" step="0.01" name="v_extra[]" class="form-control form-control-sm" value="<?= e($v['extra_price'] ?? 0) ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-0"><?= $isNew ? 'สต็อกเริ่มต้น' : 'สต็อกปัจจุบัน' ?></label><input type="number" min="0" name="v_stock[]" class="form-control form-control-sm" value="<?= (int)($v['stock'] ?? 0) ?>" <?= $isNew ? '' : 'readonly title="ปรับสต็อกที่เมนู สต็อกสินค้า"' ?>></div>
      <div class="col-6 col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger btn-del-variant"><i class="fa fa-trash"></i></button></div>
    </div>
    <?php return ob_get_clean();
};
?>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" data-once><?= csrf_field() ?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">ข้อมูลสินค้า</div><div class="card-body"><div class="row g-3">
      <div class="col-md-4"><label class="form-label">รหัสสินค้า (SKU) *</label><input name="sku" class="form-control" value="<?= e($f['sku']) ?>" required></div>
      <div class="col-md-8"><label class="form-label">ชื่อสินค้า *</label><input name="name" class="form-control" value="<?= e($f['name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label">หมวดหมู่</label><select name="category_id" class="form-select"><option value="0">— ไม่ระบุ —</option><?= category_options($pdo, (int)$f['category_id']) ?></select></div>
      <div class="col-md-3"><label class="form-label">ราคาขาย (฿) *</label><input type="number" step="0.01" min="0.01" name="price" class="form-control" value="<?= e($f['price']) ?>" required></div>
      <div class="col-md-3"><label class="form-label">ราคาส่วนลด (฿)</label><input type="number" step="0.01" min="0" name="sale_price" class="form-control" value="<?= e($f['sale_price']) ?>"></div>
      <div class="col-12"><label class="form-label">รายละเอียดสินค้า</label><textarea name="description" rows="5" class="form-control"><?= e($f['description']) ?></textarea></div>
    </div></div></div>

    <div class="card stat-card mb-3"><div class="card-header bg-white d-flex justify-content-between align-items-center"><span class="fw-bold">ตัวเลือกสินค้า (สี / ขนาด / รุ่น)</span>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddVariant"><i class="fa fa-plus me-1"></i>เพิ่มตัวเลือก</button></div>
      <div class="card-body"><div class="form-text mb-2">หากมีตัวเลือก สต็อกรวมของสินค้าจะคำนวณจากผลรวมสต็อกของแต่ละตัวเลือก</div><div id="variantList"><?php foreach ($vrows as $v) echo $vrowHtml($v); ?></div></div></div>
  </div>

  <div class="col-lg-4">
    <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">การขายและสต็อก</div><div class="card-body">
      <div class="mb-3"><label class="form-label">สถานะ</label><select name="status" class="form-select"><option value="active" <?= $f['status'] === 'active' ? 'selected' : '' ?>>เปิดขาย</option><option value="inactive" <?= $f['status'] === 'inactive' ? 'selected' : '' ?>>ปิดขาย</option></select></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_featured" value="1" id="feat" <?= $f['is_featured'] ? 'checked' : '' ?>><label class="form-check-label" for="feat">สินค้าแนะนำ (หน้าแรก)</label></div>
      <?php if ($product): ?>
        <div class="mb-3"><label class="form-label">สต็อกคงเหลือ</label><input class="form-control" value="<?= (int)$product['stock'] ?>" disabled><div class="form-text">ปรับสต็อกที่เมนู <a href="<?= url('admin/inventory.php') ?>">สต็อกสินค้า</a> เพื่อให้มีประวัติ</div></div>
      <?php else: ?>
        <div class="mb-3"><label class="form-label">สต็อกเริ่มต้น</label><input type="number" min="0" name="initial_stock" id="initialStock" class="form-control" value="<?= (int)$f['stock'] ?>"><div class="form-text" id="stockHint">ไม่ใช้ช่องนี้หากมีตัวเลือกสินค้า</div></div>
      <?php endif; ?>
      <div><label class="form-label">จำนวนขั้นต่ำ (แจ้งเตือนใกล้หมด)</label><input type="number" min="0" name="min_stock" class="form-control" value="<?= (int)$f['min_stock'] ?>"></div>
    </div></div>

    <div class="card stat-card"><div class="card-header bg-white fw-bold">รูปภาพสินค้า (สูงสุด <?= MAX_IMAGES ?> รูป)</div><div class="card-body">
      <?php if ($images): ?><div class="row g-2 mb-3">
        <?php foreach ($images as $im): ?><div class="col-6"><div class="border rounded p-1 text-center small">
          <img src="<?= e(img_url($im['image_path'])) ?>" class="img-fluid rounded mb-1" style="height:90px;object-fit:cover" alt="">
          <div class="form-check d-inline-block me-2"><input class="form-check-input" type="radio" name="primary_img" value="<?= (int)$im['id'] ?>" id="pi<?= (int)$im['id'] ?>" <?= $im['is_primary'] ? 'checked' : '' ?>><label class="form-check-label" for="pi<?= (int)$im['id'] ?>">รูปหลัก</label></div>
          <div class="form-check d-inline-block text-danger"><input class="form-check-input" type="checkbox" name="del_img[]" value="<?= (int)$im['id'] ?>" id="di<?= (int)$im['id'] ?>"><label class="form-check-label" for="di<?= (int)$im['id'] ?>">ลบ</label></div>
        </div></div><?php endforeach; ?></div><?php endif; ?>
      <input type="file" name="images[]" id="imgInput" class="form-control" accept="image/jpeg,image/png,image/webp" multiple>
      <div class="form-text">JPG / PNG / WEBP ไม่เกิน 2MB ต่อรูป</div>
      <div class="row g-2 mt-1" id="imgPreview"></div>
    </div></div>
  </div>
</div>
<div class="mt-3 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="fa fa-save me-1"></i>บันทึกสินค้า</button><a class="btn btn-light" href="<?= url('admin/products.php') ?>">ยกเลิก</a></div>
</form>

<template id="variantTpl"><?= $vrowHtml([]) ?></template>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const list = document.getElementById('variantList'), tpl = document.getElementById('variantTpl');
  const stockInput = document.getElementById('initialStock');
  const sync = () => { if (stockInput) stockInput.disabled = list.children.length > 0; };
  document.getElementById('btnAddVariant').onclick = () => { list.appendChild(tpl.content.cloneNode(true)); sync(); };
  list.addEventListener('click', e => { const b = e.target.closest('.btn-del-variant'); if (b && confirm('ลบตัวเลือกนี้? (สต็อกของตัวเลือกจะถูกตัดออกและบันทึกประวัติ)')) { b.closest('.variant-row').remove(); sync(); } });
  sync();
  document.getElementById('imgInput').addEventListener('change', function () {
    const box = document.getElementById('imgPreview'); box.innerHTML = '';
    [...this.files].forEach(f => {
      if (f.size > 2 * 1024 * 1024) { alert('ไฟล์ ' + f.name + ' ใหญ่เกิน 2MB'); this.value = ''; box.innerHTML = ''; return; }
      const c = document.createElement('div'); c.className = 'col-4'; c.innerHTML = '<img class="img-fluid rounded border" style="height:70px;object-fit:cover;width:100%">';
      c.firstChild.src = URL.createObjectURL(f); box.appendChild(c);
    });
  });
});
</script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
