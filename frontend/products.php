<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/product_card.php';
$pdo = db();

$q = trim($_GET['q'] ?? ''); $cat = (int)($_GET['cat'] ?? 0); $sort = $_GET['sort'] ?? 'new';
$min = ($_GET['min'] ?? '') !== '' ? max(0, (float)$_GET['min']) : null;
$max = ($_GET['max'] ?? '') !== '' ? max(0, (float)$_GET['max']) : null;
$priceExpr = 'COALESCE(p.sale_price, p.price)';
$where = ''; $args = [];
if ($q !== '') { $where .= ' AND (p.name LIKE ? OR p.sku LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
if ($cat) { $where .= ' AND (p.category_id=? OR p.category_id IN (SELECT id FROM categories WHERE parent_id=?))'; $args[] = $cat; $args[] = $cat; }
if ($min !== null) { $where .= " AND $priceExpr >= ?"; $args[] = $min; }
if ($max !== null) { $where .= " AND $priceExpr <= ?"; $args[] = $max; }
$orders = ['new' => 'p.id DESC', 'best' => 'p.sold_count DESC, p.id DESC', 'price_asc' => "$priceExpr ASC", 'price_desc' => "$priceExpr DESC"];
$order = $orders[$sort] ?? $orders['new'];

$cnt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE p.status='active' $where"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 12, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare(product_base_sql() . " $where ORDER BY $order LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $products = $st->fetchAll();

$allCats = $pdo->query("SELECT id, parent_id, name FROM categories WHERE is_active=1 ORDER BY sort_order, name")->fetchAll();
$kids = []; $tops = []; $curCat = null;
foreach ($allCats as $c) { if ($c['parent_id']) $kids[$c['parent_id']][] = $c; else $tops[] = $c; if ((int)$c['id'] === $cat) $curCat = $c; }

$pageTitle = $curCat ? $curCat['name'] : ($q !== '' ? 'ค้นหา: ' . $q : 'สินค้าทั้งหมด');
require __DIR__ . '/../includes/frontend_header.php';
$hasFilter = $q !== '' || $cat || $min !== null || $max !== null;
?>
<div class="container py-4">
  <nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="<?= url('frontend/index.php') ?>">หน้าแรก</a></li><li class="breadcrumb-item active"><?= e($pageTitle) ?></li></ol></nav>
  <div class="row g-4">
    <aside class="col-lg-3"><form method="get" class="card border-0 shadow-sm" data-loading><div class="card-body">
      <h6 class="fw-bold"><i class="fa fa-filter me-1"></i>ตัวกรอง</h6>
      <input type="hidden" name="sort" value="<?= e($sort) ?>">
      <div class="mb-3"><label class="form-label small">คำค้นหา</label><input name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="ชื่อหรือรหัสสินค้า"></div>
      <div class="mb-3"><label class="form-label small">หมวดหมู่</label><select name="cat" class="form-select form-select-sm"><option value="0">ทั้งหมด</option>
        <?php foreach ($tops as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $cat === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
          <?php foreach ($kids[$t['id']] ?? [] as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $cat === (int)$k['id'] ? 'selected' : '' ?>>— <?= e($k['name']) ?></option><?php endforeach; ?><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label small">ช่วงราคา (฿)</label><div class="input-group input-group-sm"><input type="number" min="0" name="min" class="form-control" placeholder="ต่ำสุด" value="<?= $min !== null ? e($min) : '' ?>"><input type="number" min="0" name="max" class="form-control" placeholder="สูงสุด" value="<?= $max !== null ? e($max) : '' ?>"></div></div>
      <button class="btn btn-primary btn-sm w-100">ใช้ตัวกรอง</button>
      <?php if ($hasFilter): ?><a href="<?= url('frontend/products.php') ?>" class="btn btn-link btn-sm w-100 mt-1">ล้างตัวกรอง</a><?php endif; ?>
    </div></form></aside>

    <div class="col-lg-9">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div><h5 class="mb-0"><?= e($pageTitle) ?></h5><span class="small text-secondary">พบสินค้า <?= $pg['total'] ?> รายการ</span></div>
        <form method="get" data-loading class="d-flex align-items-center gap-2">
          <?php foreach (['q' => $q, 'cat' => $cat ?: '', 'min' => $min ?? '', 'max' => $max ?? ''] as $k => $v): if ($v !== '' && $v !== 0): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
          <label class="small text-secondary text-nowrap">เรียงตาม</label>
          <select name="sort" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>สินค้าใหม่</option><option value="best" <?= $sort === 'best' ? 'selected' : '' ?>>ขายดี</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ราคา ต่ำ → สูง</option><option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>ราคา สูง → ต่ำ</option></select>
        </form>
      </div>
      <?php if (!$products): ?>
        <div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-solid fa-magnifying-glass fa-3x mb-3"></i><p class="mb-2">ไม่พบสินค้าที่ตรงกับเงื่อนไข</p><a href="<?= url('frontend/products.php') ?>" class="btn btn-outline-primary btn-sm">ดูสินค้าทั้งหมด</a></div>
      <?php else: ?>
        <div class="row row-cols-2 row-cols-md-3 g-3"><?php foreach ($products as $p) echo render_product_card($p); ?></div>
        <div class="mt-4"><?= render_pagination($pg) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
