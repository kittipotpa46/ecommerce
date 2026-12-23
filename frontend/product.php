<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/product_card.php';
$pdo = db(); $id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare(product_base_sql() . " AND p.id=?"); $st->execute([$id]); $p = $st->fetch();
if (!$p) {
    http_response_code(404); $pageTitle = 'ไม่พบสินค้า'; require __DIR__ . '/../includes/frontend_header.php';
    echo '<div class="container py-5 text-center"><i class="fa-solid fa-box-open fa-3x text-secondary mb-3"></i><h4>ไม่พบสินค้านี้ หรือสินค้าปิดการขายแล้ว</h4><a class="btn btn-primary mt-2" href="' . url('frontend/products.php') . '">กลับไปดูสินค้า</a></div>';
    require __DIR__ . '/../includes/frontend_footer.php'; exit;
}
$im = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id=? ORDER BY is_primary DESC, sort_order, id"); $im->execute([$id]); $images = $im->fetchAll(PDO::FETCH_COLUMN);
$vs = $pdo->prepare("SELECT * FROM product_variants WHERE product_id=? ORDER BY id"); $vs->execute([$id]); $variants = $vs->fetchAll();
$rv = $pdo->prepare("SELECT r.*, u.full_name FROM product_reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? ORDER BY r.id DESC LIMIT 10"); $rv->execute([$id]); $reviews = $rv->fetchAll();
$rel = $pdo->prepare(product_base_sql() . " AND p.id<>? " . ($p['category_id'] ? "AND p.category_id=? " : "") . "ORDER BY p.id DESC LIMIT 4");
$rel->execute($p['category_id'] ? [$id, $p['category_id']] : [$id]); $related = $rel->fetchAll();

$final = unit_price($p); $hasSale = $p['sale_price'] !== null; $out = (int)$p['stock'] <= 0;
$firstVar = null; foreach ($variants as $v) if ((int)$v['stock'] > 0) { $firstVar = $v; break; }
$jsVars = array_map(fn($v) => ['id' => (int)$v['id'], 'extra' => (float)$v['extra_price'], 'stock' => (int)$v['stock']], $variants);
$pageTitle = $p['name'];
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4">
  <nav><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="<?= url('frontend/index.php') ?>">หน้าแรก</a></li>
    <?php if ($p['cat_name']): ?><li class="breadcrumb-item"><a href="<?= url('frontend/products.php?cat=' . (int)$p['category_id']) ?>"><?= e($p['cat_name']) ?></a></li><?php endif; ?>
    <li class="breadcrumb-item active"><?= e($p['name']) ?></li></ol></nav>

  <div class="row g-4"><div class="col-md-6">
    <img id="mainImg" src="<?= e(img_url($images[0] ?? null)) ?>" class="gallery-main shadow-sm mb-2" alt="<?= e($p['name']) ?>">
    <?php if (count($images) > 1): ?><div class="d-flex gap-2 flex-wrap"><?php foreach ($images as $i => $path): ?><img src="<?= e(img_url($path)) ?>" class="gallery-thumb <?= $i === 0 ? 'active' : '' ?>" alt=""><?php endforeach; ?></div><?php endif; ?>
  </div>
  <div class="col-md-6">
    <h3 class="fw-bold"><?= e($p['name']) ?></h3>
    <div class="mb-2 small"><?= stars($p['avg_rating']) ?> <span class="text-secondary"><?= $p['avg_rating'] !== null ? e($p['avg_rating']) . ' · ' : '' ?><?= (int)$p['review_count'] ?> รีวิว · ขายแล้ว <?= (int)$p['sold_count'] ?> ชิ้น</span></div>
    <div class="mb-1 text-secondary small">รหัสสินค้า: <?= e($p['sku']) ?></div>
    <div class="my-3"><span class="display-6 fw-bold text-brand" id="priceNow"><?= money($final) ?></span>
      <?php if ($hasSale): ?><span class="ms-2 text-decoration-line-through text-secondary" id="priceOld"><?= money($p['price']) ?></span><span class="badge bg-danger ms-1">-<?= (int)round((1 - (float)$p['sale_price'] / (float)$p['price']) * 100) ?>%</span><?php endif; ?></div>

    <form id="buyForm" onsubmit="return false">
      <?php if ($variants): ?><div class="mb-3"><div class="fw-semibold mb-1">ตัวเลือกสินค้า</div><div class="d-flex flex-wrap gap-2">
        <?php foreach ($variants as $v): $vo = (int)$v['stock'] <= 0; ?>
          <input type="radio" class="btn-check" name="variant_id" id="v<?= (int)$v['id'] ?>" value="<?= (int)$v['id'] ?>" <?= $vo ? 'disabled' : '' ?> <?= $firstVar && $firstVar['id'] === $v['id'] ? 'checked' : '' ?>>
          <label class="btn btn-outline-primary btn-sm" for="v<?= (int)$v['id'] ?>"><?= e($v['variant_name'] . ': ' . $v['variant_value']) ?><?= (float)$v['extra_price'] > 0 ? ' (+' . money($v['extra_price']) . ')' : '' ?><?= $vo ? ' · หมด' : '' ?></label>
        <?php endforeach; ?></div></div><?php endif; ?>
      <div class="mb-2" id="stockText"></div>
      <div class="mb-3 d-flex align-items-center gap-2"><span class="fw-semibold">จำนวน</span>
        <div class="input-group" style="width:140px"><button type="button" class="btn btn-outline-secondary" id="qMinus">−</button><input name="qty" id="qty" type="number" class="form-control text-center" value="1" min="1"><button type="button" class="btn btn-outline-secondary" id="qPlus">+</button></div></div>
      <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-outline-primary btn-lg btn-add-cart" id="btnCart" data-product-id="<?= $id ?>" data-form="buyForm"><i class="fa-solid fa-cart-plus me-1"></i>เพิ่มลงตะกร้า</button>
        <button class="btn btn-primary btn-lg btn-buy-now" id="btnBuy" data-product-id="<?= $id ?>" data-form="buyForm"><i class="fa-solid fa-bolt me-1"></i>ซื้อสินค้าเลย</button></div>
    </form>
    <hr><h6 class="fw-bold">รายละเอียดสินค้า</h6><div class="text-secondary" style="white-space:pre-line"><?= e($p['description'] ?: 'ไม่มีรายละเอียดเพิ่มเติม') ?></div>
  </div></div>

  <section class="mt-5"><h5 class="section-title mb-3">รีวิวจากลูกค้า</h5>
    <?php if (!$reviews): ?><div class="text-secondary bg-white rounded shadow-sm p-4 text-center">ยังไม่มีรีวิวสำหรับสินค้านี้</div><?php endif; ?>
    <?php foreach ($reviews as $r): ?><div class="bg-white rounded shadow-sm p-3 mb-2"><div class="d-flex justify-content-between"><strong><?= e($r['full_name']) ?></strong><span class="small text-secondary"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></span></div>
      <div class="small"><?= stars($r['rating']) ?></div><div class="mt-1"><?= e($r['comment']) ?></div>
      <?php if ($r['image']): ?><img src="<?= e(img_url($r['image'])) ?>" class="rounded mt-2" style="height:90px" alt=""><?php endif; ?></div><?php endforeach; ?></section>

  <?php if ($related): ?><section class="mt-5"><h5 class="section-title mb-3">สินค้าที่เกี่ยวข้อง</h5><div class="row row-cols-2 row-cols-md-4 g-3"><?php foreach ($related as $r) echo render_product_card($r); ?></div></section><?php endif; ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const base = <?= json_encode($final) ?>, oldBase = <?= json_encode((float)$p['price']) ?>, hasSale = <?= json_encode($hasSale) ?>;
  const variants = <?= json_encode($jsVars) ?>, plainStock = <?= (int)$p['stock'] ?>;
  const $ = id => document.getElementById(id), fmt = n => '฿' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const qty = $('qty');
  function update() {
    const sel = document.querySelector('input[name=variant_id]:checked');
    const v = sel ? variants.find(x => x.id == sel.value) : null;
    const extra = v ? v.extra : 0, stock = variants.length ? (v ? v.stock : 0) : plainStock;
    $('priceNow').textContent = fmt(base + extra); if (hasSale) $('priceOld').textContent = fmt(oldBase + extra);
    $('stockText').innerHTML = stock > 0 ? '<span class="text-success"><i class="fa fa-circle-check me-1"></i>พร้อมจำหน่าย</span> <span class="text-secondary small">คงเหลือ ' + stock + ' ชิ้น</span>' : '<span class="text-danger"><i class="fa fa-circle-xmark me-1"></i>สินค้าหมด</span>';
    qty.max = Math.max(1, stock); if (+qty.value > stock) qty.value = Math.max(1, stock);
    ['btnCart', 'btnBuy'].forEach(i => $(i).disabled = stock <= 0);
  }
  document.querySelectorAll('input[name=variant_id]').forEach(r => r.addEventListener('change', update));
  $('qMinus').onclick = () => { qty.value = Math.max(1, +qty.value - 1); };
  $('qPlus').onclick = () => { qty.value = Math.min(+qty.max || 1, +qty.value + 1); };
  qty.addEventListener('change', () => { qty.value = Math.min(Math.max(1, +qty.value || 1), +qty.max || 1); });
  document.querySelectorAll('.gallery-thumb').forEach(t => t.onclick = () => { $('mainImg').src = t.src; document.querySelectorAll('.gallery-thumb').forEach(x => x.classList.remove('active')); t.classList.add('active'); });
  update();
});
</script>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
