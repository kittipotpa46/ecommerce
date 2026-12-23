<?php
/* ส่วนประกอบสำหรับแสดงสินค้าในหน้าร้าน */
function product_base_sql(): string {
    return "SELECT p.*,
        (SELECT image_path FROM product_images i WHERE i.product_id=p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS thumb,
        (SELECT ROUND(AVG(rating),1) FROM product_reviews r WHERE r.product_id=p.id) AS avg_rating,
        (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id=p.id) AS review_count,
        (SELECT COUNT(*) FROM product_variants v WHERE v.product_id=p.id) AS variant_count,
        (SELECT name FROM categories c WHERE c.id=p.category_id) AS cat_name
        FROM products p WHERE p.status='active'";
}
function stars($rating): string {
    $r = (float)$rating; $h = '';
    for ($i = 1; $i <= 5; $i++) $h .= $r >= $i ? '<i class="fa-solid fa-star"></i>' : ($r >= $i - 0.5 ? '<i class="fa-solid fa-star-half-stroke"></i>' : '<i class="fa-regular fa-star"></i>');
    return '<span class="text-warning">' . $h . '</span>';
}
function render_product_card(array $p): string {
    $final = $p['sale_price'] !== null ? (float)$p['sale_price'] : (float)$p['price'];
    $disc = $p['sale_price'] !== null ? (int)round((1 - $final / (float)$p['price']) * 100) : 0;
    $out = (int)$p['stock'] <= 0;
    $link = url('frontend/product.php?id=' . (int)$p['id']);
    ob_start(); ?>
    <div class="col"><div class="card product-card h-100">
      <a href="<?= $link ?>" class="product-img-wrap">
        <img src="<?= e(img_url($p['thumb'])) ?>" class="product-img" alt="<?= e($p['name']) ?>" loading="lazy">
        <?php if ($disc > 0): ?><span class="badge bg-danger badge-discount">-<?= $disc ?>%</span><?php endif; ?>
        <?php if ($out): ?><span class="sold-out-overlay">สินค้าหมด</span><?php endif; ?>
      </a>
      <div class="card-body d-flex flex-column">
        <?php if (!empty($p['cat_name'])): ?><div class="small text-secondary"><?= e($p['cat_name']) ?></div><?php endif; ?>
        <a href="<?= $link ?>" class="product-title text-decoration-none text-dark fw-semibold"><?= e($p['name']) ?></a>
        <div class="small mb-1"><?= stars($p['avg_rating']) ?> <span class="text-secondary">(<?= (int)$p['review_count'] ?>)</span></div>
        <div class="mt-auto">
          <span class="fs-5 fw-bold text-brand"><?= money($final) ?></span>
          <?php if ($disc > 0): ?><span class="small text-decoration-line-through text-secondary ms-1"><?= money($p['price']) ?></span><?php endif; ?>
        </div>
      </div>
      <div class="card-footer bg-white border-0 pt-0">
        <?php if ($out): ?><button class="btn btn-secondary btn-sm w-100" disabled>สินค้าหมด</button>
        <?php elseif ((int)$p['variant_count'] > 0): ?><a href="<?= $link ?>" class="btn btn-outline-primary btn-sm w-100">เลือกตัวเลือก</a>
        <?php else: ?><button class="btn btn-primary btn-sm w-100 btn-add-cart" data-product-id="<?= (int)$p['id'] ?>"><i class="fa-solid fa-cart-plus me-1"></i>เพิ่มลงตะกร้า</button><?php endif; ?>
      </div>
    </div></div>
    <?php return ob_get_clean();
}
