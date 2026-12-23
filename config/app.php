<?php
// ตั้งค่าทั่วไปของระบบ — แก้ BASE_URL ให้ตรงกับชื่อโฟลเดอร์ใน htdocs
define('BASE_URL', '/ecommerce');
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/assets/uploads');
define('SITE_NAME', 'My Shop');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);          // 2 MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);
define('APP_DEBUG', true);                            // ปิดเป็น false ตอนใช้งานจริง
date_default_timezone_set('Asia/Bangkok');
