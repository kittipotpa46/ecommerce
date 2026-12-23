<?php
/**
 * สร้างคำสั่งซื้อจากตะกร้า — ทั้งหมดอยู่ใน Transaction เดียว:
 * ตรวจตะกร้า/คูปอง → สร้างคำสั่งซื้อ+รายการ → ตัดสต็อก (ล็อกแถว ห้ามติดลบ) → payments/shipping/ประวัติ → ล้างตะกร้า
 * ถ้าขั้นตอนใดล้มเหลว ทุกอย่างจะถูกย้อนกลับ (rollback) แล้วโยน RuntimeException พร้อมข้อความภาษาไทย
 * $addr: [recipient_name, phone, address_line, subdistrict, district, province, postcode]
 */
function place_order(PDO $pdo, array $user, array $addr, bool $saveAddr, string $method, string $pay, string $note, ?string $couponCode): string {
    $uid = (int)$user['id'];
    $pdo->beginTransaction();
    try {
        $items = cart_detail($pdo, $uid);
        if (!$items) throw new RuntimeException('ตะกร้าสินค้าว่างเปล่า');
        foreach ($items as $it) if ($it['issue']) throw new RuntimeException($it['name'] . ': ' . $it['issue']);
        // ล็อกสต็อกตามลำดับเดียวกันเสมอ เพื่อลดโอกาสเกิด deadlock
        usort($items, fn($a, $b) => [$a['product_id'], (int)$a['variant_id']] <=> [$b['product_id'], (int)$b['variant_id']]);

        $subtotal = round(array_sum(array_column($items, 'line')), 2);
        $discount = 0.0; $coupon = null;
        if ($couponCode) {
            $r = coupon_check($pdo, $couponCode, $subtotal, $uid, true);
            if (!$r['ok']) throw new RuntimeException('คูปอง: ' . $r['message']);
            $coupon = $r['coupon']; $discount = (float)$r['discount'];
        }
        $fee = shipping_fee($method, $subtotal - $discount);
        $total = round($subtotal - $discount + $fee, 2);
        $status = $pay === 'cod' ? 'pending_verify' : 'pending_payment';
        $addrText = trim(implode(' ', array_filter([$addr['address_line'], $addr['subdistrict'], $addr['district'], $addr['province'], $addr['postcode']])));

        if ($saveAddr) {
            $n = $pdo->prepare("SELECT COUNT(*) FROM user_addresses WHERE user_id=?"); $n->execute([$uid]);
            $pdo->prepare("INSERT INTO user_addresses (user_id, recipient_name, phone, address_line, subdistrict, district, province, postcode, is_default) VALUES (?,?,?,?,?,?,?,?,?)")
                ->execute([$uid, $addr['recipient_name'], $addr['phone'], $addr['address_line'], $addr['subdistrict'], $addr['district'], $addr['province'], $addr['postcode'], (int)$n->fetchColumn() === 0 ? 1 : 0]);
        }

        $pdo->prepare("INSERT INTO orders (order_no, user_id, recipient_name, recipient_phone, shipping_address, subtotal, discount, shipping_fee, total, coupon_id, payment_method, status, note)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute(['TMP-' . bin2hex(random_bytes(8)), $uid, $addr['recipient_name'], $addr['phone'], $addrText, $subtotal, $discount, $fee, $total, $coupon['id'] ?? null, $pay, $status, $note ?: null]);
        $orderId = (int)$pdo->lastInsertId();
        $orderNo = 'ORD' . date('ymd') . str_pad((string)$orderId, 5, '0', STR_PAD_LEFT);
        $pdo->prepare("UPDATE orders SET order_no=? WHERE id=?")->execute([$orderNo, $orderId]);

        $ins = $pdo->prepare("INSERT INTO order_items (order_id, product_id, variant_id, product_name, variant_label, unit_price, quantity, line_total) VALUES (?,?,?,?,?,?,?,?)");
        foreach ($items as $it) {
            $label = $it['variant_id'] ? $it['variant_name'] . ': ' . $it['variant_value'] : null;
            $ins->execute([$orderId, $it['product_id'], $it['variant_id'], $it['name'], $label, $it['unit'], $it['quantity'], $it['line']]);
            stock_adjust($pdo, (int)$it['product_id'], $it['variant_id'] ? (int)$it['variant_id'] : null, -(int)$it['quantity'], 'sale', $orderId, 'คำสั่งซื้อ ' . $orderNo, $uid);
            $pdo->prepare("UPDATE products SET sold_count = sold_count + ? WHERE id=?")->execute([$it['quantity'], $it['product_id']]);
        }

        $pdo->prepare("INSERT INTO payments (order_id, method, amount, status) VALUES (?,?,?,'pending')")->execute([$orderId, $pay, $total]);
        $svc = shipping_options()[$method]['label'] ?? $method;
        $pdo->prepare("INSERT INTO shipping (order_id, carrier, status) VALUES (?,?, 'pending')")->execute([$orderId, $svc]);
        if ($coupon) {
            $pdo->prepare("INSERT INTO coupon_usages (coupon_id, user_id, order_id) VALUES (?,?,?)")->execute([$coupon['id'], $uid, $orderId]);
            $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id=?")->execute([$coupon['id']]);
        }
        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, changed_by) VALUES (?,?,?,?)")
            ->execute([$orderId, $status, $pay === 'cod' ? 'สร้างคำสั่งซื้อ (เก็บเงินปลายทาง) รอยืนยัน' : 'สร้างคำสั่งซื้อ รอชำระเงิน', $uid]);
        $pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON c.id=ci.cart_id WHERE c.user_id=?")->execute([$uid]);
        $pdo->prepare("INSERT INTO notifications (user_id, title, message, link) VALUES (?,?,?,?)")
            ->execute([$uid, 'สั่งซื้อสำเร็จ', "คำสั่งซื้อ $orderNo ยอด " . money($total), 'frontend/order_success.php?no=' . $orderNo]);
        notify_admins($pdo, 'มีคำสั่งซื้อใหม่', "$orderNo ยอด " . money($total), 'admin/orders.php');

        $pdo->commit();
        return $orderNo;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

/* ======================================================================
 * สถานะคำสั่งซื้อ / การชำระเงิน / PromptPay  (โมดูล 6)
 * ====================================================================== */
function order_status_map(): array {
    return [
        'pending_payment' => ['รอชำระเงิน', 'warning'], 'pending_verify' => ['รอตรวจสอบการชำระเงิน', 'info'],
        'paid' => ['ชำระเงินแล้ว', 'primary'], 'preparing' => ['กำลังเตรียมสินค้า', 'primary'],
        'shipped' => ['จัดส่งแล้ว', 'info'], 'delivered' => ['จัดส่งสำเร็จ', 'success'],
        'cancelled' => ['ยกเลิก', 'secondary'], 'returned' => ['คืนสินค้า / คืนเงิน', 'danger'],
    ];
}
function status_badge(string $s): string {
    $m = order_status_map()[$s] ?? [$s, 'secondary'];
    return '<span class="badge bg-' . $m[1] . ($m[1] === 'warning' ? ' text-dark' : '') . '">' . e($m[0]) . '</span>';
}
const ORDER_FLOW = [
    'pending_payment' => ['pending_verify', 'paid', 'cancelled'],
    'pending_verify'  => ['pending_payment', 'paid', 'preparing', 'cancelled'],
    'paid'            => ['preparing', 'cancelled'],
    'preparing'       => ['shipped', 'cancelled'],
    'shipped'         => ['delivered', 'returned'],
    'delivered'       => ['returned'],
    'cancelled'       => [], 'returned' => [],
];
// สถานะที่แต่ละบทบาทเลือกเปลี่ยนได้ (ใช้ทั้งแสดงปุ่มและตรวจฝั่งเซิร์ฟเวอร์)
const ROLE_TARGETS = ['customer' => ['cancelled', 'delivered', 'pending_verify'], 'staff' => ['pending_payment', 'paid', 'preparing', 'shipped']];

function order_next_statuses(array $order, string $role): array {
    $out = [];
    foreach (ORDER_FLOW[$order['status']] ?? [] as $s) {
        if ($s === 'pending_verify') continue;                                        // ระบบเปลี่ยนให้เองตอนลูกค้าแนบสลิป
        if ($order['status'] === 'pending_verify' && $s === 'preparing' && $order['payment_method'] !== 'cod') continue;
        if (isset(ROLE_TARGETS[$role]) && !in_array($s, ROLE_TARGETS[$role], true)) continue;
        $out[] = $s;
    }
    return $out;
}
function can_manage_order(array $user, array $order): bool {
    if (in_array($user['role'], ['super_admin', 'admin'], true)) return true;
    return $user['role'] === 'staff' && (int)$order['assigned_staff_id'] === (int)$user['id'];
}

/** เปลี่ยนสถานะ + ผลข้างเคียงทั้งหมด (คืนสต็อก/คืนคูปอง/อัปเดตการชำระเงินและจัดส่ง/ประวัติ/แจ้งเตือน) */
function change_order_status(PDO $pdo, int $orderId, string $new, ?string $note, array $actor): void {
    $map = order_status_map();
    if (!isset($map[$new])) throw new RuntimeException('สถานะไม่ถูกต้อง');
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM orders WHERE id=? FOR UPDATE"); $st->execute([$orderId]); $o = $st->fetch();
        if (!$o) throw new RuntimeException('ไม่พบคำสั่งซื้อ');
        $cur = $o['status'];
        if ($cur === $new) { if ($own) $pdo->commit(); return; }
        if (!in_array($new, ORDER_FLOW[$cur] ?? [], true)) throw new RuntimeException('ไม่สามารถเปลี่ยนสถานะจาก “' . $map[$cur][0] . '” เป็น “' . $map[$new][0] . '” ได้');
        if (isset(ROLE_TARGETS[$actor['role']]) && !in_array($new, ROLE_TARGETS[$actor['role']], true)) throw new RuntimeException('คุณไม่มีสิทธิ์เปลี่ยนเป็นสถานะนี้');
        if ($cur === 'pending_verify' && $new === 'preparing' && $o['payment_method'] !== 'cod') throw new RuntimeException('ต้องยืนยันการชำระเงินก่อน');
        $uid = (int)$actor['id']; $vb = $actor['role'] === 'customer' ? null : $uid;

        if ($new === 'shipped') {
            $t = $pdo->prepare("SELECT tracking_no FROM shipping WHERE order_id=?"); $t->execute([$orderId]);
            if (trim((string)$t->fetchColumn()) === '') throw new RuntimeException('กรุณาบันทึกเลขพัสดุก่อนเปลี่ยนเป็น “จัดส่งแล้ว”');
        }
        $skipped = [];
        if ($new === 'cancelled' || $new === 'returned') {            // คืนสต็อก + ลด sold_count
            $its = $pdo->prepare("SELECT * FROM order_items WHERE order_id=?"); $its->execute([$orderId]);
            foreach ($its->fetchAll() as $it) {
                $vid = $it['variant_id'] ? (int)$it['variant_id'] : null;
                try {
                    if ($vid) { $ex = $pdo->prepare("SELECT 1 FROM product_variants WHERE id=?"); $ex->execute([$vid]); if (!$ex->fetch()) throw new RuntimeException('ตัวเลือกถูกลบแล้ว'); }
                    stock_adjust($pdo, (int)$it['product_id'], $vid, (int)$it['quantity'], $new === 'cancelled' ? 'cancel_return' : 'refund_return', $orderId, 'คืนสต็อก ' . $o['order_no'], $uid);
                    $pdo->prepare("UPDATE products SET sold_count=GREATEST(sold_count-?,0) WHERE id=?")->execute([$it['quantity'], $it['product_id']]);
                } catch (RuntimeException $ex) { $skipped[] = $it['product_name']; }
            }
        }
        if ($new === 'cancelled' && $o['coupon_id']) {                   // คืนสิทธิ์คูปอง
            $d = $pdo->prepare("DELETE FROM coupon_usages WHERE order_id=?"); $d->execute([$orderId]);
            if ($d->rowCount()) $pdo->prepare("UPDATE coupons SET used_count=GREATEST(used_count-1,0) WHERE id=?")->execute([$o['coupon_id']]);
        }
        if ($new === 'paid') $pdo->prepare("UPDATE payments SET status='confirmed', verified_by=?, verified_at=NOW(), paid_at=COALESCE(paid_at,NOW()) WHERE order_id=?")->execute([$vb, $orderId]);
        if ($new === 'delivered' && $o['payment_method'] === 'cod') $pdo->prepare("UPDATE payments SET status='confirmed', verified_by=?, verified_at=NOW(), paid_at=COALESCE(paid_at,NOW()) WHERE order_id=? AND status<>'confirmed'")->execute([$vb, $orderId]);
        if ($new === 'cancelled') $pdo->prepare("UPDATE payments SET status='rejected', reject_reason='คำสั่งซื้อถูกยกเลิก' WHERE order_id=? AND status IN ('pending','verifying')")->execute([$orderId]);
        if ($new === 'preparing') $pdo->prepare("UPDATE shipping SET status='preparing' WHERE order_id=?")->execute([$orderId]);
        if ($new === 'shipped') $pdo->prepare("UPDATE shipping SET status='shipped', shipped_at=COALESCE(shipped_at,NOW()) WHERE order_id=?")->execute([$orderId]);
        if ($new === 'delivered') $pdo->prepare("UPDATE shipping SET status='delivered', delivered_at=NOW() WHERE order_id=?")->execute([$orderId]);

        $pdo->prepare("UPDATE orders SET status=? WHERE id=?")->execute([$new, $orderId]);
        $histNote = trim(($note ?? '') . ($skipped ? ' (ไม่สามารถคืนสต็อก: ' . implode(', ', $skipped) . ')' : ''));
        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, changed_by) VALUES (?,?,?,?)")->execute([$orderId, $new, $histNote ?: null, $uid]);
        if ($actor['role'] !== 'customer') {
            $pdo->prepare("INSERT INTO notifications (user_id, title, message, link) VALUES (?,?,?,?)")
                ->execute([$o['user_id'], 'อัปเดตสถานะคำสั่งซื้อ', $o['order_no'] . ': ' . $map[$new][0] . ($note ? ' — ' . $note : ''), 'frontend/order_detail.php?no=' . $o['order_no']]);
        } elseif ($new === 'cancelled') {
            notify_admins($pdo, 'ลูกค้ายกเลิกคำสั่งซื้อ', $o['order_no'], 'admin/order_detail.php?id=' . $orderId);
        }
        if ($own) $pdo->commit();
    } catch (Throwable $ex) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

/** ตรวจสอบหลักฐานการชำระเงิน: อนุมัติ → "ชำระเงินแล้ว" / ปฏิเสธ → กลับเป็น "รอชำระเงิน" พร้อมเหตุผล */
function verify_payment(PDO $pdo, int $paymentId, bool $approve, ?string $reason, array $actor): void {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM payments WHERE id=? FOR UPDATE"); $st->execute([$paymentId]); $p = $st->fetch();
        if (!$p) throw new RuntimeException('ไม่พบรายการชำระเงิน');
        if ($p['status'] !== 'verifying') throw new RuntimeException('รายการนี้ไม่ได้อยู่ในสถานะรอตรวจสอบ');
        $uid = (int)$actor['id'];
        if ($approve) {
            $pdo->prepare("UPDATE payments SET status='confirmed', verified_by=?, verified_at=NOW() WHERE id=?")->execute([$uid, $paymentId]);
            change_order_status($pdo, (int)$p['order_id'], 'paid', 'ยืนยันการชำระเงิน', $actor);
        } else {
            $reason = trim((string)$reason);
            if ($reason === '') throw new RuntimeException('กรุณาระบุเหตุผลที่ปฏิเสธ');
            $pdo->prepare("UPDATE payments SET status='rejected', reject_reason=?, verified_by=?, verified_at=NOW() WHERE id=?")->execute([mb_substr($reason, 0, 255), $uid, $paymentId]);
            change_order_status($pdo, (int)$p['order_id'], 'pending_payment', 'ปฏิเสธหลักฐานการชำระเงิน: ' . $reason, $actor);
        }
        $pdo->commit();
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}

/* ---- PromptPay (มาตรฐาน EMVCo/Thai QR) ---- */
function crc16_ccitt(string $s): string {
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($s); $i < $n; $i++) { $crc ^= ord($s[$i]) << 8; for ($j = 0; $j < 8; $j++) { $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1); $crc &= 0xFFFF; } }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}
function promptpay_payload(string $target, float $amount): string {
    $t = preg_replace('/\D/', '', $target);
    if (strlen($t) === 10 && $t[0] === '0') { $t = '0066' . substr($t, 1); $sub = '01'; }
    elseif (strlen($t) === 13) $sub = '02';
    else return '';
    $tlv = fn($id, $v) => $id . str_pad((string)strlen($v), 2, '0', STR_PAD_LEFT) . $v;
    $p = $tlv('00', '01') . $tlv('01', '12') . $tlv('29', $tlv('00', 'A000000677010111') . $tlv($sub, $t))
       . $tlv('53', '764') . $tlv('54', number_format($amount, 2, '.', '')) . $tlv('58', 'TH') . '6304';
    return $p . crc16_ccitt($p);
}
function render_promptpay_qr(float $amount): string {
    $id = get_setting('promptpay_id', '');
    $payload = preg_match('/^0+$/', preg_replace('/\D/', '', $id)) ? '' : promptpay_payload($id, $amount);
    if ($payload === '') return '<div class="alert alert-warning small mb-0">ร้านค้ายังไม่ได้ตั้งค่าหมายเลข PromptPay กรุณาติดต่อร้านค้า</div>';
    return '<div class="text-center"><div id="qrbox" class="d-inline-block p-2 bg-white border rounded"></div><div class="small text-secondary mt-1">สแกนเพื่อชำระ ' . money($amount) . '</div></div>'
         . '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>'
         . '<script>new QRCode(document.getElementById("qrbox"),{text:' . json_encode($payload) . ',width:200,height:200,correctLevel:QRCode.CorrectLevel.M});</script>';
}
