// Office Hub — small progressive enhancements. Everything works without JS.
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var body = document.body;

  // Sidebar drawer on phones ("More" tab and hamburger)
  function toggleNav(open) { body.classList.toggle('nav-open', open); }
  ['menuBtn', 'moreBtn'].forEach(function (id) { var b = $(id); if (b) b.addEventListener('click', function () { toggleNav(true); }); });
  var scrim = $('scrim'); if (scrim) scrim.addEventListener('click', function () { toggleNav(false); });

  // Light / dark toggle (remembered per device)
  var tb = $('themeBtn');
  if (tb) tb.addEventListener('click', function () {
    var root = document.documentElement;
    var dark = root.dataset.theme ? root.dataset.theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    root.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('theme', root.dataset.theme); } catch (e) {}
  });

  // Confirm before destructive submits
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !confirm(msg)) { e.preventDefault(); return; }
    var btn = e.target.querySelector('button:not([type=button])');
    if (btn) setTimeout(function () { btn.disabled = true; }, 0); // stop double-taps
  });

  // Attendance: fill unmarked rows
  document.querySelectorAll('[data-fill]').forEach(function (b) {
    b.addEventListener('click', function () {
      var val = b.getAttribute('data-fill');
      document.querySelectorAll('.register tbody tr').forEach(function (tr) {
        if (!tr.querySelector('input[type=radio]:checked')) {
          var r = tr.querySelector('input[value="' + val + '"]'); if (r) r.checked = true;
        }
      });
    });
  });

  // PWA: offline shell + install prompt
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
  }
  var deferred;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e;
    var card = $('installCard'); if (card) card.hidden = false;
  });
  var ib = $('installBtn');
  if (ib) ib.addEventListener('click', function () { if (deferred) { deferred.prompt(); deferred = null; $('installCard').hidden = true; } });
})();
