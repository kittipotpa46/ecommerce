<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/product_card.php';
$pdo = db();
$fetch = fn(string $extra, int $n = 8) => $pdo->query(product_base_sql() . " $extra LIMIT $n")->fetchAll();
$featured = $fetch("AND p.is_featured=1 ORDER BY p.id DESC");
$best     = $fetch("AND p.sold_count>0 ORDER BY p.sold_count DESC, p.id DESC");
$new      = $fetch("ORDER BY p.id DESC");
$cats     = $pdo->query("SELECT id, name, image FROM categories WHERE is_active=1 AND parent_id IS NULL ORDER BY sort_order, name LIMIT 6")->fetchAll();
$coupons  = $pdo->query("SELECT * FROM coupons WHERE is_active=1 AND NOW() BETWEEN start_date AND end_date AND (max_uses IS NULL OR used_count<max_uses) ORDER BY id DESC LIMIT 3")->fetchAll();
$freeMin  = (float)get_setting('free_shipping_min', '1000');
$total    = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();

$section = function (string $title, string $icon, array $rows, string $link) {
    if (!$rows) return;
    echo '<section class="container mt-5"><div class="d-flex justify-content-between align-items-center mb-3"><h4 class="section-title mb-0"><i class="fa-solid fa-' . $icon . ' me-2 text-brand"></i>' . e($title) . '</h4><a href="' . e($link) . '" class="small">ดูทั้งหมด <i class="fa fa-angle-right"></i></a></div><div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">';
    foreach ($rows as $r) echo render_product_card($r);
    echo '</div></section>';
};
$pageTitle = 'หน้าแรก';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container mt-3">
  <div id="heroCarousel" class="carousel slide" data-bs-ride="carousel"><div class="carousel-inner">
    <div class="carousel-item active"><div class="hero-slide hero-1"><span class="badge bg-light text-primary align-self-start mb-2">NEW ARRIVALS</span><h2 class="fw-bold">สินค้าใหม่ ประจำสัปดาห์</h2><p class="mb-3">คัดสรรสินค้าคุณภาพ ราคาสบายกระเป๋า</p><a href="<?= url('frontend/products.php?sort=new') ?>" class="btn btn-light align-self-start">เลือกซื้อเลย</a></div></div>
    <div class="carousel-item"><div class="hero-slide hero-2"><span class="badge bg-light text-dark align-self-start mb-2">BEST SELLERS</span><h2 class="fw-bold">สินค้าขายดี ที่ลูกค้าไว้วางใจ</h2><p class="mb-3">รวมสินค้ายอดนิยมที่ถูกสั่งซื้อมากที่สุด</p><a href="<?= url('frontend/products.php?sort=best') ?>" class="btn btn-light align-self-start">ดูสินค้าขายดี</a></div></div>
    <div class="carousel-item"><div class="hero-slide hero-3"><span class="badge bg-light text-primary align-self-start mb-2">PROMOTION</span>
      <?php if ($coupons): $c0 = $coupons[0]; ?><h2 class="fw-bold">ใช้โค้ด <?= e($c0['code']) ?> รับส่วนลด <?= $c0['discount_type'] === 'percent' ? e(rtrim(rtrim($c0['discount_value'], '0'), '.')) . '%' : money($c0['discount_value']) ?></h2><p class="mb-3"><?= e($c0['description']) ?></p>
      <?php else: ?><h2 class="fw-bold">ส่งฟรีเมื่อซื้อครบ <?= money($freeMin) ?></h2><p class="mb-3">โปรโมชั่นพิเศษสำหรับสมาชิก</p><?php endif; ?>
      <a href="<?= url('frontend/products.php') ?>" class="btn btn-light align-self-start">ช้อปเลย</a></div></div>
  </div>
  <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev"><span class="carousel-control-prev-icon"></span></button>
  <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next"><span class="carousel-control-next-icon"></span></button></div>
</div>

<div class="container mt-4"><div class="row g-3 text-center feature-strip">
  <div class="col-6 col-md-3"><i class="fa-solid fa-truck-fast fa-lg"></i><div class="small mt-1">ส่งฟรีเมื่อซื้อครบ <?= money($freeMin) ?></div></div>
  <div class="col-6 col-md-3"><i class="fa-solid fa-shield-halved fa-lg"></i><div class="small mt-1">ชำระเงินปลอดภัย</div></div>
  <div class="col-6 col-md-3"><i class="fa-solid fa-box fa-lg"></i><div class="small mt-1">สินค้าคุณภาพ ตรวจสอบก่อนส่ง</div></div>
  <div class="col-6 col-md-3"><i class="fa-solid fa-headset fa-lg"></i><div class="small mt-1">ทีมงานพร้อมดูแล</div></div></div></div>

<?php if ($total === 0): ?>
<div class="container mt-5"><div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-solid fa-box-open fa-3x mb-3"></i><p class="mb-0">ยังไม่มีสินค้าในร้าน — โปรดกลับมาใหม่เร็วๆ นี้</p></div></div>
<?php endif; ?>

<?php if ($cats): ?>
<section class="container mt-5"><h4 class="section-title mb-3"><i class="fa-solid fa-tags me-2 text-brand"></i>หมวดหมู่สินค้า</h4>
  <div class="row row-cols-3 row-cols-md-6 g-3"><?php foreach ($cats as $c): ?>
    <div class="col"><a class="card cat-tile h-100 text-center p-3" href="<?= url('frontend/products.php?cat=' . (int)$c['id']) ?>">
      <?php if ($c['image']): ?><img src="<?= e(img_url($c['image'])) ?>" class="rounded-circle mx-auto mb-2" width="64" height="64" style="object-fit:cover" alt=""><?php else: ?><div class="mx-auto mb-2 rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:64px;height:64px"><i class="fa-solid fa-tag fa-lg"></i></div><?php endif; ?>
      <div class="small fw-semibold"><?= e($c['name']) ?></div></a></div><?php endforeach; ?></div></section>
<?php endif; ?>

<?php $section('สินค้าแนะนำ', 'thumbs-up', $featured, url('frontend/products.php?sort=new')); ?>
<?php $section('สินค้าขายดี', 'fire', $best, url('frontend/products.php?sort=best')); ?>
<?php $section('สินค้าใหม่', 'wand-magic-sparkles', $new, url('frontend/products.php?sort=new')); ?>

<?php if ($coupons): ?>
<section class="container mt-5"><h4 class="section-title mb-3"><i class="fa-solid fa-ticket me-2 text-brand"></i>โปรโมชั่นและส่วนลด</h4>
  <div class="row g-3"><?php foreach ($coupons as $c): ?>
    <div class="col-md-4"><div class="coupon-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start"><div class="fs-4 fw-bold text-brand"><?= $c['discount_type'] === 'percent' ? e(rtrim(rtrim($c['discount_value'], '0'), '.')) . '%' : money($c['discount_value']) ?> <small class="fs-6 text-secondary">ส่วนลด</small></div>
        <button class="btn btn-sm btn-outline-primary" data-copy="<?= e($c['code']) ?>"><?= e($c['code']) ?> <i class="fa-regular fa-copy"></i></button></div>
      <div class="small text-secondary mt-1"><?= e($c['description']) ?></div>
      <div class="small mt-2"><?= (float)$c['min_order'] > 0 ? 'ขั้นต่ำ ' . money($c['min_order']) . ' · ' : '' ?>ถึง <?= e(date('d/m/Y', strtotime($c['end_date']))) ?></div></div></div><?php endforeach; ?></div></section>
<?php endif; ?>
<div class="pb-2"></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
