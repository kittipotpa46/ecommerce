<?php
/* ฟังก์ชันกลางของระบบ: แบ่งหน้า, หมวดหมู่, สต็อก, แจ้งเตือน */

function paginate(int $total, int $per, int $page): array {
    $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'per' => $per, 'offset' => ($page - 1) * $per, 'total' => $total];
}
function render_pagination(array $p): string {
    if ($p['pages'] <= 1) return '';
    $q = $_GET;
    $li = function (int $n, string $label, bool $active = false, bool $dis = false) use ($q) {
        $q['page'] = $n;
        return '<li class="page-item' . ($active ? ' active' : '') . ($dis ? ' disabled' : '') . '"><a class="page-link" href="?' . e(http_build_query($q)) . '">' . $label . '</a></li>';
    };
    $h = '<nav><ul class="pagination pagination-sm justify-content-center mb-0">';
    $h .= $li($p['page'] - 1, '&laquo;', false, $p['page'] <= 1);
    for ($i = max(1, $p['page'] - 2); $i <= min($p['pages'], $p['page'] + 2); $i++) $h .= $li($i, (string)$i, $i === $p['page']);
    $h .= $li($p['page'] + 1, '&raquo;', false, $p['page'] >= $p['pages']);
    return $h . '</ul></nav>';
}

function img_url(?string $path): string {
    if ($path) return url('assets/uploads/' . $path);
    return 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120"><rect width="100%" height="100%" fill="#e2e8f0"/><text x="50%" y="54%" font-size="14" fill="#94a3b8" text-anchor="middle">No image</text></svg>');
}
function remove_upload(?string $path): void {
    if ($path && is_file(UPLOAD_PATH . '/' . $path)) @unlink(UPLOAD_PATH . '/' . $path);
}

function make_slug(PDO $pdo, string $name, int $ignoreId = 0): string {
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    if ($base === '') $base = 'cat';
    $slug = $base; $i = 1;
    $st = $pdo->prepare("SELECT 1 FROM categories WHERE slug=? AND id<>?");
    while (true) {
        $st->execute([$slug, $ignoreId]);
        if (!$st->fetch()) return $slug;
        $slug = $base . '-' . (++$i);
    }
}
function category_options(PDO $pdo, int $sel = 0): string {
    $rows = $pdo->query("SELECT id, parent_id, name FROM categories ORDER BY sort_order, name")->fetchAll();
    $kids = []; $tops = [];
    foreach ($rows as $r) { if ($r['parent_id']) $kids[$r['parent_id']][] = $r; else $tops[] = $r; }
    $opt = fn($r, $label) => '<option value="' . (int)$r['id'] . '"' . ($sel === (int)$r['id'] ? ' selected' : '') . '>' . e($label) . '</option>';
    $h = '';
    foreach ($tops as $t) { $h .= $opt($t, $t['name']); foreach ($kids[$t['id']] ?? [] as $c) $h .= $opt($c, '— ' . $c['name']); }
    return $h;
}

function stock_badge(int $stock, int $min): string {
    if ($stock <= 0) return '<span class="badge bg-danger">หมด</span>';
    if ($stock <= $min) return '<span class="badge bg-warning text-dark">' . $stock . ' (ใกล้หมด)</span>';
    return '<span class="badge bg-success">' . $stock . '</span>';
}

function notify_admins(PDO $pdo, string $title, string $msg, ?string $link = null): void {
    $pdo->prepare("INSERT INTO notifications (user_id, title, message, link) SELECT id, ?, ?, ? FROM users WHERE role IN ('super_admin','admin') AND status='active'")
        ->execute([$title, $msg, $link]);
}

/**
 * เพิ่ม/ลดสต็อก (delta บวก = เข้า, ลบ = ออก) — "ต้องเรียกภายใน transaction ของผู้เรียก"
 * ล็อกแถวด้วย FOR UPDATE, ห้ามติดลบ, บันทึกประวัติ และแจ้งเตือนแอดมินเมื่อสินค้าใกล้หมด/หมด
 * คืนค่ายอดคงเหลือหลังปรับ (ของ variant ถ้าระบุ variant)
 */
function stock_adjust(PDO $pdo, int $productId, ?int $variantId, int $delta, string $type,
                      ?int $orderId = null, ?string $note = null, ?int $userId = null): int {
    $p = $pdo->prepare("SELECT id, name, stock, min_stock FROM products WHERE id=? FOR UPDATE");
    $p->execute([$productId]);
    $prod = $p->fetch();
    if (!$prod) throw new RuntimeException('ไม่พบสินค้า');
    $old = (int)$prod['stock'];

    if ($variantId) {
        $v = $pdo->prepare("SELECT stock FROM product_variants WHERE id=? AND product_id=? FOR UPDATE");
        $v->execute([$variantId, $productId]);
        $cur = $v->fetchColumn();
        if ($cur === false) throw new RuntimeException('ไม่พบตัวเลือกสินค้า');
        $balance = (int)$cur + $delta;
        if ($balance < 0) throw new RuntimeException('สต็อกไม่เพียงพอ: ' . $prod['name']);
        $pdo->prepare("UPDATE product_variants SET stock=? WHERE id=?")->execute([$balance, $variantId]);
        $s = $pdo->prepare("SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id=?");
        $s->execute([$productId]);
        $total = (int)$s->fetchColumn();
        $pdo->prepare("UPDATE products SET stock=? WHERE id=?")->execute([$total, $productId]);
    } else {
        $c = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id=?");
        $c->execute([$productId]);
        if ((int)$c->fetchColumn() > 0) throw new RuntimeException('สินค้านี้มีตัวเลือก กรุณาระบุตัวเลือก: ' . $prod['name']);
        $balance = $total = $old + $delta;
        if ($balance < 0) throw new RuntimeException('สต็อกไม่เพียงพอ: ' . $prod['name']);
        $pdo->prepare("UPDATE products SET stock=? WHERE id=?")->execute([$total, $productId]);
    }

    $pdo->prepare("INSERT INTO inventory_transactions (product_id, variant_id, type, quantity, balance_after, ref_order_id, note, created_by) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$productId, $variantId ?: null, $type, $delta, $balance, $orderId, $note, $userId]);

    $min = (int)$prod['min_stock'];
    if (($total <= $min && $old > $min) || ($total === 0 && $old > 0)) {
        notify_admins($pdo, $total === 0 ? 'สินค้าหมดสต็อก' : 'สินค้าใกล้หมด',
            $prod['name'] . ' คงเหลือ ' . $total . ' ชิ้น', 'admin/inventory.php?filter=' . ($total === 0 ? 'out' : 'low'));
    }
    return $balance;
}

/* ---------- ฟังก์ชันสำหรับหน้าร้าน ---------- */
function get_setting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) $cache = db()->query("SELECT setting_key, setting_value FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    return $cache[$key] ?? $default;
}
// ราคาต่อหน่วยที่ใช้จริง = (ราคาลด ถ้ามี ไม่งั้นราคาปกติ) + ราคาเพิ่มของตัวเลือก — ใช้ซ้ำในตะกร้าและ checkout
function unit_price(array $product, ?array $variant = null): float {
    $base = $product['sale_price'] !== null ? (float)$product['sale_price'] : (float)$product['price'];
    return $base + ($variant ? (float)$variant['extra_price'] : 0.0);
}
function cart_count(): int {
    $u = current_user();
    if (!$u) return 0;
    $st = db()->prepare("SELECT COALESCE(SUM(ci.quantity),0) FROM cart_items ci JOIN carts c ON c.id=ci.cart_id WHERE c.user_id=?");
    $st->execute([$u['id']]);
    return (int)$st->fetchColumn();
}

/* ---------- ตะกร้า / คูปอง / ค่าจัดส่ง ---------- */
function shipping_options(): array {
    return [
        'standard' => ['label' => 'ส่งธรรมดา (2–4 วันทำการ)', 'icon' => 'truck'],
        'express'  => ['label' => 'ส่งด่วน (1–2 วันทำการ)', 'icon' => 'truck-fast'],
    ];
}
function shipping_fee(string $method, float $afterDiscount): float {
    $std = (float)get_setting('shipping_fee_default', '50');
    $free = (float)get_setting('free_shipping_min', '1000');
    if ($method === 'express') return $std + (float)get_setting('shipping_express_extra', '50');
    return ($free > 0 && $afterDiscount >= $free) ? 0.0 : $std;
}

// รายการในตะกร้าพร้อมราคา/สต็อกปัจจุบัน และข้อความปัญหา (issue) ถ้าซื้อไม่ได้
function cart_detail(PDO $pdo, int $userId): array {
    $st = $pdo->prepare("SELECT ci.id AS item_id, ci.quantity, ci.product_id, ci.variant_id, p.name, p.sku, p.price, p.sale_price, p.status,
        p.stock AS p_stock, v.variant_name, v.variant_value, v.extra_price, v.stock AS v_stock,
        (SELECT image_path FROM product_images i WHERE i.product_id=p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS thumb
        FROM cart_items ci JOIN carts c ON c.id=ci.cart_id JOIN products p ON p.id=ci.product_id
        LEFT JOIN product_variants v ON v.id=ci.variant_id WHERE c.user_id=? ORDER BY ci.id");
    $st->execute([$userId]);
    $items = [];
    foreach ($st->fetchAll() as $r) {
        $avail = $r['variant_id'] ? (int)$r['v_stock'] : (int)$r['p_stock'];
        $r['avail'] = $avail;
        $r['unit'] = unit_price($r, $r['variant_id'] ? $r : null);
        $r['line'] = round($r['unit'] * (int)$r['quantity'], 2);
        $r['issue'] = null;
        if ($r['status'] !== 'active') $r['issue'] = 'สินค้านี้ปิดการขายแล้ว';
        elseif ($avail <= 0) $r['issue'] = 'สินค้าหมด';
        elseif ((int)$r['quantity'] > $avail) $r['issue'] = "คงเหลือเพียง $avail ชิ้น";
        $items[] = $r;
    }
    return $items;
}

// ตรวจคูปอง (ใช้ตอนแสดงผลและตอนสั่งซื้อจริง; $lock=true ล็อกแถวคูปองกันใช้เกินจำนวน)
function coupon_check(PDO $pdo, string $code, float $subtotal, int $userId, bool $lock = false): array {
    $fail = fn(string $m) => ['ok' => false, 'message' => $m];
    $code = strtoupper(trim($code));
    if ($code === '') return $fail('กรุณากรอกรหัสคูปอง');
    $st = $pdo->prepare("SELECT * FROM coupons WHERE code=?" . ($lock ? " FOR UPDATE" : ""));
    $st->execute([$code]); $c = $st->fetch();
    if (!$c || !$c['is_active']) return $fail('ไม่พบรหัสคูปอง หรือคูปองถูกปิดใช้งาน');
    if (time() < strtotime($c['start_date'])) return $fail('คูปองยังไม่เริ่มใช้งาน');
    if (time() > strtotime($c['end_date'])) return $fail('คูปองหมดอายุแล้ว');
    if ($c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses']) return $fail('คูปองถูกใช้ครบจำนวนแล้ว');
    if ($subtotal < (float)$c['min_order']) return $fail('ต้องมียอดสั่งซื้อขั้นต่ำ ' . money($c['min_order']) . ' จึงจะใช้คูปองนี้ได้');
    $u = $pdo->prepare("SELECT 1 FROM coupon_usages WHERE coupon_id=? AND user_id=? LIMIT 1"); $u->execute([$c['id'], $userId]);
    if ($u->fetch()) return $fail('คุณเคยใช้คูปองนี้แล้ว');
    $disc = $c['discount_type'] === 'percent' ? round($subtotal * (float)$c['discount_value'] / 100, 2) : min((float)$c['discount_value'], $subtotal);
    return ['ok' => true, 'message' => 'ใช้คูปองสำเร็จ', 'coupon' => $c, 'discount' => min($disc, $subtotal)];
}

function site_name(): string { return get_setting('shop_name', SITE_NAME); }
