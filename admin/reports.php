<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/reports.php';
$allowedRoles = ['super_admin', 'admin']; $me = require_role(...$allowedRoles); $pdo = db();

$reg = report_registry(); $rk = $_GET['r'] ?? 'sales_daily'; if (!isset($reg[$rk])) $rk = 'sales_daily';
$ok = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d);
$from = $ok($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-29 day')); $to = $ok($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];
$rep = build_report($pdo, $rk, $from, $to); $dated = $reg[$rk][1];
$fname = 'report_' . $rk . ($dated ? "_{$from}_{$to}" : '_' . date('Y-m-d'));
$export = $_GET['export'] ?? '';
if ($export === 'csv') export_csv($fname, $rep);
if ($export === 'xlsx') export_xlsx($fname, $rep);
$totals = report_totals($rep);

if ($export === 'print') { ?>
<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title><?= e($reg[$rk][0]) ?></title>
<style>body{font-family:'Sarabun','Segoe UI',Tahoma,sans-serif;color:#1e293b;padding:24px;font-size:13px}h2{margin:0;color:#1e40af}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{padding:5px 8px;border:1px solid #cbd5e1}th{background:#f1f5f9}.r{text-align:right}.muted{color:#64748b}.no-print{margin-bottom:12px}@media print{.no-print{display:none}}</style></head>
<body onload="setTimeout(()=>window.print(),300)"><div class="no-print"><button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button> <span class="muted">เลือกปลายทาง “บันทึกเป็น PDF” ในหน้าต่างพิมพ์</span></div>
<h2><?= e(site_name()) ?> — <?= e($reg[$rk][0]) ?></h2><div class="muted"><?= $dated ? 'ช่วงวันที่ ' . e(date('d/m/Y', strtotime($from))) . ' – ' . e(date('d/m/Y', strtotime($to))) : 'ข้อมูล ณ ' . e(date('d/m/Y H:i')) ?> · พิมพ์โดย <?= e($me['full_name']) ?></div>
<table><thead><tr><?php foreach ($rep['cols'] as $c): ?><th class="<?= in_array($c[1], ['int', 'money']) ? 'r' : '' ?>"><?= e($c[0]) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($rep['rows'] as $r): ?><tr><?php foreach ($rep['cols'] as $i => $c): ?><td class="<?= in_array($c[1], ['int', 'money']) ? 'r' : '' ?>"><?= report_cell($r[$i], $c[1]) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if ($totals): ?><tr><?php foreach ($rep['cols'] as $i => $c): ?><th class="<?= in_array($c[1], ['int', 'money']) ? 'r' : '' ?>"><?= !empty($c[2]) ? report_cell($totals[$i], $c[1]) : e($totals[$i]) ?></th><?php endforeach; ?></tr><?php endif; ?>
</tbody></table></body></html>
<?php exit; }

$pageTitle = 'รายงานและวิเคราะห์'; $activeMenu = 'reports';
require __DIR__ . '/../includes/admin_header.php';
$qs = fn(array $extra) => '?' . http_build_query(array_merge(['r' => $rk, 'from' => $from, 'to' => $to], $extra));
?>
<div class="row g-3">
  <div class="col-lg-3"><div class="list-group shadow-sm"><?php foreach ($reg as $k => [$lb]): ?>
    <a class="list-group-item list-group-item-action <?= $k === $rk ? 'active' : '' ?>" href="<?= e('?r=' . $k . '&from=' . $from . '&to=' . $to) ?>"><?= e($lb) ?></a><?php endforeach; ?></div></div>
  <div class="col-lg-9">
    <div class="card stat-card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-end gap-2">
      <form class="d-flex flex-wrap gap-2 align-items-end"><input type="hidden" name="r" value="<?= e($rk) ?>">
        <?php if ($dated): ?><div><label class="form-label small mb-0">ตั้งแต่</label><input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm"></div>
          <div><label class="form-label small mb-0">ถึง</label><input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm"></div><button class="btn btn-primary btn-sm">แสดงรายงาน</button>
          <div class="btn-group btn-group-sm"><a class="btn btn-outline-secondary" href="?r=<?= e($rk) ?>&from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">วันนี้</a><a class="btn btn-outline-secondary" href="?r=<?= e($rk) ?>&from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">เดือนนี้</a><a class="btn btn-outline-secondary" href="?r=<?= e($rk) ?>&from=<?= date('Y-01-01') ?>&to=<?= date('Y-m-d') ?>">ปีนี้</a></div>
        <?php else: ?><span class="text-secondary small">รายงานนี้แสดงข้อมูลปัจจุบัน ไม่ต้องเลือกช่วงวันที่</span><?php endif; ?></form>
      <div class="btn-group btn-group-sm"><a class="btn btn-outline-success" href="<?= e($qs(['export' => 'xlsx'])) ?>"><i class="fa fa-file-excel me-1"></i>Excel</a><a class="btn btn-outline-primary" href="<?= e($qs(['export' => 'csv'])) ?>"><i class="fa fa-file-csv me-1"></i>CSV</a>
        <a class="btn btn-outline-danger" target="_blank" href="<?= e($qs(['export' => 'print'])) ?>"><i class="fa fa-file-pdf me-1"></i>PDF / พิมพ์</a></div></div></div>
    <div class="card stat-card"><div class="card-header bg-white fw-bold"><?= e($reg[$rk][0]) ?> <span class="text-secondary small fw-normal ms-2"><?= count($rep['rows']) ?> แถว</span></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><?php foreach ($rep['cols'] as $c): ?><th class="<?= in_array($c[1], ['int', 'money']) ? 'text-end' : '' ?>"><?= e($c[0]) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($rep['rows'] as $r): ?><tr><?php foreach ($rep['cols'] as $i => $c): ?><td class="<?= in_array($c[1], ['int', 'money']) ? 'text-end' : '' ?>"><?= report_cell($r[$i], $c[1]) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        <?php if (!$rep['rows']): ?><tr><td colspan="<?= count($rep['cols']) ?>" class="text-center text-secondary py-5">ไม่มีข้อมูลในช่วงที่เลือก</td></tr><?php endif; ?>
        <?php if ($totals): ?><tr class="table-light fw-bold"><?php foreach ($rep['cols'] as $i => $c): ?><td class="<?= in_array($c[1], ['int', 'money']) ? 'text-end' : '' ?>"><?= !empty($c[2]) ? report_cell($totals[$i], $c[1]) : e($totals[$i]) ?></td><?php endforeach; ?></tr><?php endif; ?></tbody></table></div></div>
    <div class="small text-secondary mt-2">“ยอดขาย” นับเฉพาะคำสั่งซื้อที่ชำระเงินแล้ว (ชำระเงินแล้ว / กำลังเตรียมสินค้า / จัดส่งแล้ว / จัดส่งสำเร็จ) ไม่รวมที่ยกเลิกหรือคืนสินค้า</div>
  </div></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
