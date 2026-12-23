<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login(); $pdo = db();
if (isset($_GET['open'])) {   // กดอ่านแล้วพาไปยังลิงก์ของการแจ้งเตือน (เฉพาะลิงก์ภายในระบบ)
    $st = $pdo->prepare("SELECT link FROM notifications WHERE id=? AND user_id=?"); $st->execute([(int)$_GET['open'], $user['id']]);
    if ($row = $st->fetch()) {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?")->execute([(int)$_GET['open'], $user['id']]);
        if ($row['link'] && preg_match('#^(frontend|admin)/[A-Za-z0-9_./?=&%\-]*$#', $row['link'])) redirect($row['link']);
    }
    redirect('frontend/notifications.php');
}
$st = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50"); $st->execute([$user['id']]); $list = $st->fetchAll();
$unread = count(array_filter($list, fn($n) => !$n['is_read']));
$pageTitle = 'การแจ้งเตือน'; $accountPage = 'notifications';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4"><div class="row g-4">
  <div class="col-lg-3"><?php require __DIR__ . '/../includes/account_nav.php'; ?></div>
  <div class="col-lg-9"><div class="d-flex justify-content-between align-items-center mb-3"><h4 class="mb-0">การแจ้งเตือน</h4>
    <?php if ($unread): ?><form method="post" action="<?= url('api/notifications_read.php') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">อ่านทั้งหมด</button></form><?php endif; ?></div>
    <?php if (!$list): ?><div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-regular fa-bell fa-3x mb-3"></i><p class="mb-0">ยังไม่มีการแจ้งเตือน</p></div><?php endif; ?>
    <div class="list-group shadow-sm"><?php foreach ($list as $n): ?>
      <a class="list-group-item list-group-item-action <?= $n['is_read'] ? '' : 'bg-primary-subtle' ?>" href="<?= url('frontend/notifications.php?open=' . (int)$n['id']) ?>">
        <div class="d-flex justify-content-between"><strong><?= e($n['title']) ?></strong><span class="small text-secondary"><?= e(date('d/m/Y H:i', strtotime($n['created_at']))) ?></span></div><div class="small"><?= e($n['message']) ?></div></a><?php endforeach; ?></div></div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
