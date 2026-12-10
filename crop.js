/* Photo picker with crop: choose from the device (or camera), crop to a square, reduce to at most 1 MB (JPEG). */
(function () {
  var MAX = 1048576;
  function dialog() {
    var d = document.getElementById('cropModal');
    if (d) return d;
    d = document.createElement('div'); d.id = 'cropModal'; d.className = 'cropmodal';
    d.innerHTML = '<div class="cropbox"><h3>Crop your photo</h3><div class="cropview"><canvas id="cropCv" width="280" height="280"></canvas></div>'
      + '<label class="lbl">Zoom</label><input type="range" id="cropZoom" min="1" max="3" step="0.01" value="1">'
      + '<div class="hint">Drag the photo to move it.</div><div class="cropbtns"><button type="button" class="btn ghost sm" id="cropCancel">Cancel</button><button type="button" class="btn sm" id="cropOk">Use photo</button></div></div>';
    document.body.appendChild(d); return d;
  }
  function open(file, done) {
    if (!/^image\//.test(file.type)) { alert('Please choose an image (JPG or PNG).'); return; }
    var img = new Image(), url = URL.createObjectURL(file);
    img.onload = function () {
      var m = dialog(), cv = m.querySelector('#cropCv'), ctx = cv.getContext('2d'), zoom = m.querySelector('#cropZoom');
      var S = 280, base = Math.max(S / img.width, S / img.height), z = 1, ox = 0, oy = 0, drag = null;
      zoom.value = 1; m.classList.add('on');
      function clamp() {
        var w = img.width * base * z, h = img.height * base * z;
        ox = Math.min(0, Math.max(S - w, ox)); oy = Math.min(0, Math.max(S - h, oy));
      }
      function draw() {
        clamp(); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, S, S);
        ctx.drawImage(img, ox, oy, img.width * base * z, img.height * base * z);
      }
      ox = (S - img.width * base) / 2; oy = (S - img.height * base) / 2; draw();
      cv.onpointerdown = function (e) { drag = { x: e.clientX - ox, y: e.clientY - oy }; cv.setPointerCapture(e.pointerId); };
      cv.onpointermove = function (e) { if (!drag) return; ox = e.clientX - drag.x; oy = e.clientY - drag.y; draw(); };
      cv.onpointerup = function () { drag = null; };
      zoom.oninput = function () {
        var nz = parseFloat(zoom.value), cx = (S / 2 - ox) / z, cy = (S / 2 - oy) / z;
        z = nz; ox = S / 2 - cx * z; oy = S / 2 - cy * z; draw();
      };
      function close() { m.classList.remove('on'); URL.revokeObjectURL(url); }
      m.querySelector('#cropCancel').onclick = close;
      m.querySelector('#cropOk').onclick = function () {
        var scale = 1 / (base * z), sx = -ox * scale, sy = -oy * scale, sw = S * scale;
        var size = 600, q = 0.9, out = document.createElement('canvas');
        (function attempt() {
          out.width = out.height = size;
          var c = out.getContext('2d'); c.fillStyle = '#fff'; c.fillRect(0, 0, size, size); c.drawImage(img, sx, sy, sw, sw, 0, 0, size, size);
          out.toBlob(function (b) {
            if (b.size > MAX && (q > 0.45 || size > 240)) { if (q > 0.45) q -= 0.1; else size = Math.round(size * 0.8); attempt(); return; }
            close(); done(new File([b], 'photo.jpg', { type: 'image/jpeg' }));
          }, 'image/jpeg', q);
        })();
      };
    };
    img.onerror = function () { alert('That image could not be opened. Please choose another one.'); };
    img.src = url;
  }
  document.querySelectorAll('.cropfield').forEach(function (box) {
    var input = box.querySelector('.cf-input'), cam = box.querySelector('.cf-cam'), prev = box.querySelector('.cf-prev'), ph = box.querySelector('.cf-ph');
    function picked(file) {
      var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files;
      prev.src = URL.createObjectURL(file); prev.style.display = ""; if (ph) ph.style.display = "none";
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function onFile(e) {
      var f = e.target.files[0]; if (!f || e.target === input && f.name === 'photo.jpg') return;
      if (typeof DataTransfer === 'undefined') { if (f.size > MAX) alert('Photo is too big (max 1 MB).'); return; }
      open(f, picked); e.target.value = e.target === cam ? '' : e.target.value;
    }
    input.addEventListener('change', function (e) { if (e.isTrusted) onFile(e); });
    if (cam) cam.addEventListener('change', onFile);
  });
})();
