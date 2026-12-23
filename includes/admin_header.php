<?php
require_once __DIR__ . '/bootstrap.php';
$user = require_role(...($allowedRoles ?? STAFF_ROLES));
$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$all = ['super_admin', 'admin', 'staff'];
// [key, ชื่อเมนู, ไอคอน, ไฟล์, บทบาทที่เห็น, พร้อมใช้งาน]
$menu = [
  ['dashboard', 'Dashboard', 'gauge', 'index.php', $all, true],
  ['products', 'สินค้า', 'box', 'products.php', ['super_admin','admin'], true],
  ['categories', 'หมวดหมู่', 'tags', 'categories.php', ['super_admin','admin'], true],
  ['inventory', 'สต็อกสินค้า', 'warehouse', 'inventory.php', ['super_admin','admin'], true],
  ['orders', 'คำสั่งซื้อ', 'receipt', 'orders.php', $all, true],
  ['payments', 'การชำระเงิน', 'money-check-dollar', 'payments.php', $all, true],
  ['shipping', 'การจัดส่ง', 'truck', 'shipping.php', $all, true],
  ['customers', 'ลูกค้า', 'users', 'customers.php', ['super_admin','admin'], true],
  ['coupons', 'โปรโมชั่น/คูปอง', 'ticket', 'coupons.php', ['super_admin','admin'], true],
  ['reports', 'รายงาน', 'chart-line', 'reports.php', ['super_admin','admin'], true],
  ['users', 'ผู้ใช้งานและสิทธิ์', 'user-shield', 'users.php', ['super_admin'], true],
  ['settings', 'ตั้งค่าระบบ', 'gear', 'settings.php', ['super_admin'], true],
];
$nUnread = (int)db()->query("SELECT COUNT(*) FROM notifications WHERE is_read=0 AND user_id=" . (int)$user['id'])->fetchColumn();
$nq = db()->prepare("SELECT title, message, link, is_read, created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 6");
$nq->execute([$user['id']]); $notes = $nq->fetchAll();
$roleLabel = ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'staff' => 'Staff'][$user['role']] ?? $user['role'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | Admin <?= e(site_name()) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="<?= url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="admin-body">
<aside class="admin-sidebar" id="sidebar">
  <div class="sidebar-brand"><i class="fa-solid fa-store me-2"></i>Admin Panel</div>
  <nav class="nav flex-column">
    <?php foreach ($menu as [$key, $label, $icon, $file, $roles, $ready]):
      if (!in_array($user['role'], $roles, true)) continue; ?>
      <?php if ($ready): ?>
        <a class="nav-link <?= $activeMenu === $key ? 'active' : '' ?>" href="<?= url('admin/' . $file) ?>"><i class="fa-solid fa-<?= $icon ?> fa-fw me-2"></i><?= e($label) ?></a>
      <?php else: ?>
        <span class="nav-link disabled" title="กำลังพัฒนาในโมดูลถัดไป"><i class="fa-solid fa-<?= $icon ?> fa-fw me-2"></i><?= e($label) ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
    <a class="nav-link mt-3 border-top" href="<?= url('frontend/index.php') ?>"><i class="fa-solid fa-arrow-up-right-from-square fa-fw me-2"></i>ดูหน้าร้าน</a>
  </nav>
</aside>
<div class="admin-main">
  <header class="admin-topbar">
    <button class="btn btn-outline-secondary btn-sm d-lg-none" onclick="document.getElementById('sidebar').classList.toggle('show')"><i class="fa fa-bars"></i></button>
    <h5 class="mb-0 ms-2"><?= e($pageTitle) ?></h5>
    <div class="ms-auto d-flex align-items-center gap-3">
      <div class="dropdown"><button class="btn btn-outline-secondary btn-sm position-relative" data-bs-toggle="dropdown" title="การแจ้งเตือน"><i class="fa-regular fa-bell"></i><?php if ($nUnread): ?><span class="badge bg-danger position-absolute top-0 start-100 translate-middle rounded-pill"><?= $nUnread ?></span><?php endif; ?></button>
        <div class="dropdown-menu dropdown-menu-end p-0" style="width:320px"><div class="list-group list-group-flush">
          <?php foreach ($notes as $n): ?><a class="list-group-item list-group-item-action <?= $n['is_read'] ? '' : 'bg-primary-subtle' ?>" href="<?= $n['link'] ? url($n['link']) : '#' ?>"><div class="fw-bold small"><?= e($n['title']) ?></div><div class="small text-secondary"><?= e($n['message']) ?></div></a><?php endforeach; ?>
          <?php if (!$notes): ?><div class="list-group-item text-secondary small">ไม่มีการแจ้งเตือน</div><?php endif; ?>
          <?php if ($nUnread): ?><form method="post" action="<?= url('api/notifications_read.php') ?>"><?= csrf_field() ?><button class="list-group-item list-group-item-action small text-center text-primary">ทำเครื่องหมายว่าอ่านทั้งหมด</button></form><?php endif; ?>
        </div></div></div>
      <span class="small text-secondary d-none d-sm-inline"><i class="fa-regular fa-user me-1"></i><?= e($user['full_name']) ?> <span class="badge bg-primary"><?= e($roleLabel) ?></span></span>
      <form method="post" action="<?= url('frontend/logout.php') ?>"><?= csrf_field() ?><button class="btn btn-outline-danger btn-sm"><i class="fa fa-right-from-bracket"></i> ออก</button></form>
    </div>
  </header>
  <div class="p-3 p-lg-4">
  <?php foreach (get_flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show"><?= e($f['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
  <?php endforeach; ?>
