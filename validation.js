// Live (browser) validation. PHP re-checks everything on the server too.
(function () {
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  function check(input) {
    var v = input.value.trim(), name = input.name, type = input.type;
    if (type === 'hidden') return '';
    if (input.required && v === '') return 'This field is required.';
    if (v === '') return '';
    if (name === 'name') {
      if (v.length < 2) return 'Name must be at least 2 characters.';
      if (!/^[\p{L}][\p{L} .'-]*$/u.test(v)) return 'Name can contain only letters and spaces.';
    }
    if (type === 'email' && !EMAIL.test(v)) return 'Enter a valid email address.';
    if (type === 'tel') {
      var d = v.replace(/\D/g, '');
      if (!/^[\d\s+()-]+$/.test(v)) return 'Phone can contain only digits.';
      if (d.length < 10 || d.length > 15) return 'Phone must be 10 to 15 digits.';
    }
    if (name === 'otp' && !/^\d{6}$/.test(v)) return 'OTP must be exactly 6 digits.';
    if (type === 'number') {
      if (!/^\d+$/.test(v)) return 'Enter a valid whole number.';
      if (input.min !== '' && +v < +input.min) return 'Minimum value is ' + input.min + '.';
      if (input.max !== '' && +v > +input.max) return 'Maximum value is ' + Number(input.max).toLocaleString('en-IN') + '.';
    }
    if (input.dataset.min && v.length < +input.dataset.min) return 'Please enter at least ' + input.dataset.min + ' characters.';
    if (type === 'password' && /min|new/i.test(input.placeholder) && input.value.length < 6)
      return 'Password must be at least 6 characters.';
    return '';
  }

  function showError(input, msg) {
    var holder = input.closest('.pw-wrap') || input;
    var next = holder.nextElementSibling;
    var has = next && next.classList.contains('field-error');
    if (msg) {
      input.classList.add('invalid'); input.classList.remove('valid');
      if (!has) {
        next = document.createElement('div');
        next.className = 'field-error';
        holder.parentNode.insertBefore(next, holder.nextSibling);
      }
      next.textContent = msg;
    } else {
      input.classList.remove('invalid');
      if (input.value) input.classList.add('valid');
      if (has) next.remove();
    }
  }
  function validateField(input) { var m = check(input); showError(input, m); return m === ''; }

  document.querySelectorAll('form').forEach(function (form) {
    if (form.hasAttribute('data-plain')) return;
    form.setAttribute('novalidate', 'novalidate');
    var fields = Array.prototype.slice.call(form.querySelectorAll('input, select, textarea')).filter(function (i) { return i.type !== 'radio'; });
    fields.forEach(function (input) {
      if (input.name === 'otp') {
        input.setAttribute('inputmode', 'numeric');
        input.addEventListener('input', function () { input.value = input.value.replace(/\D/g, '').slice(0, 6); });
      }
      if (input.type === 'password') {
        var wrap = document.createElement('div');
        wrap.className = 'pw-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        var t = document.createElement('button');
        t.type = 'button'; t.className = 'pw-toggle'; t.textContent = 'Show';
        t.addEventListener('click', function () {
          var show = input.type === 'password';
          input.type = show ? 'text' : 'password';
          input.classList.add('pw');
          t.textContent = show ? 'Hide' : 'Show';
        });
        wrap.appendChild(t);
      }
      input.addEventListener('blur', function () { validateField(input); });
      input.addEventListener('change', function () { validateField(input); });
      input.addEventListener('input', function () { if (input.classList.contains('invalid')) validateField(input); });
    });
    form.addEventListener('submit', function (ev) {
      var bad = null;
      fields.forEach(function (i) { if (!validateField(i) && !bad) bad = i; });
      if (bad) { ev.preventDefault(); bad.focus(); }
    });
  });
})();
