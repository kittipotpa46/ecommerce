<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin'];
$me = require_role(...$allowedRoles);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'adjust') {
    csrf_verify();
    $pid = (int)$_POST['product_id']; $vid = (int)($_POST['variant_id'] ?? 0) ?: null;
    $mode = $_POST['mode'] ?? 'in'; $qty = (int)($_POST['qty'] ?? 0); $note = trim($_POST['note'] ?? '') ?: null;
    $minStock = $_POST['min_stock'] ?? '';
    try {
        if ($qty < 0 || ($mode === 'in' && $qty < 1)) throw new RuntimeException('จำนวนไม่ถูกต้อง');
        $pdo->beginTransaction();
        if ($vid) { $c = $pdo->prepare("SELECT stock FROM product_variants WHERE id=? AND product_id=? FOR UPDATE"); $c->execute([$vid, $pid]); }
        else      { $c = $pdo->prepare("SELECT stock FROM products WHERE id=? FOR UPDATE"); $c->execute([$pid]); }
        $cur = $c->fetchColumn();
        if ($cur === false) throw new RuntimeException('ไม่พบสินค้า');
        $delta = $mode === 'set' ? $qty - (int)$cur : $qty;
        if ($delta !== 0) stock_adjust($pdo, $pid, $vid, $delta, $mode === 'set' ? 'adjust' : 'in', null, $note, (int)$me['id']);
        if ($minStock !== '' && (int)$minStock >= 0) $pdo->prepare("UPDATE products SET min_stock=? WHERE id=?")->execute([(int)$minStock, $pid]);
        $pdo->commit();
        flash('success', 'บันทึกการปรับสต็อกเรียบร้อยแล้ว');
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('danger', $ex->getMessage()); }
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$tab = ($_GET['tab'] ?? '') === 'history' ? 'history' : 'stock';
$q = trim($_GET['q'] ?? ''); $filter = $_GET['filter'] ?? '';
$alerts = $pdo->query("SELECT SUM(stock>0 AND stock<=min_stock) low, SUM(stock=0) out_ FROM products WHERE status='active'")->fetch();

if ($tab === 'stock') {
    $where = ['1=1']; $args = [];
    if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    if ($filter === 'low') $where[] = 'p.stock>0 AND p.stock<=p.min_stock';
    if ($filter === 'out') $where[] = 'p.stock=0';
    $W = implode(' AND ', $where);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $W"); $cnt->execute($args);
    $pg = paginate((int)$cnt->fetchColumn(), 15, (int)($_GET['page'] ?? 1));
    $st = $pdo->prepare("SELECT p.id, p.sku, p.name, p.stock, p.min_stock FROM products p WHERE $W ORDER BY (p.stock=0) DESC, (p.stock<=p.min_stock) DESC, p.name LIMIT {$pg['per']} OFFSET {$pg['offset']}");
    $st->execute($args); $rows = $st->fetchAll();
    $vmap = [];
    if ($rows) {
        $ids = implode(',', array_map('intval', array_column($rows, 'id')));
        foreach ($pdo->query("SELECT id, product_id, variant_name, variant_value, stock FROM product_variants WHERE product_id IN ($ids) ORDER BY id") as $v) $vmap[$v['product_id']][] = $v;
    }
} else {
    $type = $_GET['type'] ?? '';
    $where = ['1=1']; $args = [];
    if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    if (in_array($type, ['in', 'adjust', 'sale', 'cancel_return', 'refund_return'], true)) { $where[] = 't.type=?'; $args[] = $type; }
    $W = implode(' AND ', $where);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM inventory_transactions t JOIN products p ON p.id=t.product_id WHERE $W"); $cnt->execute($args);
    $pg = paginate((int)$cnt->fetchColumn(), 20, (int)($_GET['page'] ?? 1));
    $st = $pdo->prepare("SELECT t.*, p.name, p.sku, v.variant_name, v.variant_value, u.full_name AS by_name FROM inventory_transactions t
        JOIN products p ON p.id=t.product_id LEFT JOIN product_variants v ON v.id=t.variant_id LEFT JOIN users u ON u.id=t.created_by
        WHERE $W ORDER BY t.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
    $st->execute($args); $hist = $st->fetchAll();
    $typeLabel = ['in' => ['รับเข้า', 'success'], 'adjust' => ['ปรับปรุง', 'info'], 'sale' => ['ขายออก', 'primary'], 'cancel_return' => ['คืนจากยกเลิก', 'warning'], 'refund_return' => ['คืนสินค้า', 'warning']];
}
$pageTitle = 'จัดการสต็อกสินค้า'; $activeMenu = 'inventory';
require __DIR__ . '/../includes/admin_header.php';
?>
<?php if ((int)$alerts['out_'] || (int)$alerts['low']): ?>
<div class="alert alert-warning d-flex flex-wrap gap-3 align-items-center"><i class="fa-solid fa-triangle-exclamation"></i>
  <span>แจ้งเตือน:</span>
  <?php if ((int)$alerts['low']): ?><a href="?filter=low" class="alert-link">สินค้าใกล้หมด <?= (int)$alerts['low'] ?> รายการ</a><?php endif; ?>
  <?php if ((int)$alerts['out_']): ?><a href="?filter=out" class="alert-link text-danger">สินค้าหมดสต็อก <?= (int)$alerts['out_'] ?> รายการ</a><?php endif; ?></div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3"><li class="nav-item"><a class="nav-link <?= $tab === 'stock' ? 'active' : '' ?>" href="?tab=stock">ยอดคงเหลือ</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'history' ? 'active' : '' ?>" href="?tab=history">ประวัติการเคลื่อนไหว</a></li></ul>

<?php if ($tab === 'stock'): ?>
<form class="row g-2 mb-3"><div class="col-md-5"><input name="q" class="form-control" placeholder="ค้นหาชื่อหรือ SKU" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="filter" class="form-select"><option value="">ทั้งหมด</option><option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>ใกล้หมด</option><option value="out" <?= $filter === 'out' ? 'selected' : '' ?>>หมดสต็อก</option></select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">ค้นหา</button></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>สินค้า</th><th>คงเหลือรวม</th><th>ขั้นต่ำ</th><th>ตัวเลือก</th><th class="text-end">จัดการ</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $vs = $vmap[$r['id']] ?? []; ?>
    <tr><td><div class="fw-bold"><?= e($r['name']) ?></div><div class="small text-secondary"><?= e($r['sku']) ?></div></td>
      <td><?= stock_badge((int)$r['stock'], (int)$r['min_stock']) ?></td><td><?= (int)$r['min_stock'] ?></td>
      <td class="small"><?php foreach ($vs as $v): ?><div><?= e($v['variant_name'] . ': ' . $v['variant_value']) ?> — <strong><?= (int)$v['stock'] ?></strong></div><?php endforeach; ?><?= $vs ? '' : '—' ?></td>
      <td class="text-end"><button class="btn btn-sm btn-primary btn-adj" data-json="<?= e(json_encode(['id' => (int)$r['id'], 'name' => $r['name'], 'stock' => (int)$r['stock'], 'min' => (int)$r['min_stock'], 'variants' => $vs], JSON_UNESCAPED_UNICODE)) ?>"><i class="fa fa-boxes-stacked me-1"></i>ปรับสต็อก</button></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-secondary py-5">ไม่พบสินค้า</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>

<div class="modal fade" id="adjModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content" data-once>
  <?= csrf_field() ?><input type="hidden" name="action" value="adjust"><input type="hidden" name="product_id" id="a_pid">
  <div class="modal-header"><h5 class="modal-title">ปรับสต็อก: <span id="a_name"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3 d-none" id="a_vwrap"><label class="form-label">ตัวเลือกสินค้า *</label><select name="variant_id" id="a_variant" class="form-select"></select></div>
    <div class="mb-3"><label class="form-label">ประเภทรายการ</label>
      <div class="btn-group w-100"><input type="radio" class="btn-check" name="mode" id="m_in" value="in" checked><label class="btn btn-outline-success" for="m_in">รับสินค้าเข้า (+)</label>
        <input type="radio" class="btn-check" name="mode" id="m_set" value="set"><label class="btn btn-outline-primary" for="m_set">ตั้งยอดตามที่นับได้</label></div></div>
    <div class="mb-3"><label class="form-label" id="a_qlabel">จำนวนที่รับเข้า</label><input type="number" min="0" name="qty" id="a_qty" class="form-control" required><div class="form-text" id="a_cur"></div></div>
    <div class="row g-3"><div class="col-6"><label class="form-label">จำนวนขั้นต่ำ</label><input type="number" min="0" name="min_stock" id="a_min" class="form-control"></div>
      <div class="col-6"><label class="form-label">หมายเหตุ</label><input name="note" class="form-control" maxlength="255" placeholder="เช่น รับจากซัพพลายเออร์"></div></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit">บันทึก</button></div>
</form></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = new bootstrap.Modal(document.getElementById('adjModal')); let cur = null;
  const $ = id => document.getElementById(id);
  const showCur = () => { if (!cur) return; const sel = $('a_variant'); let s = cur.stock;
    if (cur.variants.length) { const v = cur.variants.find(x => x.id == sel.value); s = v ? v.stock : 0; }
    $('a_cur').textContent = 'ยอดคงเหลือปัจจุบัน: ' + s; };
  const mode = () => { const set = $('m_set').checked; $('a_qlabel').textContent = set ? 'ยอดคงเหลือที่ถูกต้อง' : 'จำนวนที่รับเข้า'; $('a_qty').min = set ? 0 : 1; };
  document.querySelectorAll('.btn-adj').forEach(b => b.onclick = () => {
    cur = JSON.parse(b.dataset.json); $('a_pid').value = cur.id; $('a_name').textContent = cur.name; $('a_min').value = cur.min; $('a_qty').value = '';
    $('m_in').checked = true; mode();
    const has = cur.variants.length > 0; $('a_vwrap').classList.toggle('d-none', !has);
    $('a_variant').innerHTML = has ? cur.variants.map(v => `<option value="${v.id}">${v.variant_name}: ${v.variant_value} (คงเหลือ ${v.stock})</option>`).join('') : '';
    $('a_variant').disabled = !has; showCur(); modal.show();
  });
  $('a_variant').onchange = showCur; $('m_in').onchange = $('m_set').onchange = mode;
});
</script>

<?php else: ?>
<form class="row g-2 mb-3"><input type="hidden" name="tab" value="history"><div class="col-md-5"><input name="q" class="form-control" placeholder="ค้นหาชื่อหรือ SKU" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="type" class="form-select"><option value="">ทุกประเภท</option><?php foreach ($typeLabel as $k => [$lb]): ?><option value="<?= $k ?>" <?= ($type ?? '') === $k ? 'selected' : '' ?>><?= $lb ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">กรอง</button></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead class="table-light"><tr><th>วันที่</th><th>สินค้า</th><th>ประเภท</th><th class="text-end">จำนวน</th><th class="text-end">คงเหลือ</th><th>หมายเหตุ</th><th>โดย</th></tr></thead><tbody>
  <?php foreach ($hist as $h): [$lb, $cl] = $typeLabel[$h['type']]; ?>
    <tr><td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?></td>
      <td><div><?= e($h['name']) ?></div><div class="small text-secondary"><?= e($h['sku']) ?><?= $h['variant_name'] ? ' · ' . e($h['variant_name'] . ': ' . $h['variant_value']) : '' ?></div></td>
      <td><span class="badge bg-<?= $cl ?>"><?= $lb ?></span></td>
      <td class="text-end fw-bold <?= $h['quantity'] < 0 ? 'text-danger' : 'text-success' ?>"><?= $h['quantity'] > 0 ? '+' : '' ?><?= (int)$h['quantity'] ?></td>
      <td class="text-end"><?= (int)$h['balance_after'] ?></td><td class="small"><?= e($h['note'] ?? ($h['ref_order_id'] ? 'ออเดอร์ #' . $h['ref_order_id'] : '')) ?></td><td class="small"><?= e($h['by_name'] ?? 'ระบบ') ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$hist): ?><tr><td colspan="7" class="text-center text-secondary py-5">ยังไม่มีประวัติ</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
