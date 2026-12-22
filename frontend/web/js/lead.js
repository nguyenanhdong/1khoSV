/* Form báo giá, nút liên hệ và sự kiện GA4 (chỉ gửi khi khách đã đồng ý cookie thống kê) */
(function () {
  function track(name, params) {
    if (window.gtag) window.gtag('event', name, params || {});
  }
  window.trackEvent = track;
  var modal = document.getElementById('lead_modal'), form = document.getElementById('lead_form');
  if (!form) return;
  var error = form.querySelector('.form_error'), opener = null;

  // Giữ UTM của lần vào đầu tiên trong phiên
  try {
    if (/[?&]utm_/.test(location.search) && !sessionStorage.getItem('utm')) sessionStorage.setItem('utm', location.search.slice(1, 300));
  } catch (e) {}

  function close() {
    modal.hidden = true;
    if (opener) opener.focus();
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[href]'), href = link ? link.href : '';
    if (href.indexOf('tel:') === 0) track('click_call');
    else if (/^https:\/\/([a-z]+\.)?zalo\.me\//.test(href) && href.indexOf('share') < 0) track('click_zalo');
    var btn = e.target.closest('[data-lead-open]');
    if (btn) {
      e.preventDefault();
      opener = btn;
      var page = document.querySelector('[data-lead-product]'), label = form.querySelector('.lead_product');
      var visit = btn.getAttribute('data-lead-open') === 'visit';
      form.intent.value = visit ? 'visit' : '';
      form.querySelector('.lead_visit').hidden = !visit;
      form.visit_date.min = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
      document.getElementById('lead_title').textContent = visit ? 'Đặt lịch xem máy' : 'Nhận báo giá';
      form.product_id.value = page ? page.getAttribute('data-lead-product') : '';
      label.hidden = !page;
      label.textContent = page ? 'Sản phẩm: ' + page.getAttribute('data-lead-name') : '';
      error.hidden = true;
      modal.hidden = false;
      form.elements.name.focus();
    } else if (e.target.closest('[data-lead-close]') || e.target === modal) {
      close();
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var button = form.querySelector('[type=submit]'), data = new FormData(form), utm = '';
    try { utm = sessionStorage.getItem('utm') || ''; } catch (x) {}
    data.append('url', location.pathname + (utm ? '?' + utm : ''));
    button.disabled = true;
    error.hidden = true;
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.status) throw new Error(res.message);
        track('generate_lead');
        form.reset();
        close();
        if (window.toastr) window.toastr.success(res.message); else alert(res.message);
      })
      .catch(function (x) {
        error.textContent = x instanceof SyntaxError || x instanceof TypeError ? 'Không gửi được, vui lòng thử lại hoặc gọi hotline.' : x.message;
        error.hidden = false;
      })
      .then(function () { button.disabled = false; });
  });
})();

/* Danh sách chọn chuyển trang, so sánh sản phẩm, sự kiện xem sản phẩm */
(function () {
  var KEY = 'compare_ids';
  function read() { try { return (localStorage.getItem(KEY) || '').split(',').filter(Boolean); } catch (e) { return []; } }
  function save(ids) { try { localStorage.setItem(KEY, ids.join(',')); } catch (e) {} }
  function bar() {
    var ids = read(), el = document.getElementById('compare_bar');
    if (!ids.length || location.pathname === '/so-sanh') { if (el) el.remove(); return; }
    if (!el) { el = document.createElement('div'); el.id = 'compare_bar'; document.body.appendChild(el); }
    el.innerHTML = '<span>Đã chọn ' + ids.length + '/3 sản phẩm</span>' + (ids.length > 1 ? '<a href="/so-sanh?ids=' + ids.map(encodeURIComponent).join(',') + '">So sánh</a>' : '<span>Chọn thêm để so sánh</span>') + '<button type="button" data-compare-clear aria-label="Bỏ chọn so sánh">×</button>';
  }
  document.addEventListener('change', function (e) { if (e.target.matches('[data-go]') && e.target.value) location.href = e.target.value; });
  document.addEventListener('click', function (e) {
    var add = e.target.closest('[data-compare-add]');
    if (add) {
      var id = add.getAttribute('data-compare-add'), ids = read().filter(function (x) { return x !== id; });
      if (ids.length >= 3) ids.shift();
      save(ids.concat(id));
      bar();
    } else if (e.target.closest('[data-compare-clear]')) {
      save([]);
      if (location.pathname === '/so-sanh') location.href = '/san-pham'; else bar();
    }
  });
  bar();
  // Sau DOMContentLoaded để consent.js (tải sau) đã tạo gtag
  document.addEventListener('DOMContentLoaded', function () { if (window.PRODUCT_EVENT) window.trackEvent('view_item', window.PRODUCT_EVENT); });
})();
