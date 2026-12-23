<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
$type = $_GET['type'] ?? 'order'; $id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT o.*, u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?"); $st->execute([$id]); $o = $st->fetch();
if (!$o || !can_manage_order($me, $o)) { http_response_code(404); exit('ไม่พบข้อมูล'); }
$run = function (string $sql) use ($pdo, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s; };
$items = $run("SELECT * FROM order_items WHERE order_id=?")->fetchAll();
$pay = $run("SELECT * FROM payments WHERE order_id=?")->fetch(); $ship = $run("SELECT * FROM shipping WHERE order_id=?")->fetch();
if ($type === 'receipt' && (!$pay || $pay['status'] !== 'confirmed')) exit('ออกใบเสร็จได้เมื่อยืนยันการชำระเงินแล้วเท่านั้น');
$titles = ['order' => 'ใบสั่งซื้อ', 'receipt' => 'ใบเสร็จรับเงิน', 'label' => 'ใบปะหน้าพัสดุ'];
if (!isset($titles[$type])) $type = 'order';
$shop = get_setting('shop_name', SITE_NAME); $shopAddr = get_setting('shop_address', '');
?>
<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title><?= e($titles[$type]) ?> <?= e($o['order_no']) ?></title>
<style>body{font-family:'Sarabun','Segoe UI',Tahoma,sans-serif;color:#1e293b;margin:0;padding:24px;font-size:14px}.sheet{max-width:<?= $type === 'label' ? '420px' : '760px' ?>;margin:auto;<?= $type === 'label' ? 'border:2px solid #1e293b;padding:16px' : '' ?>}
h1{margin:0 0 4px;font-size:22px;color:#1e40af}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{padding:6px 8px;border-bottom:1px solid #cbd5e1;text-align:left}th{background:#f1f5f9}.r{text-align:right}.muted{color:#64748b}.big{font-size:18px;font-weight:700}
.no-print{margin-bottom:16px}@media print{.no-print{display:none}body{padding:0}}</style></head><body>
<div class="no-print sheet"><button onclick="window.print()">🖨 พิมพ์เอกสาร</button></div>
<div class="sheet">
<?php if ($type === 'label'): ?>
  <div class="muted">ผู้ส่ง</div><div><strong><?= e($shop) ?></strong><br><?= e($shopAddr) ?></div><hr>
  <div class="muted">ผู้รับ</div><div class="big"><?= e($o['recipient_name']) ?></div><div><?= e($o['recipient_phone']) ?></div><div style="font-size:16px;margin-top:4px"><?= e($o['shipping_address']) ?></div><hr>
  <div>ขนส่ง: <strong><?= e($ship['carrier'] ?? '-') ?></strong></div><div>เลขพัสดุ: <strong class="big"><?= e($ship['tracking_no'] ?: '-') ?></strong></div>
  <div>ออเดอร์: <?= e($o['order_no']) ?> · <?= count($items) ?> รายการ<?= $o['payment_method'] === 'cod' ? ' · <strong>เก็บเงินปลายทาง ' . money($o['total']) . '</strong>' : '' ?></div>
<?php else: ?>
  <div style="display:flex;justify-content:space-between"><div><h1><?= e($titles[$type]) ?></h1><div class="muted">เลขที่ <?= e($o['order_no']) ?></div><div class="muted">วันที่ <?= e(date('d/m/Y H:i', strtotime($type === 'receipt' ? ($pay['verified_at'] ?? $o['created_at']) : $o['created_at']))) ?></div></div>
    <div class="r"><strong><?= e($shop) ?></strong><br><span class="muted"><?= e($shopAddr) ?></span></div></div>
  <p><strong>ลูกค้า:</strong> <?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?><br><span class="muted"><?= e($o['shipping_address']) ?></span></p>
  <table><thead><tr><th>#</th><th>สินค้า</th><th class="r">ราคา</th><th class="r">จำนวน</th><th class="r">รวม</th></tr></thead><tbody>
  <?php foreach ($items as $n => $i): ?><tr><td><?= $n + 1 ?></td><td><?= e($i['product_name']) ?><?= $i['variant_label'] ? ' (' . e($i['variant_label']) . ')' : '' ?></td><td class="r"><?= money($i['unit_price']) ?></td><td class="r"><?= (int)$i['quantity'] ?></td><td class="r"><?= money($i['line_total']) ?></td></tr><?php endforeach; ?></tbody>
  <tfoot><tr><td colspan="4" class="r">ราคาสินค้า</td><td class="r"><?= money($o['subtotal']) ?></td></tr><tr><td colspan="4" class="r">ส่วนลด</td><td class="r">-<?= money($o['discount']) ?></td></tr>
    <tr><td colspan="4" class="r">ค่าจัดส่ง</td><td class="r"><?= money($o['shipping_fee']) ?></td></tr><tr><td colspan="4" class="r big">ยอดสุทธิ</td><td class="r big"><?= money($o['total']) ?></td></tr></tfoot></table>
  <?php if ($type === 'receipt'): ?><p class="muted">ชำระเงินแล้วโดย <?= ['bank_transfer' => 'โอนเงินผ่านธนาคาร', 'promptpay' => 'PromptPay', 'cod' => 'เก็บเงินปลายทาง'][$o['payment_method']] ?><?= $pay['paid_at'] ? ' เมื่อ ' . e(date('d/m/Y H:i', strtotime($pay['paid_at']))) : '' ?> — ขอบคุณที่ใช้บริการ</p><?php endif; ?>
<?php endif; ?></div></body></html>
