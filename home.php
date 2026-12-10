<?php
require 'config.php';
require_login();
$u = require_role('work');
$p = $u['profile'];
$d = db_load();

// jobs not yet swiped / applied (rejected, applied and deleted jobs never come back), best match first
$deck = [];
foreach (all_jobs($d) as $j) {
    if (isset($u['swipes'][$j['id']]) || has_applied($d, $u['id'], $j['id'])) continue;
    $deck[] = [
        'id' => $j['id'], 'title' => $j['title'], 'company' => $j['company'], 'location' => $j['location'],
        'type' => $j['type'], 'job_type' => $j['job_type'], 'industry' => $j['industry'], 'exp' => $j['exp'], 'salary' => salary_text($j),
        'desc' => $j['desc'], 'req' => $j['req'], 'workplace' => $j['workplace'] ?? '', 'icon' => $j['icon'], 'color' => $j['color'], 'logo' => $j['logo'],
        'match' => match_score($j, $p),
    ];
}
usort($deck, fn($a, $b) => $b['match'] <=> $a['match']);

app_head('Jobs for you');
app_topbar($u, $d, 'Hi ' . explode(' ', $u['name'])[0], 'Jobs for you');
search_box('Search job title or company');
?>
<div class="swipe-tip"><span>← Swipe left: not interested</span><span>Swipe right: interested →</span></div>

<div class="deck" id="deck"></div>

<div class="actions" id="actions">
  <button class="round no" id="btnNo" aria-label="Not interested in this job">✕</button>
  <button class="round yes" id="btnYes" aria-label="Interested in this job">✓</button>
</div>

<div class="empty" id="empty" style="display:none">
  <div class="empty-ic" id="emptyIc">🎉</div>
  <h3 id="emptyTitle">No data found</h3>
  <p id="emptyMsg">You have seen every job for now. Check your invitations or the more jobs list.</p>
  <a class="btn" id="emptyBtn" href="apply.php">Open Apply tab</a>
</div>

<div class="toast" id="toast"></div>

<script>
const ALL = <?= json_encode($deck, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const TOKEN = window.CSRF_TOKEN;
const deck = document.getElementById('deck');
const done = new Set();          // job ids already swiped in this visit
let busy = false;

const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

/* ----- search: job title / company + location + industry ----- */
function matches(j) {
  const f = window.Filters ? window.Filters.get() : {q: '', loc: '', ind: ''};
  if (f.q   && (j.title + ' ' + j.company).toLowerCase().indexOf(f.q) === -1) return false;
  if (f.loc && j.location.toLowerCase().indexOf(f.loc) === -1) return false;
  if (f.ind && j.industry !== f.ind) return false;
  return true;
}
const visible = () => ALL.filter(j => !done.has(j.id) && matches(j));
window.onFilter = render;

function cardHTML(j) {
  return `<div class="jhead" style="background:${j.color}">
      <div class="jlogo">${j.logo ? '<img src="' + esc(j.logo) + '" alt="">' : j.icon}</div><span class="match">${j.match}% match</span>
    </div>
    <div class="jbody">
      <h3>${esc(j.title)}</h3>
      <div class="jco">${esc(j.company)}, ${esc(j.location)}</div>
      <div class="jsal">${esc(j.salary)}</div>
      <div class="tags"><span>${esc(j.type)}</span>${j.job_type && j.job_type !== j.type ? '<span>' + esc(j.job_type) + '</span>' : ''}<span>${esc(j.industry)}</span><span>${esc(j.exp)}</span>${j.workplace ? '<span>' + esc(j.workplace) + '</span>' : ''}</div>
      <p>${esc(j.desc)}</p>
      ${j.req && j.req.length ? '<ul>' + j.req.map(r => '<li>' + esc(r) + '</li>').join('') + '</ul>' : ''}
    </div>
    <div class="stamp yes">INTERESTED</div><div class="stamp no">NOT INTERESTED</div>`;
}

function render() {
  deck.innerHTML = '';
  const vis = visible();
  const f = window.Filters;
  const left = ALL.filter(j => !done.has(j.id)).length;

  const bar = document.getElementById('resultbar');
  if (bar) bar.textContent = (f && f.active())
    ? vis.length + (vis.length === 1 ? ' job matches' : ' jobs match') + ' your search'
    : left + (left === 1 ? ' job waiting' : ' jobs waiting');

  const show = vis.length > 0;
  document.getElementById('actions').style.display = show ? '' : 'none';
  document.querySelector('.swipe-tip').style.display = show ? '' : 'none';
  document.getElementById('empty').style.display = show ? 'none' : 'block';
  if (!show) {
    const filtered = f && f.active() && left > 0;
    document.getElementById('emptyIc').textContent    = filtered ? '🔎' : '🎉';
    document.getElementById('emptyTitle').textContent = filtered ? 'No jobs match' : 'No data found';
    document.getElementById('emptyMsg').textContent   = filtered ? 'Try a different title, location or industry.'
                                                       : 'You have seen every job for now. Check your invitations or the more jobs list.';
    const btn = document.getElementById('emptyBtn');
    if (filtered) { btn.textContent = 'Clear search'; btn.href = '#'; btn.onclick = e => { e.preventDefault(); f.clear(); }; }
    else { btn.textContent = 'Open Apply tab'; btn.href = 'apply.php'; btn.onclick = null; }
    return;
  }
  for (let i = Math.min(vis.length, 3) - 1; i >= 0; i--) {
    const el = document.createElement('div');
    el.className = 'jcard';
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

function attach(el) {
  let sx = 0, dx = 0, drag = false;
  el.addEventListener('pointerdown', e => { if (busy) return; drag = true; sx = e.clientX; dx = 0; el.setPointerCapture(e.pointerId); el.style.transition = 'none'; });
  el.addEventListener('pointermove', e => {
    if (!drag) return;
    dx = e.clientX - sx;
    el.style.transform = `translateX(${dx}px) rotate(${dx / 18}deg)`;
    stamps(el, dx);
  });
  const end = () => {
    if (!drag) return;
    drag = false; el.style.transition = '';
    if (dx > 100) fly(el, 'right');
    else if (dx < -100) fly(el, 'left');
    else { el.style.transform = 'translateY(0) scale(1)'; stamps(el, 0); }
  };
  el.addEventListener('pointerup', end);
  el.addEventListener('pointercancel', end);
}

function fly(el, dir) {
  if (busy) return;
  busy = true;
  const j = visible()[0];
  stamps(el, dir === 'right' ? 200 : -200);
  el.style.transition = 'transform .35s ease, opacity .35s ease';
  el.style.transform = `translateX(${dir === 'right' ? 700 : -700}px) rotate(${dir === 'right' ? 30 : -30}deg)`;
  el.style.opacity = 0;
  fetch('swipe.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: new URLSearchParams({csrf: TOKEN, job_id: j.id, dir})
  }).then(r => r.json()).then(r => {
    if (!r.ok) toast('Could not save. Please refresh.');
    else if (dir === 'right') toast(r.match ? "It's a match! Interview ready for " + j.title : 'Interested: ' + j.title);
  }).catch(() => toast('No connection. Your last swipe may not be saved.'));
  setTimeout(() => { done.add(j.id); busy = false; render(); }, 320);
}

function topCard() { return deck.lastElementChild; }
document.getElementById('btnYes').onclick = () => topCard() && fly(topCard(), 'right');
document.getElementById('btnNo').onclick  = () => topCard() && fly(topCard(), 'left');
document.addEventListener('keydown', e => {
  if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') return;
  if (e.key === 'ArrowRight' && topCard()) fly(topCard(), 'right');
  if (e.key === 'ArrowLeft'  && topCard()) fly(topCard(), 'left');
});

let tt;
function toast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.classList.add('on');
  clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 2200);
}
render();
</script>
<?php app_foot('home', pending_invites($d, $u['id']));
