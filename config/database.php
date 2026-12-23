<?php
// ตั้งค่าฐานข้อมูล (ค่าเริ่มต้นของ XAMPP)
define('DB_HOST', 'localhost');
define('DB_NAME', 'ecommerce_db');
define('DB_USER', 'root');
define('DB_PASS', '');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $ex) {
            http_response_code(500);
            exit(APP_DEBUG ? 'เชื่อมต่อฐานข้อมูลไม่ได้: ' . htmlspecialchars($ex->getMessage())
                           : 'ระบบขัดข้อง กรุณาลองใหม่ภายหลัง');
        }
    }
    return $pdo;
}
