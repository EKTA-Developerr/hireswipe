/* Shared UI: notification bell + search filters (used by home.php and hire.php) */
(function () {
  /* ---------- Notifications ---------- */
  var bell = document.getElementById('bell'), panel = document.getElementById('notifPanel');
  if (bell && panel) {
    bell.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = panel.classList.toggle('on');
      if (open) markRead();
    });
    panel.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', function () { panel.classList.remove('on'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') panel.classList.remove('on'); });
  }
  function markRead() {
    var badge = document.getElementById('bellBadge');
    if (!badge || !window.CSRF_TOKEN) return;
    fetch('notify.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ csrf: window.CSRF_TOKEN })
    }).then(function () {
      badge.remove();
      var n = document.querySelector('.nhead span'); if (n) n.remove();
      setTimeout(function () {
        document.querySelectorAll('.nitem.unread').forEach(function (el) { el.classList.remove('unread'); });
      }, 1500);
    }).catch(function () {});
  }

  /* ---------- Copy buttons (meeting ID / link) ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var text = b.getAttribute('data-copy'), old = b.textContent;
    function done() { b.textContent = '✓ Copied'; setTimeout(function () { b.textContent = old; }, 1400); }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback);
    else fallback();
    function fallback() {
      var t = document.createElement('textarea'); t.value = text; t.style.position = 'fixed'; t.style.opacity = 0;
      document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (x) {} t.remove(); done();
    }
  });

  /* ---------- Search + filters ---------- */
  var q = document.getElementById('q'), loc = document.getElementById('loc'), ind = document.getElementById('ind');
  var fbtn = document.getElementById('fbtn'), fpanel = document.getElementById('fpanel');
  var clearBtn = document.getElementById('clearF'), dot = document.getElementById('fdot');
  if (!q) return;

  window.Filters = {
    get: function () {
      return { q: q.value.trim().toLowerCase(), loc: loc.value.trim().toLowerCase(), ind: ind.value };
    },
    active: function () { var f = this.get(); return !!(f.q || f.loc || f.ind); },
    clear: function () { q.value = ''; loc.value = ''; ind.value = ''; changed(); }
  };

  function changed() {
    var f = window.Filters.get();
    if (dot) dot.style.display = (f.loc || f.ind) ? 'block' : 'none';
    if (typeof window.onFilter === 'function') window.onFilter();
  }
  [q, loc].forEach(function (el) { el.addEventListener('input', changed); });
  ind.addEventListener('change', changed);
  fbtn.addEventListener('click', function () { fpanel.classList.toggle('on'); });
  clearBtn.addEventListener('click', function () { window.Filters.clear(); });
})();
