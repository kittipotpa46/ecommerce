// ปิด alert อัตโนมัติหลัง 5 วินาที + กันกดปุ่ม submit ซ้ำ
document.addEventListener('DOMContentLoaded', () => {
  setTimeout(() => document.querySelectorAll('.alert-success').forEach(a => bootstrap.Alert.getOrCreateInstance(a).close()), 5000);
  document.querySelectorAll('form[data-once]').forEach(f => f.addEventListener('submit', () => {
    const b = f.querySelector('[type=submit]'); if (b) { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังดำเนินการ...'; }
  }));
});

/* ---- Toast / Cart / Loading ---- */
function showToast(msg, type = 'success') {
  const box = document.getElementById('toastBox'); if (!box) return alert(msg);
  const el = document.createElement('div');
  el.className = 'toast align-items-center text-bg-' + type + ' border-0';
  el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
  el.querySelector('.toast-body').textContent = msg;
  box.appendChild(el); const t = new bootstrap.Toast(el, { delay: 3500 }); t.show(); el.addEventListener('hidden.bs.toast', () => el.remove());
}
document.addEventListener('click', async (e) => {
  const copy = e.target.closest('[data-copy]');
  if (copy) { navigator.clipboard?.writeText(copy.dataset.copy); showToast('คัดลอกโค้ด ' + copy.dataset.copy + ' แล้ว'); return; }
  const b = e.target.closest('.btn-add-cart, .btn-buy-now'); if (!b || b.disabled) return;
  e.preventDefault();
  const fd = new FormData(); fd.append('action', 'add'); fd.append('product_id', b.dataset.productId);
  const form = b.dataset.form ? document.getElementById(b.dataset.form) : null;
  fd.append('qty', form ? form.querySelector('[name=qty]').value : 1);
  const vr = form ? form.querySelector('input[name=variant_id]:checked') : null; if (vr) fd.append('variant_id', vr.value);
  const old = b.innerHTML; b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
  try {
    const res = await fetch(document.body.dataset.api + 'cart.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } });
    const j = await res.json();
    if (j.ok) {
      document.querySelectorAll('.cart-badge').forEach(x => { x.textContent = j.cart_count; x.classList.toggle('d-none', !j.cart_count); });
      if (b.classList.contains('btn-buy-now')) { location.href = j.redirect; return; }
      showToast(j.message);
    } else {
      showToast(j.message || 'เกิดข้อผิดพลาด', 'danger');
      if (res.status === 401 && j.redirect) setTimeout(() => location.href = j.redirect, 1200);
    }
  } catch (err) { showToast('เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่', 'danger'); }
  b.disabled = false; b.innerHTML = old;
});
document.addEventListener('submit', (e) => { if (e.target.matches('form[data-loading]')) document.getElementById('pageLoading')?.classList.remove('d-none'); });
