</main>
<footer class="bg-dark text-light mt-5 pt-4 pb-3">
  <div class="container">
    <div class="row g-4">
      <div class="col-md-5"><h5><i class="fa-solid fa-store me-2"></i><?= e(site_name()) ?></h5><p class="text-secondary small mb-0">ร้านค้าออนไลน์ สินค้าคุณภาพ จัดส่งรวดเร็ว</p></div>
      <div class="col-md-4"><h6>ติดต่อเรา</h6><ul class="list-unstyled small text-secondary mb-0"><li><i class="fa fa-phone me-2"></i><?= e(get_setting('shop_phone', '02-000-0000')) ?></li><li><i class="fa fa-envelope me-2"></i><?= e(get_setting('shop_email', 'support@shop.test')) ?></li></ul></div>
      <div class="col-md-3"><h6>ติดตามเรา</h6><a class="text-light me-3 fs-5" href="#"><i class="fa-brands fa-facebook"></i></a><a class="text-light me-3 fs-5" href="#"><i class="fa-brands fa-line"></i></a><a class="text-light fs-5" href="#"><i class="fa-brands fa-instagram"></i></a></div>
    </div>
    <hr class="border-secondary"><div class="text-center small text-secondary">&copy; <?= date('Y') ?> <?= e(site_name()) ?>. All rights reserved.</div>
  </div>
</footer>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastBox"></div>
<div class="page-loading d-none" id="pageLoading"><div class="spinner-border text-primary" role="status"></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= url('assets/js/app.js') ?>"></script>
</body></html>
