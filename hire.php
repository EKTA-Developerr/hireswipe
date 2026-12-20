<?php
require 'config.php';
require_login();
$u = require_role('hire');
$d = db_load();
$dec = $u['cand_swipes'] ?? [];

// candidates this employer has not decided on yet (newest profile first)
$list = [];
foreach (candidates_for($d, $u) as $x) if (!isset($dec[$x['id']])) $list[] = $x;
usort($list, fn($a, $b) => (int)($b['profile']['updated'] ?? 0) <=> (int)($a['profile']['updated'] ?? 0));
$deck = array_map('cand_card', $list);
$shortN = count(array_filter($dec, fn($s) => ($s['d'] ?? '') === 'right'));

app_head('Find candidates');
app_topbar($u, $d, 'Hi ' . explode(' ', $u['name'])[0], 'Find candidates');
search_box('Search user name');
?>
<a class="shortlink" href="shortlist.php">⭐ Interested <b><?= $shortN ?></b> ›</a> <a class="shortlink" href="search.php">🔎 Search people</a>
<div class="swipe-tip"><span>← Swipe left to reject</span><span>Swipe right: interested →</span></div>

<div class="deck cand" id="deck"></div>

<div class="actions" id="actions">
  <button class="round no" id="btnNo" aria-label="Reject candidate">✕</button>
  <button class="round undo" id="btnUndo" aria-label="Undo last swipe" disabled>↶</button>
  <button class="round yes" id="btnYes" aria-label="Interested in candidate">✓</button>
</div>

<div class="empty" id="empty" style="display:none">
  <div class="empty-ic" id="emptyIc">🎉</div>
  <h3 id="emptyTitle">No data found</h3>
  <p id="emptyMsg">You have seen every candidate for now. Search people to invite them.</p>
  <a class="btn" id="emptyBtn" href="search.php">Search people</a>
</div>

<div class="toast" id="toast"></div>

<script>
const ALL = <?= json_encode($deck, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const TOKEN = window.CSRF_TOKEN;
const deck = document.getElementById('deck');
const done = new Set();         // ids already swiped in this visit
const swiped = [];            // for undo
let busy = false;

const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => '₹' + Number(n).toLocaleString('en-IN');
const initials = n => n.split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();

/* ----- search: user name + location + industry ----- */
function matches(c) {
  const f = window.Filters ? window.Filters.get() : {q: '', loc: '', ind: ''};
  if (f.q   && c.name.toLowerCase().indexOf(f.q) === -1) return false;
  if (f.loc && c.location.toLowerCase().indexOf(f.loc) === -1) return false;
  if (f.ind && c.industries.indexOf(f.ind) === -1) return false;
  return true;
}
const visible = () => ALL.filter(c => !done.has(c.id) && matches(c));
window.onFilter = render;

/* ----- one candidate card ----- */
function cardHTML(c) {
  const photo = c.photo
    ? `<img src="${esc(c.photo)}" alt="" draggable="false">`
    : `<div class="cinit">${esc(initials(c.name))}</div>`;
  return `<div class="cphoto">${photo}
      <div class="cover"><div class="cname">${esc(c.name)}${c.age ? ', ' + c.age : ''}</div>
        <div class="cloc">📍 ${esc(c.location)}</div></div>
      <div class="stamp yes">INTERESTED</div><div class="stamp no">REJECT</div>
    </div>
    <div class="cbody">
      <div class="tags">${c.industries.map(i => '<span>🏢 ' + esc(i) + '</span>').join('')}</div>
      <div class="cgrid">
        <div><small>Experience</small><b>${esc(c.experience)}</b></div>
        <div><small>Expected salary</small><b class="sal">${money(c.salary)}<em>/mo</em></b></div>
      </div>
      <div class="cmeta">🎓 ${esc(c.qualification)}${c.emp_types.length ? ' · ' + esc(c.emp_types.join(', ')) : ''}</div>
    </div>`;
}

function render() {
  deck.innerHTML = '';
  const vis = visible();
  const f = window.Filters;
  const left = ALL.filter(c => !done.has(c.id)).length;
  document.getElementById('btnUndo').disabled = swiped.length === 0;

  // result line under the search box
  const bar = document.getElementById('resultbar');
  if (bar) bar.textContent = (f && f.active())
    ? vis.length + (vis.length === 1 ? ' candidate matches' : ' candidates match') + ' your search'
    : left + (left === 1 ? ' candidate waiting' : ' candidates waiting');

  const show = vis.length > 0;
  document.getElementById('actions').style.display = show ? '' : 'none';
  document.querySelector('.swipe-tip').style.display = show ? '' : 'none';
  document.getElementById('empty').style.display = show ? 'none' : 'block';
  if (!show) {
    const filtered = f && f.active();
    document.getElementById('emptyIc').textContent    = filtered ? '🔎' : (ALL.length ? '🎉' : '👥');
    document.getElementById('emptyTitle').textContent = filtered ? 'No candidates match' : 'No data found';
    document.getElementById('emptyMsg').textContent   = filtered ? 'This search only covers candidates still waiting here. Anyone you already swiped is not shown, so use Search people to find them.'
                                                       : (ALL.length ? 'You have seen every candidate for now. Search people to invite them.' : 'User not found. Job seekers will appear here once they finish their profile.');
    const btn = document.getElementById('emptyBtn');
    btn.textContent = 'Search all people';
    btn.href = filtered && f.get().q ? 'search.php?tab=people&q=' + encodeURIComponent(f.get().q) : 'search.php';
    btn.onclick = null;
    return;
  }
  for (let i = Math.min(vis.length, 3) - 1; i >= 0; i--) {
    const el = document.createElement('div');
    el.className = 'jcard ccard';
    el.innerHTML = cardHTML(vis[i]);
    el.style.transform = `translateY(${i * 12}px) scale(${1 - i * 0.05})`;
    el.style.zIndex = 10 - i;
    if (i === 0) attach(el);
    deck.appendChild(el);
  }
}

function stamps(el, dx) {
  el.querySelector('.stamp.yes').style.opacity = Math.max(0, Math.min(1, dx / 90));
  el.querySelector('.stamp.no').style.opacity  = Math.max(0, Math.min(1, -dx / 90));
}

/* ----- drag with mouse or finger ----- */
function attach(el) {
  let sx = 0, sy = 0, dx = 0, drag = false;
  el.addEventListener('pointerdown', e => { if (busy) return; drag = true; sx = e.clientX; sy = e.clientY; dx = 0; el.setPointerCapture(e.pointerId); el.style.transition = 'none'; });
  el.addEventListener('pointermove', e => {
    if (!drag) return;
    dx = e.clientX - sx;
    el.style.transform = `translate(${dx}px, ${(e.clientY - sy) * 0.3}px) rotate(${dx / 18}deg)`;
    stamps(el, dx);
  });
  const end = () => {
    if (!drag) return;
    drag = false; el.style.transition = '';
    if (dx > 100) fly(el, 'right');
    else if (dx < -100) fly(el, 'left');
    else if (Math.abs(dx) < 6) location.href = 'candidate.php?id=' + visible()[0].id;     // a tap opens the full profile
    else { el.style.transform = 'translateY(0) scale(1)'; stamps(el, 0); }
  };
  el.addEventListener('pointerup', end);
  el.addEventListener('pointercancel', end);
}

function save(id, dir) {
  return fetch('cswipe.php', {
    method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: new URLSearchParams({csrf: TOKEN, id: id, dir: dir})
  }).then(r => r.json());
}

function fly(el, dir) {
  if (busy) return;
  busy = true;
  const c = visible()[0];
  stamps(el, dir === 'right' ? 200 : -200);
  el.style.transition = 'transform .35s ease, opacity .35s ease';
  el.style.transform = `translateX(${dir === 'right' ? 700 : -700}px) rotate(${dir === 'right' ? 30 : -30}deg)`;
  el.style.opacity = 0;
  save(c.id, dir).then(r => {
    if (!r.ok) toast('Could not save. Please refresh.');
    else toast(dir === 'right' ? (r.match ? "It's a match with " + c.name + '!' : '✓ Interested in ' + c.name) : '✕ Rejected ' + c.name);
  }).catch(() => toast('No connection. Your last swipe may not be saved.'));
  setTimeout(() => { done.add(c.id); swiped.push(c.id); busy = false; render(); }, 320);
}

function undo() {
  if (busy || !swiped.length) return;
  const id = swiped.pop();
  done.delete(id);
  save(id, 'undo').catch(() => {});
  const c = ALL.find(x => x.id === id);
  if (window.Filters && window.Filters.active() && !matches(c)) window.Filters.clear(); else render();
  toast('↶ Undone');
}

const topCard = () => deck.lastElementChild;
document.getElementById('btnYes').onclick  = () => topCard() && fly(topCard(), 'right');
document.getElementById('btnNo').onclick   = () => topCard() && fly(topCard(), 'left');
document.getElementById('btnUndo').onclick = undo;
document.addEventListener('keydown', e => {
  if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') return;
  if (e.key === 'ArrowRight' && topCard()) fly(topCard(), 'right');
  if (e.key === 'ArrowLeft'  && topCard()) fly(topCard(), 'left');
  if (e.key === 'z') undo();
});

let tt;
function toast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.classList.add('on');
  clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 2000);
}
render();
</script>
<?php app_foot('hire', 0, 'hire');
