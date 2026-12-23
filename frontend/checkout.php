<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$user = require_login(); $uid = (int)$user['id']; $pdo = db();

$items = cart_detail($pdo, $uid);
if (!$items) { flash('warning', 'ตะกร้าสินค้าว่างเปล่า'); redirect('frontend/cart.php'); }
foreach ($items as $it) if ($it['issue']) { flash('warning', $it['name'] . ': ' . $it['issue']); redirect('frontend/cart.php'); }
$subtotal = round(array_sum(array_column($items, 'line')), 2);

$couponCode = $_SESSION['coupon_code'] ?? ''; $discount = 0.0;
if ($couponCode) {
    $r = coupon_check($pdo, $couponCode, $subtotal, $uid);
    if ($r['ok']) $discount = (float)$r['discount']; else { unset($_SESSION['coupon_code']); $couponCode = ''; flash('warning', 'คูปองถูกยกเลิก: ' . $r['message']); }
}
$ad = $pdo->prepare("SELECT * FROM user_addresses WHERE user_id=? ORDER BY is_default DESC, id DESC"); $ad->execute([$uid]); $addresses = $ad->fetchAll();

$errors = []; $f = $_POST + ['address_id' => $addresses ? (int)$addresses[0]['id'] : 0, 'shipping_method' => 'standard', 'payment_method' => 'bank_transfer', 'note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $addrId = (int)($_POST['address_id'] ?? 0); $method = $_POST['shipping_method'] ?? ''; $pay = $_POST['payment_method'] ?? '';
    $note = mb_substr(trim($_POST['note'] ?? ''), 0, 255); $addr = null; $save = false;
    if (!isset(shipping_options()[$method])) $errors[] = 'กรุณาเลือกวิธีจัดส่ง';
    if (!in_array($pay, ['bank_transfer', 'promptpay', 'cod'], true)) $errors[] = 'กรุณาเลือกช่องทางชำระเงิน';
    if ($addrId) {
        $s = $pdo->prepare("SELECT * FROM user_addresses WHERE id=? AND user_id=?"); $s->execute([$addrId, $uid]); $addr = $s->fetch();
        if (!$addr) $errors[] = 'ไม่พบที่อยู่จัดส่งที่เลือก';
    } else {
        $addr = [];
        foreach (['recipient_name', 'phone', 'address_line', 'subdistrict', 'district', 'province', 'postcode'] as $k) $addr[$k] = trim($_POST[$k] ?? '');
        if (mb_strlen($addr['recipient_name']) < 2) $errors[] = 'กรุณากรอกชื่อผู้รับ';
        if (!preg_match('/^[0-9\-]{9,15}$/', $addr['phone'])) $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
        if ($addr['address_line'] === '' || $addr['province'] === '') $errors[] = 'กรุณากรอกที่อยู่และจังหวัด';
        if (!preg_match('/^\d{5}$/', $addr['postcode'])) $errors[] = 'รหัสไปรษณีย์ต้องเป็นตัวเลข 5 หลัก';
        $save = !empty($_POST['save_address']);
    }
    if (!$errors) {
        try {
            $orderNo = place_order($pdo, $user, $addr, $save, $method, $pay, $note, $couponCode ?: null);
            unset($_SESSION['coupon_code']);
            redirect('frontend/order_success.php?no=' . urlencode($orderNo));
        } catch (RuntimeException $ex) {
            flash('danger', $ex->getMessage()); redirect('frontend/cart.php');
        } catch (Throwable $ex) {
            $errors[] = APP_DEBUG ? $ex->getMessage() : 'เกิดข้อผิดพลาดในการสั่งซื้อ กรุณาลองใหม่';
        }
    }
}
$std = (float)get_setting('shipping_fee_default', '50'); $extra = (float)get_setting('shipping_express_extra', '50'); $freeMin = (float)get_setting('free_shipping_min', '1000');
$pageTitle = 'ชำระเงิน';
require __DIR__ . '/../includes/frontend_header.php';
$payOpts = ['bank_transfer' => ['โอนเงินผ่านธนาคาร', 'building-columns'], 'promptpay' => ['QR Code PromptPay', 'qrcode'], 'cod' => ['เก็บเงินปลายทาง (COD)', 'hand-holding-dollar']];
?>
<div class="container py-4">
  <h4 class="mb-3"><i class="fa-solid fa-credit-card me-2 text-brand"></i>ชำระเงิน</h4>
  <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" data-once><?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm mb-3"><div class="card-header bg-white fw-bold">1. ที่อยู่จัดส่ง</div><div class="card-body">
        <?php foreach ($addresses as $a): ?>
          <div class="form-check border rounded p-2 ps-5 mb-2"><input class="form-check-input" type="radio" name="address_id" id="ad<?= (int)$a['id'] ?>" value="<?= (int)$a['id'] ?>" <?= (int)$f['address_id'] === (int)$a['id'] ? 'checked' : '' ?>>
            <label class="form-check-label w-100" for="ad<?= (int)$a['id'] ?>"><strong><?= e($a['recipient_name']) ?></strong> <?= $a['is_default'] ? '<span class="badge bg-primary">หลัก</span>' : '' ?> · <?= e($a['phone']) ?><div class="small text-secondary"><?= e(trim($a['address_line'] . ' ' . $a['subdistrict'] . ' ' . $a['district'] . ' ' . $a['province'] . ' ' . $a['postcode'])) ?></div></label></div>
        <?php endforeach; ?>
        <div class="form-check border rounded p-2 ps-5 mb-2"><input class="form-check-input" type="radio" name="address_id" id="adNew" value="0" <?= (int)$f['address_id'] === 0 ? 'checked' : '' ?>><label class="form-check-label w-100" for="adNew"><i class="fa fa-plus me-1"></i>ใช้ที่อยู่ใหม่</label></div>
        <div id="newAddr" class="row g-2 mt-1">
          <div class="col-md-6"><input name="recipient_name" class="form-control" placeholder="ชื่อผู้รับ *" data-req value="<?= e($f['recipient_name'] ?? '') ?>"></div>
          <div class="col-md-6"><input name="phone" class="form-control" placeholder="เบอร์โทร *" data-req value="<?= e($f['phone'] ?? '') ?>"></div>
          <div class="col-12"><input name="address_line" class="form-control" placeholder="บ้านเลขที่ ถนน ซอย *" data-req value="<?= e($f['address_line'] ?? '') ?>"></div>
          <div class="col-md-6"><input name="subdistrict" class="form-control" placeholder="ตำบล/แขวง" value="<?= e($f['subdistrict'] ?? '') ?>"></div>
          <div class="col-md-6"><input name="district" class="form-control" placeholder="อำเภอ/เขต" value="<?= e($f['district'] ?? '') ?>"></div>
          <div class="col-md-6"><input name="province" class="form-control" placeholder="จังหวัด *" data-req value="<?= e($f['province'] ?? '') ?>"></div>
          <div class="col-md-6"><input name="postcode" class="form-control" placeholder="รหัสไปรษณีย์ *" maxlength="5" data-req value="<?= e($f['postcode'] ?? '') ?>"></div>
          <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="save_address" value="1" id="saveAddr" checked><label class="form-check-label" for="saveAddr">บันทึกที่อยู่นี้ไว้ใช้ครั้งต่อไป</label></div></div>
        </div>
      </div></div>

      <div class="card border-0 shadow-sm mb-3"><div class="card-header bg-white fw-bold">2. วิธีจัดส่ง</div><div class="card-body">
        <?php foreach (shipping_options() as $k => $o): ?>
          <div class="form-check border rounded p-2 ps-5 mb-2"><input class="form-check-input" type="radio" name="shipping_method" id="sh_<?= $k ?>" value="<?= $k ?>" <?= $f['shipping_method'] === $k ? 'checked' : '' ?>>
            <label class="form-check-label w-100" for="sh_<?= $k ?>"><i class="fa-solid fa-<?= $o['icon'] ?> me-2"></i><?= e($o['label']) ?></label></div>
        <?php endforeach; ?></div></div>

      <div class="card border-0 shadow-sm mb-3"><div class="card-header bg-white fw-bold">3. ช่องทางชำระเงิน</div><div class="card-body">
        <?php foreach ($payOpts as $k => [$lb, $ic]): ?>
          <div class="form-check border rounded p-2 ps-5 mb-2"><input class="form-check-input" type="radio" name="payment_method" id="pm_<?= $k ?>" value="<?= $k ?>" <?= $f['payment_method'] === $k ? 'checked' : '' ?>>
            <label class="form-check-label w-100" for="pm_<?= $k ?>"><i class="fa-solid fa-<?= $ic ?> me-2"></i><?= e($lb) ?></label></div>
        <?php endforeach; ?>
        <div class="form-text">โอนเงิน/PromptPay: แนบหลักฐานการโอนได้หลังสั่งซื้อ · ระบบจะตัดสต็อกให้ทันทีที่สั่งซื้อ</div>
        <textarea name="note" class="form-control mt-3" rows="2" maxlength="255" placeholder="หมายเหตุถึงร้านค้า (ถ้ามี)"><?= e($f['note']) ?></textarea>
      </div></div>
    </div>

    <div class="col-lg-4"><div class="card border-0 shadow-sm position-sticky" style="top:80px"><div class="card-body">
      <h6 class="fw-bold">สรุปรายการสั่งซื้อ</h6>
      <?php foreach ($items as $it): ?><div class="d-flex justify-content-between small mb-1"><span><?= e($it['name']) ?><?= $it['variant_id'] ? ' (' . e($it['variant_value']) . ')' : '' ?> × <?= (int)$it['quantity'] ?></span><span><?= money($it['line']) ?></span></div><?php endforeach; ?>
      <hr class="my-2">
      <div class="input-group input-group-sm mb-1"><input id="couponInput" class="form-control" placeholder="รหัสคูปอง" value="<?= e($couponCode) ?>"><button type="button" class="btn btn-outline-primary" id="btnCoupon">ใช้คูปอง</button></div>
      <div class="small mb-2" id="couponMsg"><?= $discount > 0 ? '<span class="text-success">ใช้คูปองแล้ว</span>' : '' ?></div>
      <div class="d-flex justify-content-between"><span>ราคาสินค้า</span><span><?= money($subtotal) ?></span></div>
      <div class="d-flex justify-content-between text-success"><span>ส่วนลด</span><span id="sumDiscount">-<?= money($discount) ?></span></div>
      <div class="d-flex justify-content-between"><span>ค่าจัดส่ง</span><span id="sumShip"></span></div>
      <hr><div class="d-flex justify-content-between fs-5 fw-bold"><span>ยอดชำระสุทธิ</span><span class="text-brand" id="sumTotal"></span></div>
      <button class="btn btn-primary w-100 mt-3" type="submit"><i class="fa fa-lock me-1"></i>ยืนยันคำสั่งซื้อ</button>
      <a href="<?= url('frontend/cart.php') ?>" class="btn btn-link btn-sm w-100">กลับไปแก้ไขตะกร้า</a>
    </div></div></div>
  </div></form>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const sub = <?= json_encode($subtotal) ?>, std = <?= json_encode($std) ?>, extra = <?= json_encode($extra) ?>, free = <?= json_encode($freeMin) ?>;
  let discount = <?= json_encode($discount) ?>;
  const $ = id => document.getElementById(id), fmt = n => '฿' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  function render() {
    const m = document.querySelector('input[name=shipping_method]:checked').value, after = sub - discount;
    const fee = m === 'express' ? std + extra : ((free > 0 && after >= free) ? 0 : std);
    $('sumDiscount').textContent = '-' + fmt(discount); $('sumShip').innerHTML = fee > 0 ? fmt(fee) : '<span class="text-success">ฟรี</span>'; $('sumTotal').textContent = fmt(after + fee);
  }
  document.querySelectorAll('input[name=shipping_method]').forEach(r => r.onchange = render);
  const toggleAddr = () => { const isNew = document.querySelector('input[name=address_id]:checked').value === '0';
    $('newAddr').classList.toggle('d-none', !isNew); $('newAddr').querySelectorAll('[data-req]').forEach(i => i.required = isNew); };
  document.querySelectorAll('input[name=address_id]').forEach(r => r.onchange = toggleAddr);
  $('btnCoupon').onclick = async () => {
    const fd = new FormData(); fd.append('action', 'apply'); fd.append('code', $('couponInput').value);
    try {
      const res = await fetch(document.body.dataset.api + 'coupon.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } });
      const j = await res.json();
      if (j.ok) { discount = j.discount; $('couponInput').value = j.code; $('couponMsg').innerHTML = '<span class="text-success"><i class="fa fa-circle-check me-1"></i>' + j.message + '</span>'; }
      else { discount = 0; $('couponMsg').innerHTML = '<span class="text-danger">' + j.message + '</span>'; }
      render();
    } catch (e) { showToast('เชื่อมต่อไม่สำเร็จ', 'danger'); }
  };
  toggleAddr(); render();
});
</script>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
