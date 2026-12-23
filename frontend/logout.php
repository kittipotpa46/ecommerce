<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_verify(); logout_user(); session_start(); flash('success', 'ออกจากระบบเรียบร้อยแล้ว'); }
redirect('frontend/login.php');
