<?php $cur = $accountPage ?? ''; ?>
<div class="list-group shadow-sm mb-3">
  <a class="list-group-item list-group-item-action <?= $cur === 'account' ? 'active' : '' ?>" href="<?= url('frontend/account.php') ?>"><i class="fa-regular fa-user fa-fw me-2"></i>ข้อมูลส่วนตัว</a>
  <a class="list-group-item list-group-item-action <?= $cur === 'addresses' ? 'active' : '' ?>" href="<?= url('frontend/addresses.php') ?>"><i class="fa-solid fa-location-dot fa-fw me-2"></i>ที่อยู่จัดส่ง</a>
  <a class="list-group-item list-group-item-action <?= $cur === 'orders' ? 'active' : '' ?>" href="<?= url('frontend/orders.php') ?>"><i class="fa-solid fa-receipt fa-fw me-2"></i>คำสั่งซื้อของฉัน</a>
  <a class="list-group-item list-group-item-action <?= $cur === 'notifications' ? 'active' : '' ?>" href="<?= url('frontend/notifications.php') ?>"><i class="fa-regular fa-bell fa-fw me-2"></i>การแจ้งเตือน</a>
</div>
