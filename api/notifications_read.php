<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    db()->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$u['id']]);
}
$ref = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH) ?: '';
if (str_starts_with($ref, BASE_URL . '/')) { header('Location: ' . $ref); exit; }
redirect('admin/index.php');
