<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$pageTitle = 'Dashboard'; $activeMenu = 'dashboard';
require __DIR__ . '/../includes/admin_header.php';      // ตรวจสิทธิ์และกำหนดตัวแปร $user
$pdo = db(); $isAdmin = in_array($user['role'], ['super_admin', 'admin'], true);
$paid = "('paid','preparing','shipped','delivered')";
$one = fn(string $sql) => $pdo->query($sql)->fetchColumn();

if ($isAdmin) {
    $stats = [
      ['ยอดขายรวม', money($one("SELECT COALESCE(SUM(total),0) FROM orders WHERE status IN $paid")), 'sack-dollar', 'primary'],
      ['ยอดขายวันนี้', money($one("SELECT COALESCE(SUM(total),0) FROM orders WHERE status IN $paid AND DATE(created_at)=CURDATE()")), 'calendar-day', 'info'],
      ['คำสั่งซื้อทั้งหมด', number_format($one("SELECT COUNT(*) FROM orders")), 'receipt', 'secondary'],
      ['รอดำเนินการ', number_format($one("SELECT COUNT(*) FROM orders WHERE status IN ('pending_payment','pending_verify','paid','preparing')")), 'hourglass-half', 'warning'],
      ['ลูกค้าทั้งหมด', number_format($one("SELECT COUNT(*) FROM users WHERE role='customer'")), 'users', 'success'],
      ['สินค้าทั้งหมด', number_format($one("SELECT COUNT(*) FROM products")), 'box', 'primary'],
      ['สินค้าใกล้หมด', number_format($one("SELECT COUNT(*) FROM products WHERE stock>0 AND stock<=min_stock")), 'triangle-exclamation', 'warning'],
      ['สินค้าหมดสต็อก', number_format($one("SELECT COUNT(*) FROM products WHERE stock=0")), 'ban', 'danger'],
    ];
} else {   // Staff เห็นเฉพาะงานที่ได้รับมอบหมาย
    $me = (int)$user['id'];
    $stats = [
      ['งานที่ได้รับมอบหมายทั้งหมด', number_format($one("SELECT COUNT(*) FROM orders WHERE assigned_staff_id=$me")), 'clipboard-list', 'primary'],
      ['รอตรวจสอบชำระเงิน', number_format($one("SELECT COUNT(*) FROM orders WHERE assigned_staff_id=$me AND status='pending_verify'")), 'money-check-dollar', 'info'],
      ['ต้องเตรียมสินค้า', number_format($one("SELECT COUNT(*) FROM orders WHERE assigned_staff_id=$me AND status IN ('paid','preparing')")), 'box-open', 'warning'],
      ['จัดส่งแล้ว', number_format($one("SELECT COUNT(*) FROM orders WHERE assigned_staff_id=$me AND status='shipped'")), 'truck', 'success'],
    ];
    $mine = $pdo->query("SELECT id, order_no, recipient_name, status, total, created_at FROM orders WHERE assigned_staff_id=$me ORDER BY id DESC LIMIT 10")->fetchAll();
}
?>
<div class="row g-3">
<?php foreach ($stats as [$label, $val, $icon, $color]): ?>
  <div class="col-6 col-xl-<?= $isAdmin ? 3 : 3 ?>"><div class="card stat-card"><div class="card-body d-flex align-items-center">
    <div class="stat-icon bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> me-3"><i class="fa-solid fa-<?= $icon ?>"></i></div>
    <div><div class="text-secondary small"><?= e($label) ?></div><div class="fs-5 fw-bold"><?= e($val) ?></div></div></div></div></div>
<?php endforeach; ?>
</div>

<?php if ($isAdmin): ?>
<div class="card stat-card mt-4"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-2"><h6 class="fw-bold mb-0">ยอดขายและจำนวนคำสั่งซื้อ</h6>
    <div class="btn-group btn-group-sm" id="periodBtns"><button class="btn btn-primary" data-p="daily">รายวัน (30 วัน)</button><button class="btn btn-outline-primary" data-p="monthly">รายเดือน (12 เดือน)</button><button class="btn btn-outline-primary" data-p="yearly">รายปี (5 ปี)</button></div></div>
  <div class="row g-3"><div class="col-lg-7"><div style="height:280px"><canvas id="chSales"></canvas></div></div><div class="col-lg-5"><div style="height:280px"><canvas id="chOrders"></canvas></div></div></div>
  <div class="small text-secondary mt-2">ยอดขายนับเฉพาะคำสั่งซื้อที่ชำระเงินแล้ว · จำนวนคำสั่งซื้อนับทุกสถานะ</div></div></div>
<div class="row g-3 mt-1">
  <div class="col-lg-7"><div class="card stat-card h-100"><div class="card-body"><h6 class="fw-bold">สินค้าขายดี 10 อันดับ (ชิ้น)</h6><div style="height:320px"><canvas id="chTop"></canvas></div><div id="topEmpty" class="text-center text-secondary py-5 d-none">ยังไม่มีข้อมูลการขาย</div></div></div></div>
  <div class="col-lg-5"><div class="card stat-card h-100"><div class="card-body"><h6 class="fw-bold">ยอดขายแยกตามหมวดหมู่</h6><div style="height:320px"><canvas id="chCat"></canvas></div><div id="catEmpty" class="text-center text-secondary py-5 d-none">ยังไม่มีข้อมูลการขาย</div></div></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const API = '<?= url('api/chart_data.php') ?>', fmt = n => '฿' + Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });
Chart.defaults.font.family = "'Sarabun','Segoe UI',Tahoma,sans-serif"; Chart.defaults.maintainAspectRatio = false;
const palette = ['#1d4ed8', '#0ea5e9', '#64748b', '#22c55e', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6'];
let chSales, chOrders;
async function get(q) { const r = await fetch(API + '?' + q); return r.json(); }
async function loadSales(p) {
  const d = await get('type=sales&period=' + p);
  chSales?.destroy(); chOrders?.destroy();
  chSales = new Chart(document.getElementById('chSales'), { type: 'bar', data: { labels: d.labels, datasets: [{ label: 'ยอดขาย (฿)', data: d.sales, backgroundColor: '#1d4ed8', borderRadius: 4 }] },
    options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => fmt(c.parsed.y) } } }, scales: { y: { beginAtZero: true, ticks: { callback: v => fmt(v) } } } } });
  chOrders = new Chart(document.getElementById('chOrders'), { type: 'line', data: { labels: d.labels, datasets: [{ label: 'จำนวนคำสั่งซื้อ', data: d.orders, borderColor: '#0ea5e9', backgroundColor: 'rgba(14,165,233,.15)', fill: true, tension: .3 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
}
document.querySelectorAll('#periodBtns button').forEach(b => b.onclick = () => { document.querySelectorAll('#periodBtns button').forEach(x => x.className = 'btn btn-outline-primary'); b.className = 'btn btn-primary'; loadSales(b.dataset.p); });
(async () => {
  loadSales('daily');
  const t = await get('type=top_products');
  if (!t.labels.length) { document.getElementById('chTop').parentNode.classList.add('d-none'); document.getElementById('topEmpty').classList.remove('d-none'); }
  else new Chart(document.getElementById('chTop'), { type: 'bar', data: { labels: t.labels, datasets: [{ data: t.values, backgroundColor: '#1d4ed8', borderRadius: 4 }] }, options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } } });
  const c = await get('type=category');
  if (!c.labels.length) { document.getElementById('chCat').parentNode.classList.add('d-none'); document.getElementById('catEmpty').classList.remove('d-none'); }
  else new Chart(document.getElementById('chCat'), { type: 'doughnut', data: { labels: c.labels, datasets: [{ data: c.values, backgroundColor: palette }] }, options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: x => x.label + ': ' + fmt(x.parsed) } } } } });
})();
</script>
<?php else: ?>
<div class="card stat-card mt-4"><div class="card-header bg-white fw-bold">งานล่าสุดที่ได้รับมอบหมาย</div><div class="table-responsive"><table class="table align-middle mb-0"><tbody>
  <?php foreach ($mine as $o): ?><tr><td><a class="fw-bold text-decoration-none" href="<?= url('admin/order_detail.php?id=' . (int)$o['id']) ?>"><?= e($o['order_no']) ?></a></td><td><?= e($o['recipient_name']) ?></td><td><?= status_badge($o['status']) ?></td><td class="text-end"><?= money($o['total']) ?></td></tr><?php endforeach; ?>
  <?php if (!$mine): ?><tr><td class="text-center text-secondary py-4">ยังไม่มีงานที่ได้รับมอบหมาย</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
