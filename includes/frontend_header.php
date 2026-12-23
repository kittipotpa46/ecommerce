<?php
require_once __DIR__ . '/bootstrap.php';
$user = current_user();
$navCats = db()->query("SELECT id, name FROM categories WHERE is_active=1 AND parent_id IS NULL ORDER BY sort_order, name")->fetchAll();
$cartN = cart_count();
$notifN = $user ? (int)db()->query("SELECT COUNT(*) FROM notifications WHERE is_read=0 AND user_id=" . (int)$user['id'])->fetchColumn() : 0;
$pageTitle = $pageTitle ?? SITE_NAME;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle) ?> | <?= e(site_name()) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="<?= url('assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100" data-api="<?= url('api/') ?>">
<nav class="navbar navbar-expand-lg navbar-dark bg-brand sticky-top shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold" href="<?= url('frontend/index.php') ?>"><i class="fa-solid fa-store me-2"></i><?= e(site_name()) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="<?= url('frontend/index.php') ?>">หน้าแรก</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= url('frontend/products.php') ?>">สินค้าทั้งหมด</a></li>
        <?php if ($navCats): ?><li class="nav-item dropdown"><a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">หมวดหมู่</a><ul class="dropdown-menu">
          <?php foreach ($navCats as $nc): ?><li><a class="dropdown-item" href="<?= url('frontend/products.php?cat=' . (int)$nc['id']) ?>"><?= e($nc['name']) ?></a></li><?php endforeach; ?></ul></li><?php endif; ?>
      </ul>
      <form class="d-flex me-lg-3 my-2 my-lg-0" action="<?= url('frontend/products.php') ?>" method="get">
        <input class="form-control form-control-sm" type="search" name="q" placeholder="ค้นหาชื่อหรือรหัสสินค้า">
        <button class="btn btn-light btn-sm ms-1"><i class="fa fa-search"></i></button>
      </form>
      <ul class="navbar-nav align-items-lg-center">
        <li class="nav-item"><a class="nav-link position-relative" href="<?= url('frontend/cart.php') ?>"><i class="fa-solid fa-cart-shopping"></i> ตะกร้า <span class="badge rounded-pill bg-danger cart-badge <?= $cartN ? '' : 'd-none' ?>"><?= $cartN ?></span></a></li>
        <?php if ($user): ?>
        <li class="nav-item"><a class="nav-link" href="<?= url('frontend/notifications.php') ?>" title="การแจ้งเตือน"><i class="fa-regular fa-bell"></i><?php if ($notifN): ?> <span class="badge rounded-pill bg-danger"><?= $notifN ?></span><?php endif; ?></a></li>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"><i class="fa-regular fa-user me-1"></i><?= e($user['full_name']) ?></a>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php if (in_array($user['role'], STAFF_ROLES, true)): ?>
              <li><a class="dropdown-item" href="<?= url('admin/index.php') ?>"><i class="fa fa-gauge me-2"></i>หลังบ้าน</a></li>
            <?php endif; ?>
            <li><a class="dropdown-item" href="<?= url('frontend/account.php') ?>">บัญชีของฉัน</a></li>
            <li><a class="dropdown-item" href="<?= url('frontend/orders.php') ?>">คำสั่งซื้อของฉัน</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><form method="post" action="<?= url('frontend/logout.php') ?>"><?= csrf_field() ?><button class="dropdown-item text-danger">ออกจากระบบ</button></form></li>
          </ul>
        </li>
        <?php else: ?>
        <li class="nav-item"><a class="nav-link" href="<?= url('frontend/login.php') ?>">เข้าสู่ระบบ</a></li>
        <li class="nav-item"><a class="btn btn-light btn-sm ms-lg-2" href="<?= url('frontend/register.php') ?>">สมัครสมาชิก</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<div class="container mt-3"><?php foreach (get_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert"><?= e($f['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endforeach; ?></div>
<main class="flex-grow-1">
