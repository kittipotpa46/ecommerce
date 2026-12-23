<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/reports.php';
require_role('super_admin', 'admin');
header('Content-Type: application/json; charset=utf-8');
$pdo = db(); $type = $_GET['type'] ?? ''; $P = PAID_SQL;

if ($type === 'sales') {
    $period = $_GET['period'] ?? 'daily'; $keys = []; $labels = [];
    if ($period === 'monthly') { for ($i = 11; $i >= 0; $i--) { $t = strtotime(date('Y-m-01') . " -$i month"); $keys[] = date('Y-m', $t); $labels[] = date('m/Y', $t); } $col = "DATE_FORMAT(created_at,'%Y-%m')"; $start = $keys[0] . '-01'; }
    elseif ($period === 'yearly') { for ($i = 4; $i >= 0; $i--) { $y = (int)date('Y') - $i; $keys[] = (string)$y; $labels[] = (string)$y; } $col = 'YEAR(created_at)'; $start = $keys[0] . '-01-01'; }
    else { for ($i = 29; $i >= 0; $i--) { $t = strtotime("-$i day"); $keys[] = date('Y-m-d', $t); $labels[] = date('d/m', $t); } $col = 'DATE(created_at)'; $start = $keys[0]; }
    $st = $pdo->prepare("SELECT $col k, COUNT(*) n, COALESCE(SUM(CASE WHEN status IN $P THEN total END),0) s FROM orders WHERE created_at >= ? GROUP BY k"); $st->execute([$start]);
    $map = []; foreach ($st->fetchAll() as $r) $map[(string)$r['k']] = $r;
    echo json_encode(['labels' => $labels, 'sales' => array_map(fn($k) => (float)($map[$k]['s'] ?? 0), $keys), 'orders' => array_map(fn($k) => (int)($map[$k]['n'] ?? 0), $keys)], JSON_UNESCAPED_UNICODE); exit;
}
if ($type === 'top_products') {
    $r = $pdo->query("SELECT p.name, SUM(oi.quantity) q FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id WHERE o.status IN $P GROUP BY p.id ORDER BY q DESC LIMIT 10")->fetchAll();
    echo json_encode(['labels' => array_column($r, 'name'), 'values' => array_map('intval', array_column($r, 'q'))], JSON_UNESCAPED_UNICODE); exit;
}
if ($type === 'category') {
    $r = $pdo->query("SELECT COALESCE(c.name,'ไม่ระบุหมวด') name, SUM(oi.line_total) rev FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id LEFT JOIN categories c ON c.id=p.category_id WHERE o.status IN $P GROUP BY c.id ORDER BY rev DESC")->fetchAll();
    echo json_encode(['labels' => array_column($r, 'name'), 'values' => array_map('floatval', array_column($r, 'rev'))], JSON_UNESCAPED_UNICODE); exit;
}
http_response_code(400); echo json_encode(['error' => 'unknown type']);
