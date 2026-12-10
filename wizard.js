/* Step-by-step setup wizard: one question per screen, Next / Back, nothing is skipped (client doc B2, B6, C1). */
(function () {
  var form = document.getElementById('wiz');
  if (!form) return;
  var steps = [].slice.call(form.querySelectorAll('.wstep')), N = steps.length, cur = 1;
  var msg = document.getElementById('chipMsg'), bar = document.getElementById('bar');
  var MSG = { name: 'Enter a valid name.', age: 'Enter a valid age.', location: 'Enter a valid location.', nationality: 'Enter a valid nationality.',
    qualification: 'Enter a valid qualification.', experience: 'Enter a valid experience.', salary: 'Enter a valid salary.', company: 'Enter a valid company name.',
    position: 'Enter a valid position.', detail: 'Enter a valid job detail.', industry: 'Enter a valid industry.', picture: 'Upload your picture.', logo: 'Upload your logo.', cv: 'Upload your CV.' };
  function show(n) {
    cur = n;
    steps.forEach(function (s, i) { s.style.display = i === n - 1 ? 'block' : 'none'; });
    bar.style.width = Math.round(n * 100 / N) + '%';
    document.getElementById('stepLabel').textContent = 'Step ' + n + ' of ' + N;
    document.getElementById('prev').style.display = n > 1 ? '' : 'none';
    document.getElementById('next').style.display = n < N ? '' : 'none';
    document.getElementById('finish').style.display = n === N ? '' : 'none';
    msg.textContent = ''; window.scrollTo(0, 0);
    window.dispatchEvent(new Event('ektastep'));
  }
  function fail(el, text) { msg.textContent = text; if (el) { el.classList.add('invalid'); try { el.focus({ preventScroll: true }); } catch (x) {} } return false; }
  function check(n) {
    var box = steps[n - 1]; msg.textContent = '';
    box.querySelectorAll('.invalid').forEach(function (x) { x.classList.remove('invalid'); });
    box.querySelectorAll('[data-server]').forEach(function (x) { x.remove(); });
    var map = box.querySelector('.mapfield');
    var els = box.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea');
    for (var i = 0; i < els.length; i++) {
      var el = els[i], v = el.value.trim();
      if (el.closest('.tk') || el.classList.contains('mf-q')) continue;
      if (el.required && v === '') return fail(el, MSG[el.name] || 'This field is required.');
      if (el.type === 'number' && v !== '') {
        if (!/^\d+$/.test(v) || (el.min !== '' && +v < +el.min) || (el.max !== '' && +v > +el.max)) return fail(el, MSG[el.name] || 'Enter a valid number.');
        if (el.dataset.lt) { var o = form.elements[el.dataset.lt]; if (o && o.value !== '' && +v >= +o.value) return fail(el, 'Experience should be less than age.'); }
      }
    }
    if (map && map.dataset.ready === '1' && !map.querySelector('.mf-lat').value) return fail(map.querySelector('.mf-addr'), 'Pin your location on the map.');
    var groups = box.querySelectorAll('.chips');
    for (var g = 0; g < groups.length; g++)
      if (groups[g].querySelectorAll('input:checked').length < +groups[g].dataset.min) return fail(null, groups[g].dataset.msg);
    var tk = box.querySelector('.tickets');
    if (tk) {
      var any = false; tk.querySelectorAll('input[type=text]').forEach(function (t) { if (t.value.trim()) any = true; });
      if (!any) return fail(tk.querySelector('input[type=text]'), 'Please enter at least one ticket value.');
      var big = false; tk.querySelectorAll('input[type=file]').forEach(function (f) { if (f.files[0] && f.files[0].size > 5242880) big = true; });
      if (big) return fail(null, 'Ticket PDF is too big (max 5 MB).');
    }
    var files = box.querySelectorAll('input[type=file][name]');
    for (var k = 0; k < files.length; k++) {
      var f = files[k], file = f.files[0];
      if (f.required && !file) return fail(null, MSG[f.name] || 'Please choose a file.');
      if (!file) continue;
      if (f.name === 'cv' && (!/\.pdf$/i.test(file.name))) return fail(f, 'CV must be PDF.');
      if (f.name === 'cv' && file.size > 5242880) return fail(f, 'CV is too big (max 5 MB).');
      if ((f.name === 'picture' || f.name === 'logo') && file.size > 1048576) return fail(null, 'Image is too big (max 1 MB).');
    }
    return true;
  }
  document.getElementById('next').onclick = function () { if (check(cur)) show(cur + 1); };
  document.getElementById('prev').onclick = function () { show(cur - 1); };
  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit') { e.preventDefault(); if (cur < N) document.getElementById('next').click(); else if (check(cur)) form.requestSubmit(); }
  });
  form.addEventListener('submit', function (e) { for (var n = 1; n <= N; n++) if (!check(n)) { e.preventDefault(); show(n); check(n); return; } });
  form.querySelectorAll('.chips input, input[type=file]').forEach(function (c) { c.addEventListener('change', function () { msg.textContent = ''; }); });
  var cv = document.getElementById('cvfile');                              // after choosing a CV show its name and size (C8)
  if (cv) cv.addEventListener('change', function () {
    var f = cv.files[0], i = document.getElementById('cvinfo'); if (!f) return;
    i.textContent = '📄 ' + f.name + ' · ' + (f.size >= 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB');
  });
  form.querySelectorAll('.tkfile input').forEach(function (f) { f.addEventListener('change', function () { if (f.files[0]) f.parentNode.firstChild.textContent = '📎 ' + f.files[0].name; }); });
  show(Math.min(Math.max(1, (window.WIZ || {}).start || 1), N));
})();
