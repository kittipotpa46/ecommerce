<?php
/* ระบบรายงาน: นิยามรายงาน, สร้างข้อมูล, ส่งออก CSV / Excel(.xlsx) / หน้าพิมพ์ (บันทึกเป็น PDF ได้จากเบราว์เซอร์) */
const PAID_SQL = "('paid','preparing','shipped','delivered')";

function report_registry(): array {   // key => [ชื่อรายงาน, ใช้ช่วงวันที่หรือไม่]
    return [
        'sales_daily' => ['รายงานยอดขายรายวัน', true], 'sales_monthly' => ['รายงานยอดขายรายเดือน', true], 'sales_yearly' => ['รายงานยอดขายรายปี', true],
        'best_products' => ['รายงานสินค้าขายดี', true], 'worst_products' => ['รายงานสินค้าขายไม่ดี', true],
        'orders_count' => ['รายงานจำนวนคำสั่งซื้อ (ตามสถานะ)', true], 'sales_category' => ['รายงานยอดขายแยกตามหมวดหมู่', true],
        'stock' => ['รายงานสต็อกสินค้าคงเหลือ', false], 'low_stock' => ['รายงานสินค้าใกล้หมด/หมดสต็อก', false],
        'cancelled' => ['รายงานการยกเลิกคำสั่งซื้อ', true], 'returned' => ['รายงานการคืนสินค้า/คืนเงิน', true],
    ];
}

/** คืนค่า ['cols' => [[label, type, sum?]...], 'rows' => [[...]]]  type: text|int|money|date|datetime */
function build_report(PDO $pdo, string $key, string $from, string $to): array {
    $P = PAID_SQL; $a = [$from, $to]; $rows = [];
    $q = function (string $sql, array $args = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_NUM); };
    $salesCols = fn($first, $t) => [[$first, $t], ['จำนวนออเดอร์', 'int', true], ['ราคาสินค้า', 'money', true], ['ส่วนลด', 'money', true], ['ค่าจัดส่ง', 'money', true], ['ยอดขายสุทธิ', 'money', true]];
    switch ($key) {
        case 'sales_daily': case 'sales_monthly': case 'sales_yearly':
            $expr = ['sales_daily' => 'DATE(created_at)', 'sales_monthly' => "DATE_FORMAT(created_at,'%Y-%m')", 'sales_yearly' => 'YEAR(created_at)'][$key];
            $rows = $q("SELECT $expr k, COUNT(*), SUM(subtotal), SUM(discount), SUM(shipping_fee), SUM(total) FROM orders WHERE status IN $P AND DATE(created_at) BETWEEN ? AND ? GROUP BY k ORDER BY k DESC", $a);
            return ['cols' => $salesCols(['sales_daily' => 'วันที่', 'sales_monthly' => 'เดือน', 'sales_yearly' => 'ปี'][$key], $key === 'sales_daily' ? 'date' : 'text'), 'rows' => $rows];
        case 'best_products':
            $rows = $q("SELECT p.sku, p.name, SUM(oi.quantity) qty, SUM(oi.line_total) rev FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id
                        WHERE o.status IN $P AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY p.id ORDER BY qty DESC, rev DESC LIMIT 50", $a);
            return ['cols' => [['SKU', 'text'], ['สินค้า', 'text'], ['จำนวนที่ขาย', 'int', true], ['ยอดขาย', 'money', true]], 'rows' => $rows];
        case 'worst_products':
            $rows = $q("SELECT p.sku, p.name, COALESCE(s.qty,0) qty, COALESCE(s.rev,0) rev, p.stock FROM products p
                        LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) qty, SUM(oi.line_total) rev FROM order_items oi JOIN orders o ON o.id=oi.order_id
                                   WHERE o.status IN $P AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY oi.product_id) s ON s.product_id=p.id
                        WHERE p.status='active' ORDER BY qty ASC, p.stock DESC, p.name LIMIT 50", $a);
            return ['cols' => [['SKU', 'text'], ['สินค้า', 'text'], ['จำนวนที่ขาย', 'int', true], ['ยอดขาย', 'money', true], ['สต็อกคงเหลือ', 'int']], 'rows' => $rows];
        case 'orders_count':
            $cnt = [];
            foreach ($q("SELECT status, COUNT(*), COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status", $a) as $r) $cnt[$r[0]] = $r;
            foreach (order_status_map() as $s => [$lb]) $rows[] = [$lb, (int)($cnt[$s][1] ?? 0), (float)($cnt[$s][2] ?? 0)];
            return ['cols' => [['สถานะ', 'text'], ['จำนวนออเดอร์', 'int', true], ['มูลค่ารวม', 'money', true]], 'rows' => $rows];
        case 'sales_category':
            $rows = $q("SELECT COALESCE(c.name,'ไม่ระบุหมวด'), SUM(oi.quantity), SUM(oi.line_total) rev FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id
                        LEFT JOIN categories c ON c.id=p.category_id WHERE o.status IN $P AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY c.id ORDER BY rev DESC", $a);
            return ['cols' => [['หมวดหมู่', 'text'], ['จำนวนที่ขาย', 'int', true], ['ยอดขาย', 'money', true]], 'rows' => $rows];
        case 'stock': case 'low_stock':
            $w = $key === 'low_stock' ? "WHERE p.status='active' AND p.stock<=p.min_stock" : '';
            foreach ($q("SELECT p.sku, p.name, COALESCE(c.name,'-'), p.stock, p.min_stock FROM products p LEFT JOIN categories c ON c.id=p.category_id $w ORDER BY p.stock ASC, p.name") as $r)
                $rows[] = [$r[0], $r[1], $r[2], (int)$r[3], (int)$r[4], $r[3] <= 0 ? 'หมดสต็อก' : ($r[3] <= $r[4] ? 'ใกล้หมด' : 'ปกติ')];
            return ['cols' => [['SKU', 'text'], ['สินค้า', 'text'], ['หมวดหมู่', 'text'], ['คงเหลือ', 'int', true], ['ขั้นต่ำ', 'int'], ['สถานะ', 'text']], 'rows' => $rows];
        case 'cancelled': case 'returned':
            $st = $key === 'cancelled' ? 'cancelled' : 'returned'; $pm = ['bank_transfer' => 'โอนเงิน', 'promptpay' => 'PromptPay', 'cod' => 'COD'];
            foreach ($q("SELECT o.order_no, o.created_at, o.recipient_name, o.payment_method, o.total,
                         (SELECT note FROM order_status_history h WHERE h.order_id=o.id AND h.status=? ORDER BY h.id DESC LIMIT 1)
                         FROM orders o WHERE o.status=? AND DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.id DESC LIMIT 1000", [$st, $st, $from, $to]) as $r)
                $rows[] = [$r[0], $r[1], $r[2], $pm[$r[3]] ?? $r[3], (float)$r[4], $r[5] ?? ''];
            return ['cols' => [['เลขที่ออเดอร์', 'text'], ['วันที่สั่งซื้อ', 'datetime'], ['ผู้รับ', 'text'], ['ชำระเงิน', 'text'], ['ยอดรวม', 'money', true], ['หมายเหตุ', 'text']], 'rows' => $rows];
    }
    return ['cols' => [], 'rows' => []];
}

function report_cell($v, string $type): string {
    return match ($type) {
        'money' => number_format((float)$v, 2), 'int' => number_format((int)$v),
        'date' => $v ? date('d/m/Y', strtotime($v)) : '', 'datetime' => $v ? date('d/m/Y H:i', strtotime($v)) : '', default => e($v),
    };
}
function report_totals(array $rep): ?array {
    $has = false; $t = [];
    foreach ($rep['cols'] as $i => $c) { if (!empty($c[2])) { $has = true; $t[$i] = array_sum(array_map(fn($r) => (float)$r[$i], $rep['rows'])); } else $t[$i] = $i === 0 ? 'รวม' : ''; }
    return $has && $rep['rows'] ? $t : null;
}
// ค่าสำหรับไฟล์ส่งออก (ตัวเลขเป็นตัวเลข, วันที่เป็น dd/mm/yyyy)
function export_value($v, string $type) {
    return match ($type) { 'money' => round((float)$v, 2), 'int' => (int)$v, 'date' => $v ? date('d/m/Y', strtotime($v)) : '', 'datetime' => $v ? date('d/m/Y H:i', strtotime($v)) : '', default => (string)$v };
}
function export_matrix(array $rep): array {
    $m = [array_map(fn($c) => $c[0], $rep['cols'])];
    foreach ($rep['rows'] as $r) { $line = []; foreach ($rep['cols'] as $i => $c) $line[] = export_value($r[$i], $c[1]); $m[] = $line; }
    if ($t = report_totals($rep)) { $line = []; foreach ($rep['cols'] as $i => $c) $line[] = !empty($c[2]) ? export_value($t[$i], $c[1]) : $t[$i]; $m[] = $line; }
    return $m;
}
function export_csv(string $name, array $rep): void {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    echo "\xEF\xBB\xBF"; $out = fopen('php://output', 'w');
    foreach (export_matrix($rep) as $line) fputcsv($out, $line);
    fclose($out); exit;
}
function xlsx_col(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }
/** สร้างไฟล์ .xlsx จริง (ไม่ต้องใช้ไลบรารีภายนอก — ต้องเปิด extension zip ซึ่ง XAMPP เปิดไว้อยู่แล้ว) */
function export_xlsx(string $name, array $rep): void {
    if (!class_exists('ZipArchive')) { http_response_code(500); exit('ไม่พบ PHP extension "zip" — เปิด extension=zip ใน php.ini หรือใช้ CSV แทน'); }
    $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach (export_matrix($rep) as $ri => $line) {
        $sheet .= '<row r="' . ($ri + 1) . '">';
        foreach ($line as $ci => $v) { $ref = xlsx_col($ci) . ($ri + 1);
            $sheet .= is_int($v) || is_float($v) ? "<c r=\"$ref\"><v>$v</v></c>" : "<c r=\"$ref\" t=\"inlineStr\"><is><t>" . $x($v) . "</t></is></c>"; }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx'); $zip = new ZipArchive(); $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet); $zip->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . $name . '.xlsx"'); header('Content-Length: ' . filesize($tmp));
    readfile($tmp); unlink($tmp); exit;
}
