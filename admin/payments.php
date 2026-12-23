<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
$isAdmin = in_array($me['role'], ['super_admin', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    csrf_verify();
    if (!$isAdmin) { http_response_code(403); exit('403'); }
    $up = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    $pp = preg_replace('/\D/', '', $_POST['promptpay_id'] ?? '');
    if ($pp !== '' && !in_array(strlen($pp), [10, 13], true)) { flash('danger', 'PromptPay ต้องเป็นเบอร์โทร 10 หลัก หรือเลขบัตรประชาชน 13 หลัก'); }
    else {
        $up->execute(['bank_account', mb_substr(trim($_POST['bank_account'] ?? ''), 0, 255)]); $up->execute(['promptpay_id', $pp]);
        flash('success', 'บันทึกการตั้งค่าการชำระเงินแล้ว');
    }
    redirect('admin/payments.php');
}

$status = $_GET['status'] ?? 'verifying'; $q = trim($_GET['q'] ?? '');
$where = ["o.payment_method <> 'cod'"]; $args = [];
if ($me['role'] === 'staff') { $where[] = 'o.assigned_staff_id=?'; $args[] = $me['id']; }
if (in_array($status, ['pending', 'verifying', 'confirmed', 'rejected'], true)) { $where[] = 'p.status=?'; $args[] = $status; } else $status = '';
if ($q !== '') { $where[] = 'o.order_no LIKE ?'; $args[] = "%$q%"; }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN orders o ON o.id=p.order_id WHERE $W"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 12, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT p.*, o.order_no, o.recipient_name, o.id AS oid FROM payments p JOIN orders o ON o.id=p.order_id WHERE $W ORDER BY (p.status='verifying') DESC, p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $rows = $st->fetchAll();
$stLabel = ['pending' => ['รอชำระ', 'warning'], 'verifying' => ['รอตรวจสอบ', 'info'], 'confirmed' => ['ยืนยันแล้ว', 'success'], 'rejected' => ['ถูกปฏิเสธ', 'danger']];
$pageTitle = 'จัดการการชำระเงิน'; $activeMenu = 'payments';
require __DIR__ . '/../includes/admin_header.php';
$back = 'admin/payments.php' . ($status !== 'verifying' ? '?status=' . $status : '');
?>
<?php if ($isAdmin): ?><div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">ตั้งค่าช่องทางรับชำระเงิน</div><div class="card-body">
  <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
    <div class="col-md-6"><label class="form-label small mb-0">บัญชีธนาคาร (แสดงให้ลูกค้า)</label><input name="bank_account" class="form-control form-control-sm" value="<?= e(get_setting('bank_account')) ?>"></div>
    <div class="col-md-4"><label class="form-label small mb-0">PromptPay (เบอร์โทร 10 หลัก / บัตร ปชช. 13 หลัก)</label><input name="promptpay_id" class="form-control form-control-sm" value="<?= e(get_setting('promptpay_id')) ?>"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary btn-sm w-100">บันทึก</button></div></form></div></div><?php endif; ?>

<form class="row g-2 mb-3"><div class="col-md-4"><input name="q" class="form-control" placeholder="เลขที่ออเดอร์" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="status" class="form-select" onchange="this.form.submit()"><option value="">ทุกสถานะ</option><?php foreach ($stLabel as $k => [$lb]): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $lb ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">ค้นหา</button></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>ออเดอร์</th><th>วิธีชำระ</th><th class="text-end">ยอด</th><th>วัน-เวลาที่โอน</th><th>สลิป</th><th>สถานะ</th><th style="min-width:260px">การดำเนินการ</th></tr></thead><tbody>
  <?php foreach ($rows as $p): [$lb, $cl] = $stLabel[$p['status']]; ?>
    <tr><td><a class="fw-bold text-decoration-none" href="<?= url('admin/order_detail.php?id=' . (int)$p['oid']) ?>"><?= e($p['order_no']) ?></a><div class="small text-secondary"><?= e($p['recipient_name']) ?></div></td>
      <td class="small"><?= $p['method'] === 'promptpay' ? 'PromptPay' : 'โอนเงิน' ?></td><td class="text-end"><?= money($p['amount']) ?></td>
      <td class="small"><?= $p['paid_at'] ? e(date('d/m/Y H:i', strtotime($p['paid_at']))) : '—' ?></td>
      <td><?php if ($p['slip_image']): ?><a href="<?= e(img_url($p['slip_image'])) ?>" target="_blank"><img src="<?= e(img_url($p['slip_image'])) ?>" width="44" height="44" class="rounded border" style="object-fit:cover" alt=""></a><?php else: ?>—<?php endif; ?></td>
      <td><span class="badge bg-<?= $cl ?> <?= $cl === 'warning' ? 'text-dark' : '' ?>"><?= $lb ?></span><?= $p['reject_reason'] ? '<div class="small text-danger">' . e($p['reject_reason']) . '</div>' : '' ?></td>
      <td><?php if ($p['status'] === 'verifying'): ?><div class="d-flex gap-1">
        <form method="post" action="<?= url('admin/order_action.php') ?>" onsubmit="return confirm('ยืนยันว่าได้รับเงินครบถ้วน?')"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int)$p['oid'] ?>"><input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="action" value="pay_approve"><button class="btn btn-sm btn-success"><i class="fa fa-check"></i></button></form>
        <form method="post" action="<?= url('admin/order_action.php') ?>" class="flex-grow-1"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int)$p['oid'] ?>"><input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="action" value="pay_reject"><div class="input-group input-group-sm"><input name="reason" class="form-control" placeholder="เหตุผลที่ปฏิเสธ" required><button class="btn btn-outline-danger"><i class="fa fa-xmark"></i></button></div></form></div>
        <?php else: ?><span class="text-secondary small"><?= $p['verified_at'] ? 'ตรวจสอบเมื่อ ' . e(date('d/m/Y H:i', strtotime($p['verified_at']))) : '' ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-5">ไม่พบรายการ</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
