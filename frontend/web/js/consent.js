/* Đồng ý cookie: chỉ tải Google Analytics khi khách bấm "Đồng ý". Mở lại lựa chọn bằng link [data-consent-open] ở chân trang. */
(function () {
  'use strict';
  var KEY = 'cookie_consent', gaId = document.currentScript.getAttribute('data-ga'), box = document.getElementById('cookie_consent');

  function read() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function save(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

  function loadAnalytics() {
    if (!gaId || window.gtag) return;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    window.gtag('config', gaId);
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(gaId);
    document.head.appendChild(s);
  }

  function clearAnalytics() {
    window['ga-disable-' + gaId] = true;
    document.cookie.split(';').forEach(function (c) {
      var name = c.split('=')[0].trim();
      if (!/^_ga/.test(name)) return;
      var host = location.hostname.split('.');
      while (host.length) {
        document.cookie = name + '=; Max-Age=0; path=/; domain=.' + host.join('.');
        host.shift();
      }
      document.cookie = name + '=; Max-Age=0; path=/';
    });
  }

  var choice = read();
  if (choice === 'granted') loadAnalytics();
  else if (!choice && box) box.hidden = false;

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-consent]');
    if (btn) {
      choice = btn.getAttribute('data-consent');
      save(choice);
      box.hidden = true;
      if (choice === 'granted') { window['ga-disable-' + gaId] = false; loadAnalytics(); } else clearAnalytics();
    } else if (e.target.closest('[data-consent-open]')) {
      e.preventDefault();
      box.hidden = false;
    }
  });
})();
