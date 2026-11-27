'use strict';
/* FIGHT CLUB Mini App: sportchi, trener va admin. */
const tg = window.Telegram && window.Telegram.WebApp;
const S = { b: null, mode: 'sport', tab: 'home', aid: null, data: {}, cache: {} };
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const T = (k, v) => { let s = (S.b && S.b.t && S.b.t[k]) || k; if (v) for (const x in v) s = s.split('{' + x + '}').join(v[x]); return s; };
const feat = (k) => !!(S.b && S.b.features[k]);
const money = (n) => Number(n || 0).toLocaleString('ru-RU').replace(/[ ,]/g, ' ') + ' ' + T('som');
const fmtD = (iso) => iso ? iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4) : '—';
const role = () => S.b.me.role;
const rank = { user: 0, coach: 1, owner: 2, admin: 3 };
const atLeast = (r) => rank[role()] >= rank[r];
const store = {
  get(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } },
  set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* xotira yopiq */ } },
};

const ICON = {
  home: '<path d="M3 11l9-7 9 7v9H3z"/><path d="M9 20v-6h6v6"/>',
  card: '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M7 15h4M7 11h10"/>',
  cal: '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  pay: '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
  dash: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  scan: '<path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M4 12h16"/>',
  rcpt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
  ppl: '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c1-3.5 3.5-5 7-5s6 1.5 7 5"/><path d="M16 4.5a3.5 3.5 0 010 7M18 15c2 .6 3.4 2.2 4 5"/>',
  gym: '<path d="M6 7v10M18 7v10M3 9v6M21 9v6M6 12h12"/>',
  tog: '<rect x="2" y="7" width="20" height="10" rx="5"/><circle cx="16" cy="12" r="3"/>',
  brush: '<path d="M14 4l6 6-9 9H5v-6z"/><path d="M12 6l6 6"/>',
  team: '<circle cx="12" cy="7" r="3"/><circle cx="5" cy="10" r="2.2"/><circle cx="19" cy="10" r="2.2"/><path d="M7 20c.5-3 2.5-5 5-5s4.5 2 5 5M1.5 19c.3-2 1.6-3.5 3.5-3.5M22.5 19c-.3-2-1.6-3.5-3.5-3.5"/>',
  sys: '<path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
  bar: '<path d="M7 3h10l-1 18H8z"/><path d="M7.5 8h9"/>',
  wallet: '<rect x="3" y="6" width="18" height="14" rx="3"/><path d="M16 13h2M3 10h18M6 6l9-3 1 3"/>',
  msg: '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
};
const svg = (k) => '<svg viewBox="0 0 24 24">' + ICON[k] + '</svg>';
const HEX = (c) => '<svg viewBox="0 0 100 100"><polygon points="50,5 91,28 91,72 50,95 9,72 9,28" fill="none" stroke="' + c + '" stroke-width="7"/><text x="50" y="63" text-anchor="middle" font-family="Barlow Condensed,Arial Narrow,sans-serif" font-style="italic" font-weight="800" font-size="40" fill="' + c + '">' + 'FC' + '</text></svg>';
const AVSVG = '<svg viewBox="0 0 100 128" width="100%" height="100%"><rect width="100" height="128" fill="#23271c"/><circle cx="50" cy="50" r="22" fill="#4a5338"/><path d="M8 128C8 92 28 82 50 82s42 10 42 46Z" fill="#4a5338"/></svg>';
const initials = (n) => esc(String(n || '?').split(/\s+/).map((x) => x[0] || '').join('').slice(0, 2).toUpperCase());
const av = (photo, name) => '<div class="av">' + (photo ? '<img src="' + esc(photo) + '" alt="" loading="lazy">' : initials(name)) + '</div>';

/* ===================== Server ===================== */
async function api(action, params) {
  let res;
  try {
    const W = window.FC_WEB;
    const init = W ? '' : ((tg && tg.initData) || '');
    const headers = { 'Content-Type': 'application/json' };
    if (W) headers['X-CSRF'] = W.csrf; else headers['X-Tg-Init'] = init;
    res = await fetch(W ? W.api : 'api.php', { method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify(Object.assign({}, params || {}, { action, initData: init })) });
    if (W && res.status === 401) { location.href = './'; throw new Error('…'); }
  } catch (e) { throw new Error(T('e_network')); }
  let data;
  try { data = await res.json(); } catch (e) { throw new Error(T('e_server')); }
  if (!data.ok) throw new Error(data.error || T('e_server'));
  return data;
}

/* ===================== Effektlar ===================== */
function haptic(kind) { try { if (feat('animations')) tg && tg.HapticFeedback && tg.HapticFeedback.impactOccurred(kind || 'light'); } catch (e) { /* eski Telegram */ } }
function hapticN(kind) { try { tg && tg.HapticFeedback && tg.HapticFeedback.notificationOccurred(kind); } catch (e) { /* eski Telegram */ } }
let toastT = 0;
function toast(msg, err) {
  $('toastText').innerHTML = msg; $('toast').classList.toggle('err', !!err); $('toastIc').textContent = err ? '!' : '✓';
  $('toast').classList.add('show'); clearTimeout(toastT); toastT = setTimeout(() => $('toast').classList.remove('show'), 2800);
  if (err) hapticN('error');
}
function confetti() {
  if (!feat('animations') || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const c = $('confetti'), x = c.getContext('2d'); c.width = innerWidth; c.height = innerHeight;
  const col = getComputedStyle(document.documentElement).getPropertyValue('--acc').trim() || '#D4FF00';
  const P = Array.from({ length: 110 }, () => ({ x: innerWidth / 2, y: innerHeight * .45, vx: (Math.random() - .5) * 12, vy: -Math.random() * 13 - 4, s: Math.random() * 7 + 4, c: [col, '#fff', col][Math.random() * 3 | 0], a: Math.random() * 6 }));
  let f = 0;
  (function tick() {
    x.clearRect(0, 0, c.width, c.height);
    P.forEach((p) => { p.vy += .38; p.x += p.vx; p.y += p.vy; p.a += .2; x.save(); x.translate(p.x, p.y); x.rotate(p.a); x.fillStyle = p.c; x.fillRect(-p.s / 2, -p.s / 2, p.s, p.s * .6); x.restore(); });
    if (++f < 90) requestAnimationFrame(tick); else x.clearRect(0, 0, c.width, c.height);
  })();
}
function qrSvg(text) {
  try { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); } catch (e) { return ''; }
}
async function copyText(t) {
  try { await navigator.clipboard.writeText(t); toast(T('copied')); } catch (e) { toast(esc(t)); }
}

/* ===================== Pastdan chiquvchi oyna ===================== */
let sheetClose = null;
function sheet(html) {
  closeSheet(true);
  const root = $('sheetRoot');
  root.innerHTML = '<div class="sheet-bg" id="sbg"></div><div class="sheet" id="sh" role="dialog"><div class="grab"></div><div class="view">' + html + '</div></div>';
  requestAnimationFrame(() => { $('sbg').classList.add('show'); $('sh').classList.add('show'); });
  $('sbg').onclick = () => closeSheet();
  if (tg && tg.BackButton) { tg.BackButton.show(); sheetClose = () => closeSheet(); tg.BackButton.onClick(sheetClose); }
  haptic('light');
  return $('sh');
}
function closeSheet(instant) {
  const sh = $('sh'), bg = $('sbg');
  if (tg && tg.BackButton && sheetClose) { tg.BackButton.offClick(sheetClose); tg.BackButton.hide(); sheetClose = null; }
  if (!sh) return;
  if (instant) { $('sheetRoot').innerHTML = ''; return; }
  sh.classList.remove('show'); bg.classList.remove('show');
  setTimeout(() => { if ($('sh') === sh) $('sheetRoot').innerHTML = ''; }, 300);
}
function confirmSheet(text, okLabel, danger) {
  return new Promise((resolve) => {
    sheet('<p class="confirm-q">' + esc(text) + '</p><button class="btn ' + (danger ? 'red' : '') + '" id="cfOk">' + esc(okLabel) + '</button><button class="btn ghost" id="cfNo">' + T('cancel') + '</button>');
    $('cfOk').onclick = () => { closeSheet(); resolve(true); };
    $('cfNo').onclick = () => { closeSheet(); resolve(false); };
  });
}

/* ===================== Rasm siqish ===================== */
function readFile(file, maxSide) {
  return new Promise((resolve, reject) => {
    if (!file) return reject(new Error(T('e_file')));
    if (file.type === 'application/pdf') {
      if (file.size > 5.5 * 1048576) return reject(new Error(T('e_file_big')));
      const r = new FileReader(); r.onload = () => resolve({ data: r.result, preview: null }); r.onerror = () => reject(new Error(T('e_file'))); r.readAsDataURL(file); return;
    }
    const img = new Image(), url = URL.createObjectURL(file);
    img.onload = () => {
      const k = Math.min(1, maxSide / Math.max(img.width, img.height));
      const c = document.createElement('canvas'); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
      const d = c.toDataURL('image/jpeg', .86); resolve({ data: d, preview: d });
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error(T('e_file'))); };
    img.src = url;
  });
}

/* ===================== Yuklash va asosiy chizish ===================== */
async function boot() {
  try {
    if (tg) { tg.ready(); tg.expand(); try { tg.setHeaderColor('#0b0b0c'); tg.setBackgroundColor('#0b0b0c'); } catch (e) { /* eski versiya */ } }
    S.b = await loadBoot();
    applyBrand();
    S.mode = S.b.web ? 'admin' : (atLeast('coach') ? 'coach' : 'sport');
    S.aid = (S.b.athletes[0] || {}).id || null;
    const hash = location.hash.replace('#', '');
    if (!S.b.web && ['balance', 'profile', 'home', 'schedule', 'shop'].includes(hash) && S.b.athletes.length) { S.mode = 'sport'; S.tab = hash; } else S.tab = TABS[S.mode]()[0][0];
    if (S.mode === 'sport' && !S.b.athletes.length) S.tab = 'home';
    render();
  } catch (e) {
    $('main').innerHTML = '<div class="err-box"><div class="empty"><div class="big">⚠️</div>' + esc(e.message) + '</div><button class="btn" onclick="location.reload()">↻</button></div>';
    if (window.FC_WEB) $('main').insertAdjacentHTML('beforeend', '<p style="text-align:center"><a class="btn ghost" style="display:inline-flex;width:auto" href="' + window.FC_WEB.rescue + '">🛟 ' + 'Favqulodda panel' + '</a></p>');
    else if (!(tg && tg.initData)) $('main').insertAdjacentHTML('beforeend', '<p class="note" style="text-align:center;padding:0 24px">' + 'Botdagi «Ilova» tugmasini yoki «📱 Ilovani ochish» → «Ilovada ochish» tugmasini bosing. · Нажмите кнопку «Ilova» в боте.</p>');
  }
  $('boot').classList.add('hide');
}

function applyBrand() {
  const b = S.b.brand, root = document.documentElement;
  if (/^#[0-9a-fA-F]{6}$/.test(b.accent)) {
    root.style.setProperty('--acc', b.accent);
    const n = parseInt(b.accent.slice(1), 16), lum = (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255));
    root.style.setProperty('--acc-ink', lum > 140 ? '#0b0b0b' : '#ffffff');
  }
  $('brand-css').textContent = b.css || '';
  document.title = b.name;
  if (!feat('animations')) $('main').classList.remove('anim');
  // Yorqin dizayn effektlari (fon nurlari, yaltirash): "Animatsiyalar" funksiyasi bilan yoqiladi
  root.classList.toggle('fx', feat('animations'));
}

const TABS = {
  sport: () => S.b.athletes.length
    ? [['home', 'tab_home', 'home'], ['schedule', 'tab_schedule', 'cal'], ['balance', 'tab_balance', 'wallet']].concat(feat('bar') ? [['shop', 'tab_bar', 'bar']] : []).concat([['profile', 'tab_profile', 'user']])
    : [['home', 'tab_home', 'home'], ['profile', 'tab_profile', 'user']],
  coach: () => [['dash', 'tab_dash', 'dash'], ['scan', 'tab_scan', 'scan'], ['receipts', 'tab_receipts', 'rcpt'], ['athletes', 'tab_athletes', 'ppl']].concat(feat('bar') ? [['bar', 'tab_bar', 'bar']] : []),
  admin: () => [['gym', 'tab_gym', 'gym'], ['athletes', 'tab_athletes', 'ppl']].concat(feat('scheduled') ? [['sched', 'tab_sched', 'msg']] : []).concat([['team', 'tab_team', 'team'], ['system', 'tab_system', 'sys']]),
};

// Telegram: faqat Trener va Sportchi. Admin paneli alohida web-ilovada.
function modesAvailable() {
  if (S.b.web) return ['admin'];
  const m = [];
  if (atLeast('coach')) m.push('coach');
  if (!atLeast('coach') || S.b.athletes.length) m.push('sport');
  return m;
}

function renderChrome() {
  const b = S.b.brand;
  $('top').innerHTML = '<div class="logo">' + HEX(getComputedStyle(document.documentElement).getPropertyValue('--acc').trim()) + '</div><div class="bn">' + esc(b.name) + '</div><div class="sp"></div>'
    + '<div class="langs">' + [['uz', 'UZ'], ['uzc', 'ЎЗ'], ['ru', 'RU']].map(([k, l]) => '<button data-act="lang" data-v="' + k + '" class="' + (S.b.me.lang === k ? 'on' : '') + '">' + l + '</button>').join('') + '</div>';
  const ms = modesAvailable();
  $('modes').innerHTML = ms.length > 1 ? '<div class="modes">' + ms.map((m) => '<button data-act="mode" data-v="' + m + '" class="' + (S.mode === m ? 'on' : '') + '">' + T('mode_' + m) + '</button>').join('') + '</div>' : '';
  $('safe').innerHTML = S.b.safe_mode && atLeast('coach') ? '<div class="safe-banner">🛡 ' + T('safe_on_banner') + '</div>' : '';
  $('nav').innerHTML = TABS[S.mode]().map(([k, l, ic]) => '<button data-act="tab" data-v="' + k + '" class="' + (S.tab === k ? 'on' : '') + '">' + svg(ic) + '<span>' + T(l) + '</span>' + (k === 'receipts' && S.data.pending ? '<i class="badge">' + S.data.pending + '</i>' : '') + '</button>').join('');
}

let renderSeq = 0;
// Bo'lim keshi: bo'limga o'tilganda oxirgi ko'rinish darhol chiqadi, yangi ma'lumot fonda kelib almashtiriladi
const cacheKey = (tab) => [S.mode, tab || S.tab, S.aid, S.b.me.lang, S.data.sys || '', S.data.rst || '', S.data.af || '', S.data.aq || ''].join('|');
async function render(keepScroll) {
  clearTimeout(S.data.presTimer);
  renderChrome();
  const seq = ++renderSeq;
  const fn = VIEW[S.tab];
  const main = $('main');
  const key = cacheKey(), cached = S.cache[key];
  if (!keepScroll) {
    main.innerHTML = cached !== undefined ? '<div class="view">' + cached + '</div>' : '<div class="view"><div class="skel"></div><div class="skel" style="height:140px"></div></div>';
    window.scrollTo(0, 0);
  }
  try {
    const html = await fn();
    if (seq !== renderSeq) return;
    if (html !== cached || keepScroll) {
      if (cached !== undefined && !keepScroll) main.classList.remove('anim');
      main.innerHTML = '<div class="view">' + html + '</div>';
      if (feat('animations')) setTimeout(() => main.classList.add('anim'), 0);
    }
    S.cache[key] = html;
    const after = AFTER[S.tab]; if (after) after();
    if (S.data.pf !== S.mode) { S.data.pf = S.mode; setTimeout(prefetchTabs, 400); }
  } catch (e) {
    if (seq !== renderSeq) return;
    main.innerHTML = '<div class="view"><div class="empty"><div class="big">⚠️</div>' + esc(e.message) + '</div><button class="btn ghost" data-act="reload">' + T('retry') + '</button></div>';
  }
}
const refresh = () => render(true);
// Qolgan bo'limlarni fonda oldindan tayyorlab qo'yadi, keyin ular bir zumda ochiladi
async function prefetchTabs() {
  for (const [t] of TABS[S.mode]()) {
    if (t === S.tab || t === 'system' || !VIEW[t] || S.cache[cacheKey(t)] !== undefined) continue;
    try { const html = await VIEW[t](); S.cache[cacheKey(t)] = html; } catch (e) { /* keyinroq */ }
  }
}
// Lug'at (24 KB) telefonda saqlanadi: server faqat o'zgarganda qayta yuboradi
async function loadBoot() {
  const c = store.get('fc_t') || {};
  const b = await api('boot', { t_lang: c.lang || '', t_hash: c.hash || '' });
  if (b.t) store.set('fc_t', { lang: b.me.lang, hash: b.t_hash, t: b.t });
  else b.t = c.t;
  return b;
}
async function reboot() { const keep = { mode: S.mode, tab: S.tab, aid: S.aid }; S.b = await loadBoot(); S.cache = {}; S.data.pf = null; applyBrand(); Object.assign(S, keep); if (!S.b.athletes.find((a) => a.id === S.aid)) S.aid = (S.b.athletes[0] || {}).id || null; refresh(); }
const curA = () => S.b.athletes.find((a) => a.id === S.aid) || S.b.athletes[0];
const athleteSeg = () => S.b.athletes.length > 1 ? '<div class="seg">' + S.b.athletes.map((a) => '<button data-act="pick" data-v="' + a.id + '" class="' + (a.id === curA().id ? 'on' : '') + '">' + esc(a.first_name) + '</button>').join('') + '</div>' : '';
const wdName = (n) => T('wd' + n);
const localDate = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

/* ===================== SPORTCHI ===================== */
const VIEW = {};
const AFTER = {};

VIEW.home = async () => {
  if (!S.b.athletes.length) {
    return '<div class="hero"><div class="bigt">' + esc(S.b.brand.name).replace(/(\S+)$/, '<span>$1</span>') + '</div></div>'
      + '<div class="box hl"><b>' + T('welcome_title') + '</b><p class="note">' + T('welcome_text') + '</p><button class="btn" data-act="anketa">' + T('register') + '</button></div>'
      + '<div class="box"><div class="k">' + T('rules') + '</div><p class="note">' + esc(S.b.rules) + '</p></div>';
  }
  const a = curA();
  // Ochilishda boot javobidagi tayyor ma'lumot ishlatiladi (bir marta)
  const pre = S.b.home; S.b.home = null;
  const [d, pr] = pre ? [pre, pre] : await Promise.all([api('today'), api('presence')]);
  S.data.presence = pr.presence;
  const mine = d.today.find((x) => x.id === a.id) || { items: [] };
  let todayHtml;
  if (!mine.items.length) {
    const next = nextSession(a);
    todayHtml = '<div class="box today"><div class="k">' + T('today') + ' · ' + wdName(S.b.weekday) + '</div><div class="ttl" style="color:var(--fg)">' + T('rest_day') + '</div>' + (next ? '<p class="note">' + T('next_session', { day: wdName(next.wd), time: next.start }) + '</p>' : '') + '</div>';
  } else {
    todayHtml = mine.items.map((it) => {
      const key = 'ready:' + a.id + ':' + localDate();
      const ready = store.get(key) || [];
      const p = it.plan;
      return '<div class="box today hl" data-s="' + it.start + '" data-e="' + it.end + '"><div class="row"><div class="f1"><div class="k">' + T('today') + ' · ' + esc(it.shift) + '</div></div>'
        + (it.in ? '<span class="pill p-ok">✓ ' + T('came_at', { time: it.in }) + '</span>' : '') + '</div>'
        + '<div class="tt-time">' + it.start + '<span>–' + it.end + '</span></div>'
        + '<div class="tt-st"><i class="dot"></i><span class="tt-tx"></span></div><div class="tt-bar"><i></i></div>'
        + (p ? '<div class="ttl">' + esc(p.title) + '</div>' + (p.note ? '<p class="note">' + esc(p.note) + '</p>' : '') : '<div class="ttl">' + T('training') + '</div>')
        + (p && p.items.length ? '<div class="k" style="margin-top:12px">' + T('bring') + '</div><div class="chips">' + p.items.map((x) => '<button class="chip ' + (ready.includes(x) ? 'on' : '') + '" data-act="ready" data-k="' + esc(key) + '" data-v="' + esc(x) + '" data-n="' + p.items.length + '">' + (ready.includes(x) ? '✓ ' : '') + esc(x) + '</button>').join('') + '</div>' : '')
        + '</div>';
    }).join('');
  }
  const streak = feat('streak') && mine.cal ? streakHtml(a.streak, Math.max(mine.best || 0, a.streak), mine.cal) : '';
  return athleteSeg() + '<div id="cardSlot">' + cardHtml(a, presenceOf(a.id)) + '</div>' + todayHtml + streak;
};
// Seriya: katta raqam, 4 haftalik kalendar, keyingi marragacha chiziq
const GOALS = [3, 5, 10, 20, 30, 50, 100, 200, 365];
function streakHtml(n, best, cal) {
  const goal = GOALS.find((g) => g > n) || n + 100, prev = [0].concat(GOALS).filter((g) => g <= n).pop();
  const pct = Math.round((n - prev) / (goal - prev) * 100);
  const head = cal.slice(0, 7).map((c) => '<b>' + wdName(c.wd).slice(0, 2) + '</b>').join('');
  const cells = cal.map((c, i) => '<i class="c-' + c.s + (i === cal.length - 1 ? ' now' : '') + '" style="animation-delay:' + i * 18 + 'ms" title="' + c.d + '">' + (+c.d.slice(8)) + '</i>').join('');
  return '<div class="box streak2' + (n ? ' hot' : '') + '"><div class="row" style="gap:14px"><div class="sn">' + n + '<small>🔥</small></div><div class="f1"><b>' + (n ? T('streak_title', { n }) : T('streak_start')) + '</b>'
    + '<div class="sub" style="margin:3px 0 0">🏆 ' + T('streak_best', { n: best }) + '</div></div></div>'
    + '<div class="goal"><div class="gt"><span>' + T('streak_next', { goal, n: goal - n }) + '</span><b>' + n + '/' + goal + '</b></div><div class="gb"><i style="width:' + pct + '%"></i></div></div>'
    + '<div class="k" style="margin-top:14px">' + T('streak_4w') + '</div><div class="cal">' + head + cells + '</div>'
    + '<div class="cal-lg"><span><i class="c-in"></i>' + T('cal_in') + '</span><span><i class="c-miss"></i>' + T('cal_miss') + '</span><span><i class="c-off"></i>' + T('cal_off') + '</span></div></div>';
}
// Bugungi mashg'ulot holati: boshlanishiga qancha qoldi / hozir ketyapti / tugadi
function dur(min) { const h = Math.floor(min / 60), m = min % 60; return (h ? T('u_h', { n: h }) + ' ' : '') + (m || !h ? T('u_m', { n: m }) : ''); }
function todayTimers() {
  const d = new Date(), now = d.getHours() * 60 + d.getMinutes();
  const mm = (t) => +t.slice(0, 2) * 60 + +t.slice(3, 5);
  document.querySelectorAll('#main .today[data-s]').forEach((el) => {
    const s = mm(el.dataset.s), e = mm(el.dataset.e), tx = el.querySelector('.tt-tx'), bar = el.querySelector('.tt-bar i');
    let st, txt, pct;
    if (now < s) { st = 'pre'; txt = T('starts_in', { t: dur(s - now) }); pct = 0; }
    else if (now < e) { st = 'live'; txt = T('going_now') + ' · ' + T('ends_in', { t: dur(e - now) }); pct = Math.round((now - s) / (e - s) * 100); }
    else { st = 'end'; txt = T('finished'); pct = 100; }
    el.dataset.st = st; tx.textContent = txt; bar.style.width = pct + '%';
  });
}
const presenceOf = (id) => (S.data.presence || []).find((x) => x.id === id) || { in_gym: false };

// Sportchi zalda bo'lsa QR o'rniga ✓. Ilova ochiq turganda holat har 5 soniyada tekshiriladi.
AFTER.home = () => {
  if (!S.b.athletes.length) return;
  todayTimers();
  const myRender = renderSeq;
  const tick = async () => {
    if (myRender !== renderSeq || S.tab !== 'home' || S.mode !== 'sport') return;
    todayTimers();
    if (!document.hidden) {
      try {
        const pr = (await api('presence')).presence;
        if (myRender !== renderSeq) return;
        const a = curA(), before = presenceOf(a.id).in_gym;
        S.data.presence = pr;
        const now = presenceOf(a.id);
        if (now.in_gym !== before && $('cardSlot')) {
          $('cardSlot').innerHTML = cardHtml(a, now, true);
          if (now.in_gym) { hapticN('success'); confetti(); }
        }
      } catch (e) { /* tarmoq uzilsa keyingi urinishda */ }
    }
    S.data.presTimer = setTimeout(tick, 5000);
  };
  clearTimeout(S.data.presTimer);
  S.data.presTimer = setTimeout(tick, 5000);
};

const CHECK_SVG = '<svg class="ck" viewBox="0 0 120 120"><circle cx="60" cy="60" r="52"/><path d="M36 62 l16 16 l32 -36"/></svg>';
function cardHtml(a, pres, animate) {
  pres = pres || { in_gym: false };
  const sh = a.shifts.length ? a.shifts[0].name.replace(/\D+/g, '') + ' · ' + a.shifts[0].start : '—';
  const mid = pres.in_gym
    ? '<div class="inside' + (animate ? ' pop' : '') + '">' + CHECK_SVG + '<div class="in-t">' + T('in_gym') + '</div><div class="in-s">' + T('in_gym_time', { since: pres.since, until: pres.until }) + '</div></div>'
    : '<div class="qr' + (animate ? ' qr-back' : '') + '">' + qrSvg(a.qr) + '</div>';
  return '<div class="mcard"><div class="row" style="gap:14px;align-items:center">'
    + '<div class="ph">' + (a.photo ? '<img src="' + esc(a.photo) + '" alt="">' : AVSVG) + '</div>'
    + '<div class="f1"><div class="k">' + T('f_last_first') + '</div><div class="nm">' + esc(a.last_name + ' ' + a.first_name) + '</div>'
    + '<div class="k" style="margin-top:8px">' + T('f_middle') + '</div><div class="md">' + esc(a.middle_name || '—') + '</div></div></div>'
    + mid
    + '<div class="grid3" style="text-align:center;margin-top:12px"><div><div class="k">ID</div><div class="v acc">' + esc(a.code) + '</div></div>'
    + '<div><div class="k">' + T('shift') + '</div><div class="v">' + esc(sh) + '</div></div>'
    + '<div><div class="k">' + T('subscription') + '</div><div class="v ' + (a.paid ? 'acc' : 'badc') + '">' + (a.paid ? T('active') : T('unpaid')) + '</div></div></div>'
    + (pres.in_gym ? '' : '<p class="sub" style="text-align:center;margin:10px 0 0">' + T('card_hint') + '</p>') + '</div>';
}

function nextSession(a) {
  const wd = S.b.weekday;
  for (let i = 1; i <= 7; i++) {
    const d = (wd + i - 1) % 7 + 1;
    const s = a.shifts.find((x) => x.days.includes(d));
    if (s) return { wd: d, start: s.start };
  }
  return null;
}

/* Bosilganda ochiladigan blok */
const fold = (title, body, open) => '<details class="fold"' + (open ? ' open' : '') + '><summary>' + title + '</summary><div class="fold-b">' + body + '</div></details>';

VIEW.schedule = async () => {
  const a = curA();
  const [w, rt, co] = await Promise.all([api('week'), feat('rating') ? api('rating') : null, feat('coaches') ? api('coaches') : null]);
  const mine = w.week.find((x) => x.id === a.id) || { days: [], attended: [] };
  const days = mine.days.slice().sort((x, y) => ((x.wd - S.b.weekday + 7) % 7) - ((y.wd - S.b.weekday + 7) % 7));
  let html = athleteSeg() + '<h2>' + T('tab_schedule') + '</h2>';
  html += fold('🗓 ' + T('my_week'), '<div class="list">' + (days.length ? days.map((d) => '<div class="li"><div class="av" style="font-size:12px">' + esc(wdName(d.wd).slice(0, 2)) + '</div><div class="t"><b>' + esc(d.title || T('training')) + '</b><span>' + esc(d.shift) + ' · ' + d.start + '</span></div>' + (d.wd === S.b.weekday ? '<span class="pill p-acc">' + T('today') + '</span>' : '') + '</div>').join('') : '<div class="empty">' + T('no_shifts') + '</div>') + '</div>');
  html += fold('⏰ ' + T('shifts_all'), S.b.shifts.map((s) => '<div class="li"><div class="t"><b>' + esc(s.name) + ' · ' + s.start + '–' + s.end + '</b><span>' + s.days.map((x) => wdName(x).slice(0, 2)).join(', ') + '</span><div class="meter"><span style="width:' + Math.min(100, s.taken / s.capacity * 100) + '%"></span></div></div><span class="pill ' + (s.taken >= s.capacity ? 'p-bad' : 'p-mute') + '">' + s.taken + '/' + s.capacity + '</span></div>').join('') || '<div class="empty">' + T('no_shifts') + '</div>');
  html += fold('✅ ' + T('visits_14'), '<div class="list">' + (mine.attended.length ? mine.attended.map((x) => '<div class="li"><div class="t"><b>' + fmtD(x.day) + '</b></div><span class="pill p-ok">' + x.time + '</span></div>').join('') : '<div class="empty" style="padding:12px">' + T('no_visits') + '</div>') + '</div>');
  if (rt) html += '<div class="box"><div class="k">' + T('rating_month') + '</div><div class="list">' + (rt.rating.length ? rt.rating.map((r, i) => '<div class="li"><b style="width:22px;color:' + (i < 3 ? 'var(--acc)' : 'var(--mute)') + '">' + (i + 1) + '</b>' + av(r.photo, r.name) + '<div class="t"><b>' + esc(r.name) + '</b></div><span class="pill p-acc">' + r.n + '</span></div>').join('') : '<div class="empty" style="padding:12px">—</div>') + '</div></div>';
  if (co && co.coaches.length) html += '<div class="box"><div class="k">' + T('coaches') + '</div><div class="list">' + co.coaches.map((c) => '<div class="li">' + av(null, c.name) + '<div class="t"><b>' + esc(c.name) + '</b><span>' + esc(c.bio || T('role_coach')) + '</span></div></div>').join('') + '</div></div>';
  return html;
};

const TX_ICON = { topup: '⬆️', cash: '💵', vznos: '🥊', bar: '🥤', card: '🪪', refund: '↩️', adjust: '✏️' };
const txRow = (x) => '<div class="li"><div class="av" style="font-size:18px">' + (TX_ICON[x.type] || '•') + '</div><div class="t"><b>' + T('tx_' + x.type) + (x.note ? ' · ' + esc(x.note) : '') + '</b><span>' + esc(String(x.created_at).slice(0, 16)) + '</span></div><b class="' + (x.amount > 0 ? 'okc' : '') + '" style="white-space:nowrap">' + (x.amount > 0 ? '+' : '') + money(x.amount) + '</b></div>';

VIEW.balance = async () => {
  const a = curA();
  const d = await api('pay_info', { athlete_id: a.id });
  S.data.payInfo = d;
  const enough = d.balance >= d.price;
  let html = athleteSeg() + '<h2>' + T('tab_balance') + '</h2>'
    + '<div class="box hl" style="text-align:center;padding:22px 14px"><div class="k">' + T('balance_now') + '</div><div style="font:800 italic 48px/1.05 var(--display);color:var(--acc);margin:8px 0 4px">' + money(d.balance) + '</div>'
    + '<div class="sub" style="margin:0">' + (a.paid ? T('paid_left', { n: a.days_left, date: fmtD(a.paid_until) }) : '<span class="badc">' + T('unpaid') + '</span>') + ' · ' + T('vznos') + ': ' + money(d.price) + '</div>'
    + (feat('auto_vznos') ? '<p class="note" style="margin:10px 0 0">' + (enough ? T('auto_ok') : T('auto_need', { need: money(d.price - d.balance) })) + '</p>' : '') + '</div>'
    + '<button class="btn xl" data-act="topup"' + (d.card_number ? '' : ' disabled') + '>＋ ' + T('topup_title') + '</button>'
    + (d.card_number ? '' : '<p class="note" style="text-align:center">' + T('no_card_number') + '</p>');
  if (d.rejected.length) html += d.rejected.map((r) => '<div class="box" style="border-color:rgba(255,77,94,.4)"><b class="badc">' + T('st_rejected') + ' · ' + money(r.amount) + '</b><p class="note" style="margin:4px 0 0">' + esc(r.reason || '') + '</p></div>').join('');
  if (d.pending.length) html += '<div class="box"><div class="k">' + T('st_pending') + '</div><div class="list">' + d.pending.map((p) => '<div class="li"><div class="t"><b>' + money(p.amount) + '</b><span>' + esc(p.created_at.slice(0, 16)) + '</span></div><span class="pill p-warn">⏳</span></div>').join('') + '</div></div>';
  html += fold('📜 ' + T('history'), '<div class="list">' + (d.history.length ? d.history.map(txRow).join('') : '<div class="empty" style="padding:12px">' + T('no_payments') + '</div>') + '</div>');
  return html;
};

/* Hisobni to'ldirish: 1) karta → To'lov qildim  2) chek + summa → Yuborish */
function topupSheet() {
  const d = S.data.payInfo;
  let rcpt = null;
  const step1 = () => {
    const sh = sheet('<div class="steps"><b class="on">1</b><i></i><b>2</b></div><h2>' + T('topup_title') + '</h2><p class="note">' + T('topup_step1') + '</p>'
      + '<div class="paycard"><div class="k" style="color:#9aa">' + T('transfer_to') + '</div><div class="pc-num">' + esc(d.card_number.replace(/(\d{4})(?=\d)/g, '$1 ')) + '</div>'
      + (d.card_holder ? '<div class="pc-holder">' + esc(d.card_holder) + '</div>' : '') + '<button class="btn sm" data-act="copy" data-v="' + esc(d.card_number) + '">📋 ' + T('copy') + '</button></div>'
      + '<div class="sub" style="margin:0">' + T('vznos') + ': ' + money(d.price) + '</div>'
      + '<button class="btn" id="tpPaid">✓ ' + T('i_paid') + '</button>');
    sh.querySelector('#tpPaid').onclick = () => { haptic(); step2(); };
  };
  const step2 = () => {
    const sh = sheet('<div class="steps"><b class="on">1</b><i class="on"></i><b class="on">2</b></div><h2>' + T('send_receipt_title') + '</h2><p class="note">' + T('topup_step2') + '</p>'
      + '<label class="upload" id="rcptBox"><input type="file" accept="image/*,application/pdf" id="rcptIn">📎 ' + T('upload_receipt') + '</label>'
      + '<div class="field"><label for="tpa">' + T('amount_paid') + '</label><input id="tpa" type="number" inputmode="numeric" min="1000" placeholder="' + d.price + '"></div>'
      + '<button class="btn" id="tpSend" disabled>' + T('send_receipt') + '</button><button class="btn ghost" id="tpBack">' + T('back') + '</button>');
    const chk = () => { $('tpSend').disabled = !(rcpt && +$('tpa').value >= 1000); };
    sh.querySelector('#rcptIn').onchange = async (ev) => {
      try { rcpt = await readFile(ev.target.files[0], 1800); $('rcptBox').innerHTML = rcpt.preview ? '<img src="' + rcpt.preview + '" alt="">' : '📄 PDF'; haptic(); chk(); } catch (e) { toast(esc(e.message), true); }
    };
    $('tpa').oninput = chk;
    $('tpBack').onclick = step1;
    $('tpSend').onclick = async () => {
      $('tpSend').disabled = true; $('tpSend').textContent = T('sending');
      try { await api('pay_upload', { athlete_id: curA().id, amount: +$('tpa').value, data: rcpt.data }); closeSheet(); hapticN('success'); confetti(); toast(T('receipt_sent')); refresh(); }
      catch (e) { toast(esc(e.message), true); $('tpSend').disabled = false; $('tpSend').textContent = T('send_receipt'); }
    };
  };
  step1();
}

/* Bar (sportchi o'zi sotib oladi) */
VIEW.shop = async () => {
  const a = curA();
  const d = await api('pay_info', { athlete_id: a.id });
  return athleteSeg() + '<h2>' + T('bar') + '</h2><div class="box row"><div class="f1"><div class="k">' + T('balance') + '</div><div class="v acc" style="font-size:22px">' + money(d.balance) + '</div></div><button class="btn sm ghost" data-act="tab" data-v="balance">＋ ' + T('topup_short') + '</button></div>'
    + '<div class="sub" style="margin:0">' + T('bar_hint') + '</div>'
    + (d.products.length ? '<div class="grid2">' + d.products.map((p) => '<div class="box prod"><b>' + esc(p.name) + '</b><div class="v">' + money(p.price) + '</div>' + (p.stock !== null ? '<div class="sub" style="margin:0">' + T('in_stock', { n: p.stock }) + '</div>' : '') + '<button class="btn sm" data-act="barbuy" data-v="' + p.id + '" data-n="' + esc(p.name) + '" data-p="' + p.price + '"' + (p.stock === 0 || p.price > d.balance ? ' disabled' : '') + '>' + (p.stock === 0 ? T('sold_out') : T('buy')) + '</button></div>').join('') + '</div>' : '<div class="box empty"><div class="big">🥤</div>' + T('no_products') + '</div>')
    + (d.bar_pending.length ? '<div class="box"><div class="k">' + T('bar_waiting') + '</div><div class="list">' + d.bar_pending.map((o) => '<div class="li"><div class="t"><b>' + esc(o.name) + (o.qty > 1 ? ' ×' + o.qty : '') + '</b><span>' + money(o.amount) + '</span></div><span class="pill p-warn">' + T('st_pending') + '</span></div>').join('') + '</div></div>' : '');
};

VIEW.profile = async () => {
  if (!S.b.athletes.length) return '<h2>' + T('tab_profile') + '</h2><button class="btn" data-act="anketa">' + T('register') + '</button>' + fold('🌐 ' + T('language'), langSeg(), true);
  const a = curA();
  const docs = { metrika: T('doc_metrika'), passport: T('doc_passport'), idcard: T('doc_idcard') };
  const rows = [[T('f_birth'), fmtD(a.birth_date) + ' · ' + T('age_n', { n: a.age })], [T('f_doc'), (docs[a.doc_type] || '') + ' ' + a.doc_number], [T('f_phone'), a.phone || '—'], [T('f_address'), a.address || '—']];
  if (feat('level') && a.level) rows.push([T('f_level'), T('lvl_' + a.level)]);
  if (feat('health') && a.health) rows.push([T('f_health'), a.health]);
  rows.push([T('shifts'), a.shifts.map((s) => s.name + ' ' + s.start).join(', ') || '—']);
  return athleteSeg() + '<div class="box row" style="gap:14px"><div class="av" style="width:58px;height:72px;border-radius:14px">' + (a.photo ? '<img src="' + esc(a.photo) + '" alt="">' : AVSVG) + '</div><div class="f1"><div style="font:800 italic 24px/1.05 var(--display);text-transform:uppercase">' + esc(a.last_name + ' ' + a.first_name) + '</div><div class="sub" style="margin:4px 0 0">' + esc(a.code) + '</div></div></div>'
    + fold('👤 ' + T('my_info'), '<div class="list">' + rows.map((r) => '<div class="li"><div class="t"><span>' + esc(r[0]) + '</span><b style="white-space:normal">' + esc(r[1]) + '</b></div></div>').join('') + '</div><button class="btn ghost sm" style="width:100%;margin-top:8px" data-act="anketa" data-v="' + a.id + '">' + T('edit') + '</button>')
    + (feat('photo') ? fold('📷 ' + T('photo'), '<label class="upload"><input type="file" accept="image/*" data-change="photo" data-id="' + a.id + '">' + (a.photo ? T('change_photo') : T('add_photo')) + '</label>') : '')
    + fold('🌐 ' + T('language'), langSeg())
    + fold('📋 ' + T('rules'), '<p class="note" style="margin:0">' + esc(S.b.rules) + '</p>')
    + (!feat('plastic_card') ? '' : a.card === 'pending' ? '<div class="box row" style="gap:12px"><div style="font-size:26px">⏳</div><div class="f1"><b>' + T('card_making') + '</b><div class="sub" style="margin:2px 0 0">' + T('card_making_sub') + '</div></div></div>'
      : a.card === 'issued' ? '<button class="btn ghost" data-act="cardlost">❓ ' + T('card_lost') + '</button>'
      : '<button class="btn ghost" data-act="cardorder">🪪 ' + T('order_card') + ' · ' + money(S.b.card_price) + '</button>');
};
const langSeg = () => '<div class="seg">' + [['uz', "O'zbekcha"], ['uzc', 'Ўзбекча'], ['ru', 'Русский']].map(([k, l]) => '<button data-act="lang" data-v="' + k + '" class="' + (S.b.me.lang === k ? 'on' : '') + '">' + l + '</button>').join('') + '</div>';

/* Anketa: o'zi ro'yxatdan o'tadi (staff=false) yoki trener/admin qo'shadi (staff=true) */
function anketa(id, staff, preset) {
  const a = id ? (preset || S.b.athletes.find((x) => x.id === id)) : {};
  const sel = new Set((a.shifts || []).map((s) => s.id));
  const f = (name, label, type, val, extra) => '<div class="field"><label for="f_' + name + '">' + label + '</label><input id="f_' + name + '" name="' + name + '" type="' + (type || 'text') + '" value="' + esc(val == null ? '' : val) + '" ' + (extra || '') + '></div>';
  const sh = sheet('<h2>' + (id ? T('edit') : (staff ? T('add_athlete') : T('register'))) + '</h2><form class="form" id="anketaForm" novalidate>'
    + f('last_name', T('f_last') + ' *', 'text', a.last_name, 'autocomplete="family-name" required')
    + f('first_name', T('f_first') + ' *', 'text', a.first_name, 'autocomplete="given-name" required')
    + f('middle_name', T('f_middle'), 'text', a.middle_name)
    + f('birth_date', T('f_birth') + ' *', 'date', a.birth_date, 'required max="' + localDate() + '"')
    + '<div class="field"><label for="f_doc_type">' + T('f_doc') + ' *</label><select id="f_doc_type" name="doc_type">' + [['metrika', T('doc_metrika')], ['idcard', T('doc_idcard')], ['passport', T('doc_passport')]].map(([k, l]) => '<option value="' + k + '"' + (a.doc_type === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select></div>'
    + f('doc_number', T('f_doc_num') + ' *', 'text', a.doc_number, 'placeholder="I-AN 1234567 / AA1234567" autocapitalize="characters"')
    + f('phone', T('f_phone') + ' *', 'tel', a.phone, 'placeholder="+998 90 123 45 67" required')
    + f('address', T('f_address'), 'text', a.address)
    + (feat('level') ? '<div class="field"><label>' + T('f_level') + '</label><div class="seg" id="lvlSeg">' + ['new', 'mid', 'pro'].map((k) => '<button type="button" data-lvl="' + k + '" class="' + (a.level === k ? 'on' : '') + '">' + T('lvl_' + k) + '</button>').join('') + '</div></div>' : '')
    + (feat('health') ? '<div class="field"><label for="f_health">' + T('f_health') + '</label><textarea id="f_health" name="health" placeholder="' + T('health_ph') + '">' + esc(a.health || '') + '</textarea></div>' : '')
    + '<div class="field"><label>' + T('f_shifts') + ' *</label><div class="chips" id="shiftChips">' + S.b.shifts.map((s) => { const full = s.taken >= s.capacity && !sel.has(s.id); return '<button type="button" class="chip ' + (sel.has(s.id) ? 'on' : '') + '" data-sid="' + s.id + '"' + (full ? ' disabled style="opacity:.4"' : '') + '>' + esc(s.name) + ' · ' + s.start + (full ? ' · ' + T('full') : '') + '</button>'; }).join('') + '</div>'
    + '<div class="sub" style="margin:4px 0 0">' + T('shifts_hint') + '</div></div>'
    + (!id ? '<label class="check"><input type="checkbox" id="consent"> <span>' + (staff ? T('consent_staff') : T('consent')) + '</span></label>' : '')
    + '<button class="btn" type="submit" id="anketaSave">' + T('save') + '</button></form>');
  let level = a.level || null;
  sh.querySelectorAll('#shiftChips .chip').forEach((c) => c.onclick = () => {
    const id2 = +c.dataset.sid;
    if (sel.has(id2)) sel.delete(id2); else { if (sel.size >= 3) return toast(T('max3'), true); sel.add(id2); }
    c.classList.toggle('on', sel.has(id2)); haptic();
  });
  sh.querySelectorAll('#lvlSeg button').forEach((b) => b.onclick = () => { level = b.dataset.lvl; sh.querySelectorAll('#lvlSeg button').forEach((x) => x.classList.toggle('on', x === b)); });
  sh.querySelector('#anketaForm').onsubmit = async (ev) => {
    ev.preventDefault();
    const fd = Object.fromEntries(new FormData(ev.target).entries());
    Object.assign(fd, { id: id || 0, level, shifts: Array.from(sel), staff: !!staff, consent: !id ? $('consent').checked : true });
    const btn = $('anketaSave'); btn.disabled = true;
    try {
      const r = await api('athlete_save', fd);
      closeSheet(); hapticN('success');
      if (staff) {
        if (r.link) setTimeout(() => shareLink(r.link, T('link_share1', { name: r.athlete.last_name + ' ' + r.athlete.first_name })), 350);
        else toast(T('saved'));
        refresh();
        return;
      }
      if (!id) { confetti(); toast(T('athlete_added', { code: esc(r.athlete.code) })); } else toast(T('saved'));
      S.aid = r.athlete.id; S.tab = 'home';
      await reboot();
    } catch (e) { toast(esc(e.message), true); btn.disabled = false; }
  };
}

VIEW.scan = async () => {
  const r = await api('roster');
  let html = '<h2>' + T('attendance') + '</h2><div class="cam" data-act="scanqr"><i style="left:22px;top:22px;border-right:0;border-bottom:0"></i><i style="right:22px;top:22px;border-left:0;border-bottom:0"></i><i style="left:22px;bottom:22px;border-right:0;border-top:0"></i><i style="right:22px;bottom:22px;border-left:0;border-top:0"></i><div class="ln"></div><b>' + T('tap_to_scan') + '</b></div>';
  if (!r.roster.length) return html + '<div class="box empty">' + T('no_shift_today') + '</div>';
  const inside = r.roster.reduce((n, s) => n + s.list.filter((x) => x.in && !x.out).length, 0);
  if (inside) html += '<button class="btn ghost" data-act="allout" data-n="' + inside + '">🚪 ' + T('all_left_btn', { n: inside }) + '</button>';
  // Smenalar ro'yxati bitta tugma ostida yig'ilgan: bosilganda ochiladi
  const came = r.roster.reduce((n, s) => n + s.list.filter((x) => x.in).length, 0), total = r.roster.reduce((n, s) => n + s.list.length, 0);
  let inner = '';
  r.roster.forEach((s) => {
    const came = s.list.filter((x) => x.in).length;
    inner += '<div class="box"><div class="row"><div class="f1"><b>' + esc(s.name) + '</b> <span class="mute" style="font-size:13px">' + s.start + '–' + s.end + '</span></div><span class="pill p-acc">' + came + '/' + s.list.length + '</span></div><div class="list">'
      + (s.list.length ? s.list.map((a) => '<div class="li"><span data-act="athlete" data-v="' + a.id + '" style="display:contents;cursor:pointer">' + av(a.photo, a.name) + '<div class="t"><b>' + esc(a.name) + '</b><span>' + (a.in ? T('came_at', { time: a.in }) + (a.out ? ' · ' + T('left_at', { time: a.out }) : '') : (a.paid ? T('not_came') : T('unpaid'))) + '</span></div></span>'
        + (a.in ? (a.out ? '<span class="pill p-mute">' + a.out + '</span>' : '<button class="btn sm ghost" data-act="checkout" data-v="' + a.id + '">' + T('left_btn') + '</button>') : '<button class="btn sm" data-act="checkin" data-v="' + a.id + '" data-s="' + s.id + '">✓</button>') + '</div>').join('') : '<div class="empty" style="padding:10px">—</div>')
      + '</div><button class="btn sm red" style="margin-top:10px" data-act="cancelshift" data-v="' + s.id + '">' + T('cancel_today') + '</button></div>';
  });
  html += '<details class="fold" id="rosterFold"' + (S.data.rosterOpen ? ' open' : '') + '><summary><span>📋 ' + esc(r.roster.map((s) => s.name).join(', ')) + '</span><span class="pill p-acc" style="margin-left:auto;margin-right:10px">' + came + '/' + total + '</span></summary><div class="fold-b roster">' + inner + '</div></details>';
  return html;
};
AFTER.scan = () => { const f = $('rosterFold'); if (f) f.ontoggle = () => { S.data.rosterOpen = f.open; }; };

function showScanned(a) {
  const t = a.today[0];
  sheet('<span class="pill ' + (a.paid ? 'p-acc' : 'p-bad') + '">' + (a.paid ? '✓ ' + T('card_found') : '⚠ ' + T('unpaid')) + '</span>'
    + '<div class="row" style="gap:14px;align-items:center;margin-top:6px"><div class="mcard" style="padding:0;border-radius:14px;width:88px;height:112px;flex:none">' + (a.photo ? '<img src="' + esc(a.photo) + '" style="width:100%;height:100%;object-fit:cover" alt="">' : AVSVG) + '</div>'
    + '<div class="f1"><div style="font:800 italic 30px/1 var(--display);text-transform:uppercase">' + esc(a.last_name + ' ' + a.first_name) + '</div><div class="md" style="color:#d6d6d6;font-weight:700;margin-top:4px">' + esc(a.middle_name || '') + '</div><div class="acc" style="font-weight:800;margin-top:6px">' + esc(a.code) + '</div></div></div>'
    + '<div class="grid3"><div class="stat"><div class="k">' + T('shift') + '</div><div class="v">' + (t ? t.start : (a.shifts[0] ? esc(a.shifts[0].start) : '—')) + '</div></div><div class="stat"><div class="k">' + T('payment') + '</div><div class="v ' + (a.paid ? 'acc' : 'badc') + '">' + (a.paid ? fmtD(a.paid_until).slice(0, 5) : T('unpaid')) + '</div></div><div class="stat"><div class="k">' + T('this_month') + '</div><div class="v">' + a.month + '</div></div></div>'
    + (a.came_today ? '<div class="box" style="text-align:center">' + T('already_came') + '</div><button class="btn ghost" data-act="closesheet">' + T('close') + '</button>'
      : '<button class="btn xl" data-act="keldi" data-v="' + a.id + '">✓ ' + T('came_btn') + '</button><button class="btn ghost" data-act="closesheet">' + T('cancel') + '</button>'));
  hapticN(a.paid ? 'success' : 'warning');
}

VIEW.dash = async () => {
  const d = await api('dash');
  S.data.pending = d.pending;
  const max = Math.max(1, ...d.chart.map((x) => x.n));
  return '<h2>' + T('today') + ' · ' + wdName(S.b.weekday) + '</h2>'
    + '<div class="grid2"><div class="stat"><div class="k">' + T('came') + '</div><div class="n acc">' + d.came + '<span style="font-size:18px;color:var(--mute)">/' + d.expected + '</span></div></div>'
    + '<div class="stat"><div class="k">' + T('athletes_active') + '</div><div class="n">' + d.active + '</div></div>'
    + '<div class="stat" data-act="tab" data-v="receipts" style="cursor:pointer"><div class="k">' + T('receipts_wait') + '</div><div class="n ' + (d.pending ? 'warnc' : '') + '">' + d.pending + '</div></div>'
    + (d.debtors !== null ? '<div class="stat" data-act="debtors" style="cursor:pointer"><div class="k">' + T('debtors') + '</div><div class="n ' + (d.debtors ? 'badc' : '') + '">' + d.debtors + '</div></div>' : '') + '</div>'
    + (d.revenue !== undefined ? '<div class="box"><div class="k">' + T('revenue_month') + '</div><div class="v" style="font-size:26px">' + money(d.revenue) + '</div></div>' : '')
    + '<div class="grid2">' + (feat('day_plan') ? '<button class="btn ghost" data-act="plans">🥊 ' + T('day_plan_short') + '</button>' : '') + (feat('broadcast') ? '<button class="btn ghost" data-act="bcast">📢 ' + T('broadcast') + '</button>' : '') + '</div>'
    + (feat('stats') ? '<div class="box"><div class="k">' + T('attendance_7') + '</div><div class="bars">' + d.chart.map((x, i) => '<div class="' + (i === 6 ? 'hi' : '') + '" style="height:' + Math.max(4, x.n / max * 100) + '%;animation-delay:' + i * 40 + 'ms"><em>' + (x.n || '') + '</em><span>' + wdName(x.wd).slice(0, 2) + '</span></div>').join('') + '</div></div>' : '')
    + (d.churn.length ? '<div class="box"><div class="k">' + T('churn_title') + '</div><div class="list">' + d.churn.map((c) => '<div class="li tap" data-act="athlete" data-v="' + c.id + '">' + av(null, c.name) + '<div class="t"><b>' + esc(c.name) + '</b><span>' + (c.last ? T('last_visit', { date: fmtD(c.last) }) : T('never_came')) + '</span></div><span class="pill p-warn">' + T('risk') + '</span></div>').join('') + '</div></div>' : '');
};

VIEW.receipts = async () => {
  const st = S.data.rst || 'pending';
  const d = await api('payments', { status: st });
  if (st === 'pending') S.data.pending = d.list.length;
  return '<h2>' + T('tab_receipts') + '</h2><div class="sub">' + T('receipts_hint') + '</div><div class="seg">' + ['pending', 'approved', 'rejected'].map((k) => '<button data-act="rst" data-v="' + k + '" class="' + (st === k ? 'on' : '') + '">' + T('st_' + k) + '</button>').join('') + '</div>'
    + (d.list.length ? d.list.map((p) => '<div class="box"><div class="row" style="align-items:flex-start">'
      + (p.pdf ? '<a class="av" href="' + esc(p.file) + '" target="_blank" rel="noopener" style="text-decoration:none">PDF</a>' : '<img src="' + esc(p.file) + '" data-act="viewimg" data-v="' + esc(p.file) + '" alt="" style="width:64px;height:80px;object-fit:cover;border-radius:10px;cursor:zoom-in;flex:none">')
      + '<div class="f1"><b>' + esc(p.name) + '</b><div class="sub" style="margin:2px 0 0">' + esc(p.code) + ' · ' + T('topup') + '</div><div class="v">' + money(p.amount) + '</div><div class="sub" style="margin:2px 0 0">' + esc(p.created_at.slice(0, 16)) + (p.reason ? ' · ' + esc(p.reason) : '') + '</div></div></div>'
      + (p.status === 'pending' ? '<div class="grid2" style="margin-top:12px"><button class="btn sm red" data-act="reject" data-v="' + p.id + '">' + T('reject') + '</button><button class="btn sm" data-act="approve" data-v="' + p.id + '" data-a="' + p.amount + '" data-n="' + esc(p.name) + '">' + T('approve') + '</button></div>' : '') + '</div>').join('')
      : '<div class="box empty"><div class="big">🧾</div>' + T('no_receipts') + '</div>');
};

VIEW.athletes = async () => {
  const f = S.data.af || '', q = S.data.aq || '';
  const d = await api('athletes', { filter: f, q });
  return '<h2>' + T('tab_athletes') + '</h2><div class="row"><div class="field f1"><input id="aq" type="search" placeholder="' + T('search_ph') + '" value="' + esc(q) + '"></div><button class="btn sm" data-act="addathlete" style="padding:13px 15px">+ ' + T('add') + '</button></div>'
    + '<div class="seg"><button data-act="af" data-v="" class="' + (!f ? 'on' : '') + '">' + T('all') + '</button>' + S.b.shifts.map((s) => '<button data-act="af" data-v="s' + s.id + '" class="' + (f === 's' + s.id ? 'on' : '') + '">' + esc(s.name) + '</button>').join('') + (feat('debtors') ? '<button data-act="af" data-v="debt" class="' + (f === 'debt' ? 'on' : '') + '">' + T('debtors') + '</button>' : '') + '</div>'
    + '<div class="sub" style="margin:0">' + T('total_n', { n: d.list.length }) + '</div>'
    + '<div class="box list">' + (d.list.length ? d.list.map((a) => '<div class="li tap" data-act="athlete" data-v="' + a.id + '">' + av(a.photo, a.name) + '<div class="t"><b>' + esc(a.name) + '</b><span>' + esc(a.code) + ' · ' + T('balance') + ': ' + money(a.balance) + '</span></div><span class="pill ' + (a.paid ? 'p-ok' : 'p-bad') + '">' + (a.paid ? fmtD(a.paid_until).slice(0, 5) : T('unpaid')) + '</span></div>').join('') : '<div class="empty">—</div>') + '</div>'
    + (feat('export') ? '<button class="btn ghost" data-act="export">' + T('export_btn') + '</button>' : '');
};
AFTER.athletes = () => {
  const i = $('aq'); let t = 0;
  i.oninput = () => { clearTimeout(t); t = setTimeout(() => { S.data.aq = i.value; refresh().then(() => { const n = $('aq'); if (n) { n.focus(); n.setSelectionRange(n.value.length, n.value.length); } }); }, 350); };
};

async function athleteSheet(id) {
  let a;
  try { a = (await api('athlete', { id })).athlete; } catch (e) { return toast(esc(e.message), true); }
  S.data.sheetA = a;
  const docs = { metrika: T('doc_metrika'), passport: T('doc_passport'), idcard: T('doc_idcard') };
  const rows = [[T('f_birth'), fmtD(a.birth_date) + ' · ' + T('age_n', { n: a.age })], [T('f_doc'), (docs[a.doc_type] || '') + ' ' + (a.doc_number || '')], [T('f_phone'), a.phone || '—'], [T('f_address'), a.address || '—'], [T('shifts'), a.shifts.map((s) => s.name + ' ' + s.start).join(', ') || '—']];
  if (a.health) rows.push([T('f_health'), a.health]);
  if (a.level) rows.push([T('f_level'), T('lvl_' + a.level)]);
  const st = a.stats;
  sheet('<div class="row" style="gap:14px"><div class="av" style="width:70px;height:88px;border-radius:14px">' + (a.photo ? '<img src="' + esc(a.photo) + '" alt="">' : AVSVG) + '</div><div class="f1"><div style="font:800 italic 26px/1.05 var(--display);text-transform:uppercase">' + esc(a.last_name + ' ' + a.first_name) + '</div><div class="mute">' + esc(a.middle_name || '') + '</div><div class="row" style="margin-top:6px;flex-wrap:wrap"><span class="pill p-acc">' + esc(a.code) + '</span><span class="pill ' + (a.paid ? 'p-ok' : 'p-bad') + '">' + (a.paid ? fmtD(a.paid_until) : T('unpaid')) + '</span></div></div></div>'
    + (S.b.web ? '' : '<button class="btn" data-act="keldi" data-v="' + a.id + '">✓ ' + T('came_btn') + '</button>')
    + '<div class="box hl"><div class="row"><div class="f1"><div class="k">' + T('balance') + '</div><div class="v" style="font-size:26px">' + money(a.balance) + '</div></div><div style="text-align:right"><div class="k">' + T('vznos') + '</div><div class="v" style="font-size:15px">' + money(a.price) + '</div></div></div>'
    + '<button class="btn sm" style="margin-top:10px;width:100%" data-act="cash" data-v="' + a.id + '">+ ' + T('add_money') + '</button>'
    + (role() === 'admin' ? '<button class="btn sm ghost" style="margin-top:8px;width:100%" data-act="adjust" data-v="' + a.id + '">✏️ ' + T('adjust') + '</button>' : '') + '</div>'
    + '<div class="box"><div class="grp">📊 ' + T('analysis') + '</div><div class="grid3" style="margin-top:8px"><div class="stat"><div class="k">' + T('rate30') + '</div><div class="v ' + (st.rate30 !== null && st.rate30 < 50 ? 'badc' : 'acc') + '">' + (st.rate30 === null ? '—' : st.rate30 + '%') + '</div></div><div class="stat"><div class="k">' + T('came30') + '</div><div class="v">' + st.came30 + '</div></div><div class="stat"><div class="k">' + T('total_visits') + '</div><div class="v">' + st.total + '</div></div></div>'
    + '<div class="list" style="margin-top:6px"><div class="li"><div class="t"><span>' + T('last_visit_l') + '</span><b>' + (st.last ? fmtD(st.last) : T('never_came')) + '</b></div></div><div class="li"><div class="t"><span>' + T('member_since') + '</span><b>' + fmtD(st.since) + '</b></div></div><div class="li"><div class="t"><span>' + T('paid_total') + '</span><b>' + money(st.paid_total) + '</b></div></div>' + (feat('bar') ? '<div class="li"><div class="t"><span>' + T('spent_bar') + '</span><b>' + money(st.spent_bar) + '</b></div></div>' : '') + '<div class="li"><div class="t"><span>' + T('streak_short') + '</span><b>' + a.streak + ' 🔥</b></div></div></div></div>'
    + '<div class="box"><div class="grp">📱 ' + T('telegram_links') + '</div>' + (a.linked.length ? '<div class="list">' + a.linked.map((l) => '<div class="li"><div class="t"><b>' + esc(l.name) + '</b><span>' + (l.blocked ? T('blocked') : T('linked_ok')) + '</span></div>' + (role() === 'admin' ? '<button class="btn sm ghost" data-act="unlink" data-v="' + a.id + '" data-u="' + l.user_id + '">✕</button>' : '') + '</div>').join('') + '</div>' : '<p class="note">' + T('no_links') + '</p>')
    + '<div class="sub" style="margin:8px 0">' + T('link_hint') + '</div><button class="btn sm ghost" style="width:100%" data-act="mklink" data-v="' + a.id + '">🔗 ' + T('make_link') + '</button></div>'
    + '<div class="box list">' + rows.map((r) => '<div class="li"><div class="t"><span>' + esc(r[0]) + '</span><b style="white-space:normal">' + esc(r[1]) + '</b></div></div>').join('') + '</div>'
    + '<button class="btn ghost" data-act="editathlete" data-v="' + a.id + '">' + T('edit') + '</button>'
    + '<div class="box"><div class="k">' + T('visits') + '</div><div class="list">' + (a.visits.length ? a.visits.map((v) => '<div class="li"><div class="t"><b>' + fmtD(v.day) + '</b></div><span class="pill p-ok">' + v.in + (v.out ? '–' + v.out : '') + '</span></div>').join('') : '<div class="empty" style="padding:10px">' + T('no_visits') + '</div>') + '</div></div>'
    + (a.tx.length ? '<div class="box"><div class="k">' + T('history') + '</div><div class="list">' + a.tx.map(txRow).join('') + '</div></div>' : '')
    + '<div class="grid2">' + (role() === 'admin' && feat('plastic_card') ? '<button class="btn ghost sm" data-act="printcard" data-v="' + a.id + '">🖨 ' + T('print_card') + '</button>' : '') + '<button class="btn ghost sm" data-act="reissue" data-v="' + a.id + '">↻ ' + T('reissue_qr') + '</button></div>'
    + (role() === 'admin' ? '<button class="btn red sm" data-act="archive" data-v="' + a.id + '">' + T('archive') + '</button>' : ''));
}

/* Bar (trener) */
VIEW.bar = async () => {
  const d = await api('bar');
  return '<h2>' + T('tab_bar') + '</h2><div class="sub">' + T('bar_coach_hint') + '</div><div class="grid2"><div class="stat"><div class="k">' + T('bar_today') + '</div><div class="n" style="font-size:24px;margin-top:10px">' + money(d.today) + '</div></div><div class="stat"><div class="k">' + T('bar_to_give') + '</div><div class="n ' + (d.pending.length ? 'warnc' : '') + '">' + d.pending.length + '</div></div></div>'
    + '<div class="box"><div class="k">' + T('bar_to_give') + '</div><div class="list">' + (d.pending.length ? d.pending.map((o) => '<div class="li">' + av(null, o.last_name + ' ' + o.first_name) + '<div class="t"><b>' + esc(o.name) + (o.qty > 1 ? ' ×' + o.qty : '') + '</b><span>' + esc(o.last_name + ' ' + o.first_name) + ' · ' + esc(o.created_at.slice(11, 16)) + '</span></div><button class="btn sm ghost" data-act="barhandle" data-v="' + o.id + '" data-g="0" aria-label="cancel">✕</button><button class="btn sm" data-act="barhandle" data-v="' + o.id + '" data-g="1">' + T('given') + '</button></div>').join('') : '<div class="empty" style="padding:12px">' + T('bar_nothing') + '</div>') + '</div></div>'
    + '<div class="box"><div class="k">' + T('bar_recent') + '</div><div class="list">' + d.recent.map((o) => '<div class="li"><div class="t"><b>' + esc(o.name) + (o.qty > 1 ? ' ×' + o.qty : '') + '</b><span>' + esc(o.last_name + ' ' + o.first_name) + ' · ' + esc(o.created_at.slice(5, 16)) + '</span></div><span class="pill ' + (o.status === 'given' ? 'p-ok' : o.status === 'pending' ? 'p-warn' : 'p-mute') + '">' + money(o.amount) + '</span></div>').join('') + '</div></div>';
};

async function plansSheet() {
  let pl;
  try { pl = await api('plans'); } catch (e) { return toast(esc(e.message), true); }
  S.data.plans = pl.plans; S.data.catalog = pl.catalog;
  sheet('<h2>' + T('day_plan') + '</h2><p class="note">' + T('day_plan_hint') + '</p><div class="box list">' + [1, 2, 3, 4, 5, 6, 7].map((d) => { const p = pl.plans.find((x) => +x.weekday === d && +x.shift_id === 0); return '<div class="li tap" data-act="plan" data-wd="' + d + '" data-s="0"><div class="av" style="font-size:12px">' + esc(wdName(d).slice(0, 2)) + '</div><div class="t"><b>' + esc(wdName(d)) + '</b><span>' + (p ? esc(p.title) + (p.items.length ? ' · 🎒 ' + p.items.length : '') : T('not_set')) + '</span></div><span class="pill ' + (p ? 'p-acc' : 'p-mute') + '">' + (p ? '✓' : '+') + '</span></div>'; }).join('') + '</div>');
}

/* Admin: Zal (smenlar, narxlar, bar mahsulotlari, karta buyurtmalari) */
VIEW.gym = async () => {
  const [bar, co] = await Promise.all([feat('bar') ? api('bar') : null, feat('plastic_card') ? api('card_orders') : null]);
  const gi = await api('gym_info');
  let html = '<h2>' + T('tab_gym') + '</h2>'
    + '<div class="paycard"><div class="k" style="color:#9aa">💳 ' + T('pay_card') + '</div><div class="pc-num">' + (gi.card_number ? esc(gi.card_number.replace(/(\d{4})(?=\d)/g, '$1 ')) : '— — — —') + '</div><div class="pc-holder">' + esc(gi.card_holder || T('card_not_set')) + '</div>'
    + '<div class="row" style="margin-top:8px;flex-wrap:wrap;gap:6px"><span class="pill p-mute">1 · ' + money(S.b.prices[1]) + '</span><span class="pill p-mute">2 · ' + money(S.b.prices[2]) + '</span><span class="pill p-mute">3 · ' + money(S.b.prices[3]) + '</span><span class="pill p-mute">🪪 ' + money(S.b.card_price) + '</span></div>'
    + '<button class="btn sm" style="margin-top:10px" data-act="gymset">✏️ ' + T('edit_card_prices') + '</button></div>'
    + (feat('day_plan') ? '<button class="btn ghost" data-act="plans">🥊 ' + T('day_plan_short') + '</button>' : '')
    + '<div class="box"><div class="grp">' + T('shifts') + '</div><div class="list">' + S.b.shifts.map((s) => '<div class="li tap" data-act="shift" data-v="' + s.id + '"><div class="t"><b>' + esc(s.name) + ' · ' + s.start + '–' + s.end + '</b><span>' + s.days.map((d) => wdName(d).slice(0, 2)).join(', ') + '</span></div><span class="pill p-mute">' + s.taken + '/' + s.capacity + '</span></div>').join('') + (S.b.shifts.length ? '' : '<div class="empty">' + T('no_shifts') + '</div>') + '</div>'
    + '<button class="btn ghost" data-act="shift" data-v="0">+ ' + T('add_shift') + '</button></div>';
  if (bar) html += '<div class="box"><div class="grp">🥤 ' + T('bar_products') + '</div><div class="list">' + bar.products.map((p) => '<div class="li tap" data-act="product" data-v="' + p.id + '"><div class="t"><b>' + esc(p.name) + '</b><span>' + money(p.price) + (p.stock !== null ? ' · ' + T('in_stock', { n: p.stock }) : ' · ' + T('unlimited')) + '</span></div>' + (p.active ? '' : '<span class="pill p-mute">' + T('hidden') + '</span>') + '</div>').join('') + (bar.products.length ? '' : '<div class="empty">' + T('no_products') + '</div>') + '</div>'
    + '<button class="btn ghost" data-act="product" data-v="0">+ ' + T('add_product') + '</button></div>';
  if (co) html += '<div class="box"><div class="grp">🪪 ' + T('card_orders') + '</div><div class="list">' + (co.list.length ? co.list.map((o) => '<div class="li"><div class="t"><b>' + esc(o.last_name + ' ' + o.first_name) + (+o.reissue ? ' <span class="pill p-warn">🔁 ' + T('card_reissue_tag') + '</span>' : '') + '</b><span>' + esc(o.code) + ' · ' + esc(o.created_at.slice(0, 16)) + '</span></div><button class="btn sm" data-act="printcard" data-v="' + o.athlete_id + '">🖨</button><button class="btn sm ghost" data-act="carddone" data-v="' + o.id + '">✓</button></div>').join('') : '<div class="empty" style="padding:10px">' + T('no_card_orders') + '</div>') + '</div></div>';
  if (bar) S.data.allProducts = bar.products;
  return html;
};

function productSheet(id) {
  const p = (S.data.allProducts || []).find((x) => x.id === id) || { name: '', price: '', stock: null, active: true };
  sheet('<h2>' + (id ? esc(p.name) : T('add_product')) + '</h2><form class="form" id="prF">'
    + '<div class="field"><label for="prn">' + T('product_name') + '</label><input id="prn" value="' + esc(p.name) + '" maxlength="80" placeholder="Suv 0.5 l"></div>'
    + '<div class="grid2"><div class="field"><label for="prp">' + T('price') + '</label><input id="prp" type="number" inputmode="numeric" value="' + esc(p.price) + '"></div><div class="field"><label for="prs">' + T('stock') + '</label><input id="prs" type="number" inputmode="numeric" value="' + (p.stock === null ? '' : p.stock) + '" placeholder="∞"></div></div>'
    + '<div class="sub" style="margin:0">' + T('stock_hint') + '</div>'
    + (id ? '<label class="check"><input type="checkbox" id="prh"' + (p.active ? '' : ' checked') + '> <span>' + T('hide_product') + '</span></label>' : '')
    + '<button class="btn" type="submit">' + T('save') + '</button></form>');
  $('prF').onsubmit = async (ev) => {
    ev.preventDefault();
    try { await api('product_save', { id, name: $('prn').value, price: +$('prp').value, stock: $('prs').value === '' ? null : +$('prs').value, inactive: id ? $('prh').checked : false }); closeSheet(); toast(T('saved')); refresh(); } catch (e) { toast(esc(e.message), true); }
  };
}

/* Admin: rejali xabarlar va cron */
VIEW.sched = async () => {
  const d = await api('sched_list');
  S.data.sched = d.list;
  const ago = d.cron_last ? Math.round((Date.now() / 1000 - d.cron_last) / 60) : null;
  const ok = ago !== null && ago <= 10;
  const tgt = (t) => t.startsWith('shift:') ? ((S.b.shifts.find((s) => 'shift:' + s.id === t) || {}).name || t) : T('tg_' + t);
  const when = (m) => m.kind === 'once' ? fmtD(m.run_date) + ' ' + m.time : (m.kind === 'daily' ? T('every_day') : m.days.split(',').map((x) => wdName(+x).slice(0, 2)).join(', ')) + ' · ' + m.time;
  return '<h2>' + T('tab_sched') + '</h2><div class="sub">' + T('sched_hint') + '</div>'
    + '<div class="box ' + (ok ? 'hl' : '') + '"><div class="row"><div class="f1"><div class="k">' + T('cron_status') + '</div><b class="' + (ok ? 'okc' : 'warnc') + '">' + (ago === null ? T('cron_never') : T('cron_ago', { n: ago })) + '</b></div><button class="btn sm ghost" data-act="cronrun">▶ ' + T('run_now') + '</button></div>'
    + '<p class="note" style="margin:10px 0 6px">' + T('cron_help') + '</p><div class="copy" style="font-size:12px;letter-spacing:0"><span style="word-break:break-all">*/5 * * * * ' + esc(d.cron_cmd) + '</span><button class="btn sm ghost" data-act="copy" data-v="' + esc(d.cron_cmd) + '">' + T('copy') + '</button></div>'
    + '<p class="note" style="margin:10px 0 6px">' + T('cron_url_help') + '</p><div class="copy" style="font-size:12px;letter-spacing:0"><span style="word-break:break-all">' + esc(d.cron_url) + '</span><button class="btn sm ghost" data-act="copy" data-v="' + esc(d.cron_url) + '">' + T('copy') + '</button></div></div>'
    + '<button class="btn" data-act="sched" data-v="0">+ ' + T('sched_add') + '</button>'
    + (d.list.length ? d.list.map((m) => '<div class="box"><div class="row" style="align-items:flex-start"><div class="f1 tap" data-act="sched" data-v="' + m.id + '" style="cursor:pointer"><div class="k">' + esc(when(m)) + ' · ' + esc(tgt(m.target)) + '</div><p class="note" style="margin:6px 0 0;color:var(--fg)">' + esc(m.text.length > 140 ? m.text.slice(0, 140) + '…' : m.text) + '</p>' + (m.last_sent ? '<div class="sub" style="margin:6px 0 0">' + T('last_sent', { date: fmtD(m.last_sent) }) + '</div>' : '') + '</div><button class="sw ' + (+m.active ? 'on' : '') + '" data-act="schedtg" data-v="' + m.id + '" aria-label="on"></button></div></div>').join('')
      : '<div class="box empty"><div class="big">🗓</div>' + T('sched_empty') + '</div>');
};

function schedSheet(id) {
  const m = (S.data.sched || []).find((x) => +x.id === id) || { text: '', target: 'athletes', kind: 'weekly', days: '1,3,5', time: '09:00', run_date: localDate() };
  let kind = m.kind; const days = new Set(String(m.days).split(',').map(Number));
  const targets = [['athletes', T('tg_athletes')], ['all', T('tg_all')], ['debtors', T('tg_debtors')], ['staff', T('tg_staff')]].concat(S.b.shifts.map((s) => ['shift:' + s.id, s.name]));
  const sh = sheet('<h2>' + (id ? T('edit') : T('sched_add')) + '</h2><form class="form" id="scF">'
    + '<div class="field"><label for="sct">' + T('msg_text') + '</label><textarea id="sct" maxlength="3500" placeholder="' + T('sched_ph') + '">' + esc(m.text) + '</textarea></div>'
    + '<div class="field"><label for="scg">' + T('to_whom') + '</label><select id="scg">' + targets.map(([k, l]) => '<option value="' + esc(k) + '"' + (m.target === k ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</select></div>'
    + '<div class="field"><label>' + T('repeat') + '</label><div class="seg" id="scK">' + [['weekly', T('k_weekly')], ['daily', T('k_daily')], ['once', T('k_once')]].map(([k, l]) => '<button type="button" data-k="' + k + '" class="' + (kind === k ? 'on' : '') + '">' + l + '</button>').join('') + '</div></div>'
    + '<div class="field" id="scDays"><label>' + T('days') + '</label><div class="chips">' + [1, 2, 3, 4, 5, 6, 7].map((d) => '<button type="button" class="chip ' + (days.has(d) ? 'on' : '') + '" data-d="' + d + '">' + wdName(d).slice(0, 2) + '</button>').join('') + '</div></div>'
    + '<div class="grid2"><div class="field" id="scDate"><label for="scd">' + T('date') + '</label><input id="scd" type="date" value="' + esc(m.run_date || '') + '"></div><div class="field"><label for="scm">' + T('time') + '</label><input id="scm" type="time" value="' + esc(m.time) + '"></div></div>'
    + '<button class="btn" type="submit">' + T('save') + '</button><button class="btn ghost" type="button" id="scTest">' + T('send_test') + '</button>'
    + (id ? '<button class="btn red" type="button" id="scDel">' + T('delete') + '</button>' : '') + '</form>');
  const vis = () => { $('scDays').hidden = kind !== 'weekly'; $('scDate').hidden = kind !== 'once'; };
  sh.querySelectorAll('#scK button').forEach((b) => b.onclick = () => { kind = b.dataset.k; sh.querySelectorAll('#scK button').forEach((x) => x.classList.toggle('on', x === b)); vis(); });
  sh.querySelectorAll('[data-d]').forEach((b) => b.onclick = () => { const d = +b.dataset.d; days.has(d) ? days.delete(d) : days.add(d); b.classList.toggle('on', days.has(d)); haptic(); });
  vis();
  $('scF').onsubmit = async (ev) => {
    ev.preventDefault();
    try { await api('sched_save', { id, text: $('sct').value, target: $('scg').value, kind, days: Array.from(days), time: $('scm').value, run_date: $('scd').value }); closeSheet(); toast(T('saved')); hapticN('success'); refresh(); } catch (e) { toast(esc(e.message), true); }
  };
  $('scTest').onclick = async () => { try { await api('sched_test', { text: $('sct').value }); toast(T('test_sent')); } catch (e) { toast(esc(e.message), true); } };
  if ($('scDel')) $('scDel').onclick = async () => { try { await api('sched_delete', { id }); closeSheet(); toast(T('deleted')); refresh(); } catch (e) { toast(esc(e.message), true); } };
}

function planSheet(wd, sid) {
  const p = (S.data.plans || []).find((x) => +x.weekday === wd && +x.shift_id === sid) || {};
  const items = new Set(p.items || []);
  const presets = ['Texnika', 'Kross + Fizika', 'Sparring', 'Fizika (OFP)', 'Lapa ishi', "Cho'zilish"];
  const sh = sheet('<h2>' + wdName(wd) + '</h2><div class="sub">' + esc(sid ? (S.b.shifts.find((s) => s.id === sid) || {}).name : T('all_shifts')) + '</div><form class="form" id="planF">'
    + '<div class="field"><label for="pt">' + T('plan_type') + '</label><input id="pt" name="title" value="' + esc(p.title || '') + '" maxlength="80" required></div>'
    + '<div class="chips">' + presets.map((x) => '<button type="button" class="chip" data-pre="' + esc(x) + '">' + esc(x) + '</button>').join('') + '</div>'
    + '<div class="field"><label for="pn">' + T('plan_note') + '</label><textarea id="pn" name="note" maxlength="500">' + esc(p.note || '') + '</textarea></div>'
    + '<div class="field"><label>' + T('bring') + '</label><div class="chips" id="itemChips">' + Array.from(new Set((S.data.catalog || []).concat(Array.from(items)))).map((x) => '<button type="button" class="chip ' + (items.has(x) ? 'on' : '') + '" data-it="' + esc(x) + '">' + esc(x) + '</button>').join('') + '</div></div>'
    + '<div class="row"><div class="field f1"><input id="newItem" placeholder="' + T('add_item_ph') + '" maxlength="40"></div><button type="button" class="btn sm ghost" id="addItem">+</button></div>'
    + '<button class="btn" type="submit">' + T('save') + '</button>' + (p.title ? '<button class="btn red" type="button" id="planDel">' + T('delete') + '</button>' : '') + '</form>');
  sh.querySelectorAll('[data-pre]').forEach((b) => b.onclick = () => { $('pt').value = b.dataset.pre; haptic(); });
  const bindIt = (b) => b.onclick = () => { const x = b.dataset.it; items.has(x) ? items.delete(x) : items.add(x); b.classList.toggle('on', items.has(x)); haptic(); };
  sh.querySelectorAll('[data-it]').forEach(bindIt);
  $('addItem').onclick = () => {
    const v = $('newItem').value.trim(); if (!v) return;
    items.add(v); const b = document.createElement('button'); b.type = 'button'; b.className = 'chip on'; b.dataset.it = v; b.textContent = v; bindIt(b); $('itemChips').appendChild(b); $('newItem').value = '';
  };
  $('planF').onsubmit = async (ev) => {
    ev.preventDefault();
    try { await api('plan_save', { weekday: wd, shift_id: sid, title: $('pt').value, note: $('pn').value, items: Array.from(items) }); closeSheet(); toast(T('saved')); hapticN('success'); refresh(); } catch (e) { toast(esc(e.message), true); }
  };
  if ($('planDel')) $('planDel').onclick = async () => { try { await api('plan_delete', { weekday: wd, shift_id: sid }); closeSheet(); toast(T('deleted')); refresh(); } catch (e) { toast(esc(e.message), true); } };
}

function shiftSheet(id) {
  const s = S.b.shifts.find((x) => x.id === id) || { name: '', start: '15:00', end: '16:30', capacity: 20, days: [1, 3, 5] };
  const days = new Set(s.days);
  const sh = sheet('<h2>' + (id ? esc(s.name) : T('add_shift')) + '</h2><form class="form" id="shF">'
    + '<div class="field"><label for="sn">' + T('shift_name') + '</label><input id="sn" value="' + esc(s.name) + '" placeholder="1-smen" maxlength="64" required></div>'
    + '<div class="field"><label>' + T('days') + '</label><div class="chips">' + [1, 2, 3, 4, 5, 6, 7].map((d) => '<button type="button" class="chip ' + (days.has(d) ? 'on' : '') + '" data-d="' + d + '">' + wdName(d) + '</button>').join('') + '</div></div>'
    + '<div class="grid2"><div class="field"><label for="ss">' + T('start') + '</label><input id="ss" type="time" value="' + s.start + '"></div><div class="field"><label for="se">' + T('end') + '</label><input id="se" type="time" value="' + s.end + '"></div></div>'
    + '<div class="field"><label for="sc">' + T('capacity') + '</label><input id="sc" type="number" inputmode="numeric" min="1" max="500" value="' + s.capacity + '"></div>'
    + (id ? '<label class="check"><input type="checkbox" id="snotify"> <span>' + T('notify_change') + '</span></label>' : '')
    + '<button class="btn" type="submit">' + T('save') + '</button>' + (id ? '<button class="btn red" type="button" id="shDel">' + T('delete') + '</button>' : '') + '</form>');
  sh.querySelectorAll('[data-d]').forEach((b) => b.onclick = () => { const d = +b.dataset.d; days.has(d) ? days.delete(d) : days.add(d); b.classList.toggle('on', days.has(d)); haptic(); });
  $('shF').onsubmit = async (ev) => {
    ev.preventDefault();
    try { await api('shift_save', { id, name: $('sn').value, start: $('ss').value, end: $('se').value, capacity: +$('sc').value, days: Array.from(days), notify: id ? $('snotify').checked : false }); closeSheet(); toast(T('saved')); await reboot(); } catch (e) { toast(esc(e.message), true); }
  };
  if ($('shDel')) $('shDel').onclick = async () => { if (!(await confirmSheet(T('delete_shift_q'), T('delete'), true))) return; try { await api('shift_delete', { id }); toast(T('deleted')); await reboot(); } catch (e) { toast(esc(e.message), true); } };
}

async function gymSettings() {
  const sh = sheet('<h2>' + T('gym_settings') + '</h2><form class="form" id="gsF">'
    + ('<div class="grp">' + T('prices') + '</div><div class="grid3">' + [1, 2, 3].map((n) => '<div class="field"><label for="p' + n + '">' + n + ' ' + T('shift_short') + '</label><input id="p' + n + '" type="number" inputmode="numeric" value="' + S.b.prices[n] + '"></div>').join('') + '</div>'
      + '<div class="field"><label for="cn">' + T('card_number') + '</label><input id="cn" inputmode="numeric" placeholder="8600 0000 0000 0000"></div><div class="field"><label for="ch">' + T('card_holder') + '</label><input id="ch"></div>'
      + '<div class="field"><label for="cp">' + T('plastic_price') + '</label><input id="cp" type="number" inputmode="numeric" value="' + S.b.card_price + '"></div>')
    + '<div class="grp">' + T('attendance') + '</div><div class="field"><label for="cm">' + T('auto_out') + '</label><select id="cm"><option value="shift_end">' + T('out_shift_end') + '</option><option value="hours">' + T('out_hours') + '</option></select></div>'
    + '<div class="grid2"><div class="field"><label for="chh">' + T('hours') + '</label><input id="chh" type="number" min="1" max="12" value="2"></div><div class="field"><label for="rb">' + T('remind_before') + '</label><input id="rb" type="number" min="10" max="600" value="60"></div></div>'
    + '<div class="field"><label for="rl">' + T('rules') + '</label><textarea id="rl" maxlength="2000">' + esc(S.b.rules) + '</textarea></div>'
    + '<button class="btn" type="submit">' + T('save') + '</button></form>');
  try { const d = await api('gym_info'); $('cn').value = d.card_number; $('ch').value = d.card_holder; $('cm').value = d.checkout_mode; $('chh').value = d.checkout_hours; $('rb').value = d.remind_before_min; } catch (e) { /* majburiy emas */ }
  sh.querySelector('#gsF').onsubmit = async (ev) => {
    ev.preventDefault();
    const p = { checkout_mode: $('cm').value, checkout_hours: $('chh').value, remind_before_min: $('rb').value, rules: $('rl').value };
    if ($('p1')) Object.assign(p, { price_1: $('p1').value, price_2: $('p2').value, price_3: $('p3').value, card_number: $('cn').value, card_holder: $('ch').value, card_price: $('cp').value });
    try { await api('gym_save', p); closeSheet(); toast(T('saved')); await reboot(); } catch (e) { toast(esc(e.message), true); }
  };
}

/* ===================== ADMIN ===================== */
VIEW.features = async () => {
  const d = await api('features');
  const groups = {};
  d.list.forEach((f) => { (groups[f.group] = groups[f.group] || []).push(f); });
  const on = d.list.filter((f) => f.on && f.ready).length, ready = d.list.filter((f) => f.ready).length;
  return '<h2>' + T('tab_features') + '</h2><div class="sub">' + T('features_count', { on, all: ready }) + '</div>'
    + Object.keys(groups).map((g) => '<div class="box"><div class="grp">' + esc(g) + '</div>' + groups[g].map((f) => '<div class="tg"><div class="t">' + esc(f.name) + (f.ready ? (f.core ? '<span>' + T('core_feature') + '</span>' : '') : '<span>' + T('next_stage') + '</span>') + '</div><button class="sw ' + (f.on ? 'on' : '') + '" data-act="feat" data-v="' + f.k + '" aria-label="' + esc(f.name) + '"' + (f.ready ? '' : ' disabled') + '></button></div>').join('') + '</div>').join('');
};

VIEW.brand = async () => {
  const b = S.b.brand;
  return '<h2>' + T('tab_brand') + '</h2><div class="sub">' + T('brand_hint') + '</div><form class="form box" id="brF">'
    + '<div class="field"><label for="bn">' + T('gym_name') + '</label><input id="bn" value="' + esc(b.name) + '" maxlength="40"></div>'
    + '<div class="field"><label for="bs">' + T('gym_sub') + '</label><input id="bs" value="' + esc(b.sub) + '" maxlength="40"></div>'
    + '<div class="field"><label>' + T('accent') + '</label><div class="swatches">' + ['#D4FF00', '#FF5A00', '#00E5FF', '#F3D58A', '#FF3B5C', '#9D7BFF', '#3DDC84'].map((c) => '<button type="button" style="background:' + c + '" data-col="' + c + '" class="' + (b.accent.toUpperCase() === c ? 'on' : '') + '" aria-label="' + c + '"></button>').join('') + '<input type="color" id="bc" value="' + esc(b.accent) + '" aria-label="' + T('accent') + '"></div></div>'
    + '<div class="field"><label for="bcss">' + T('custom_css') + '</label><textarea id="bcss" class="code" spellcheck="false" placeholder=".mcard { border-radius: 30px; }">' + esc(b.css) + '</textarea><div class="sub" style="margin:0">' + T('css_hint') + '</div></div>'
    + '<button class="btn" type="submit">' + T('save') + '</button></form>';
};
AFTER.brand = () => {
  const setCol = (c) => { $('bc').value = c; document.documentElement.style.setProperty('--acc', c); document.querySelectorAll('[data-col]').forEach((x) => x.classList.toggle('on', x.dataset.col === c)); haptic(); };
  document.querySelectorAll('[data-col]').forEach((b) => b.onclick = () => setCol(b.dataset.col));
  $('bc').oninput = () => setCol($('bc').value.toUpperCase());
  $('bcss').oninput = () => { $('brand-css').textContent = $('bcss').value; };
  $('brF').onsubmit = async (ev) => {
    ev.preventDefault();
    try { await api('brand_save', { name: $('bn').value, sub: $('bs').value, accent: $('bc').value, css: $('bcss').value }); toast(T('saved')); hapticN('success'); await reboot(); } catch (e) { toast(esc(e.message), true); }
  };
};

VIEW.team = async () => {
  const d = await api('staff');
  return '<h2>' + T('tab_team') + '</h2>'
    + '<div class="grid2"><button class="btn" data-act="invite" data-v="coach">+ ' + T('add_coach') + '</button><button class="btn" data-act="addathlete">+ ' + T('add_athlete') + '</button></div>'
    + '<div class="box"><div class="k">' + T('staff') + '</div><div class="list">' + d.list.map((u) => '<div class="li tap" data-act="staffu" data-v="' + u.id + '" data-r="' + u.role + '" data-n="' + esc((u.first_name || '') + ' ' + (u.last_name || '')) + '">' + av(null, u.first_name) + '<div class="t"><b>' + esc((u.first_name || '') + ' ' + (u.last_name || '')) + '</b><span>' + (u.username ? '@' + esc(u.username) : '') + '</span></div><span class="pill ' + (u.role === 'admin' ? 'p-acc' : 'p-ok') + '">' + T('role_' + u.role) + '</span></div>').join('') + '</div></div>'
    + '<div class="box"><div class="k">' + T('coach_can') + '</div><p class="note">' + T('coach_can_text') + '</p></div>'
    + '<button class="btn ghost" data-act="invite" data-v="admin">+ ' + T('add_admin') + '</button>';
};

VIEW.system = async () => {
  const sub = S.data.sys || 'health';
  const seg = '<div class="seg">' + [['health', T('h_tab')], ['features', T('tab_features')], ['brand', T('tab_brand')]].map(([k, l]) => '<button data-act="sys" data-v="' + k + '" class="' + (sub === k ? 'on' : '') + '">' + l + '</button>').join('') + '</div>';
  if (sub === 'features') return seg + await VIEW.features();
  if (sub === 'brand') { setTimeout(() => AFTER.brand(), 0); return seg + await VIEW.brand(); }
  const d = await api('health');
  return seg + healthHtml(d) + '<div class="box"><div class="grp">🛡 ' + T('safe_mode') + '</div><p class="note">' + T('safe_hint') + '</p><div class="tg"><div class="t">' + T('safe_mode') + '</div><button class="sw ' + (d.safe_mode ? 'on' : '') + '" data-act="safe"></button></div></div>'
    + '<div class="box"><div class="grp">🗄 ' + T('backups') + '</div><div class="list">' + (d.backups.length ? d.backups.map((b) => '<div class="li"><div class="t"><b>' + new Date(b.time * 1000).toLocaleString('ru-RU').slice(0, 17) + '</b><span>' + esc(b.file.replace(/^zaxira-[0-9-]+-|\.sql\.gz$/g, '')) + ' · ' + Math.round(b.size / 1024) + ' KB</span></div><button class="btn sm ghost" data-act="restore" data-v="' + esc(b.file) + '">' + T('restore') + '</button></div>').join('') : '<div class="empty" style="padding:10px">' + T('no_backups') + '</div>') + '</div>'
    + '<div class="grid2" style="margin-top:10px"><button class="btn sm" data-act="backup">' + T('backup_now') + '</button><button class="btn sm ghost" data-act="backup" data-v="send">' + T('backup_send') + '</button></div></div>'
    + (feat('mcp') ? '<div class="box"><div class="grp">🤖 MCP</div><p class="note">' + T('mcp_hint') + '</p><div class="copy" style="font-size:12px;letter-spacing:0"><span style="word-break:break-all" id="mcpUrl">' + esc(d.mcp_url) + '</span><button class="btn sm ghost" data-act="copy" data-v="' + esc(d.mcp_url) + '">' + T('copy') + '</button></div><button class="btn sm red" style="margin-top:10px" data-act="mcpregen">↻ ' + T('mcp_regen') + '</button></div>' : '')
    + '<div class="box"><div class="grp">🛟 ' + T('reserve_panel') + '</div><p class="note">' + T('reserve_hint') + '</p>' + (window.FC_WEB ? '<div class="grid2"><a class="btn sm ghost" href="' + window.FC_WEB.rescue + '">' + T('open') + '</a><a class="btn sm red" href="' + window.FC_WEB.logout + '">' + T('logout') + '</a></div>' : '') + '</div>'
    + '<div class="box"><div class="k">' + T('activity') + '</div><div class="list">' + d.log.map((l) => '<div class="li"><div class="t"><b style="white-space:normal">' + esc(l.action) + '</b><span>' + esc(l.who) + ' · ' + esc(l.created_at.slice(5, 16)) + '</span></div></div>').join('') + '</div></div>';
};
function healthHtml(d) {
  const lab = { ok: ['✅', T('h_ok')], warn: ['⚠️', T('h_warn')], fail: ['⛔', T('h_fail')] }[d.summary];
  return '<h2>' + T('tab_system') + '</h2><div class="box hstate ' + d.summary + '" id="hbox"><div class="ring">' + lab[0] + '</div><div class="f1"><b style="font-size:18px">' + lab[1] + '</b><div class="sub" style="margin:2px 0 0">' + T('checked_at', { time: new Date().toTimeString().slice(0, 5) }) + '</div></div></div>'
    + '<button class="btn" data-act="fix" id="fixBtn">🛠 ' + T('fix_all') + '</button><div id="fixRes"></div>'
    + '<div class="box">' + d.checks.map((c) => '<div class="chk ' + c.status + '"><span class="dot"></span><div class="f1" style="min-width:0"><b style="font-size:14px">' + esc(c.name) + '</b><div class="sub" style="margin:1px 0 0;word-break:break-word">' + esc(c.msg) + '</div></div></div>').join('') + '</div>';
}

/* ===================== Bosishlar ===================== */
const ACT = {
  async lang(el) { const l = el.dataset.v; try { const r = await api('lang', { lang: l }); S.b.t = r.t; S.b.me.lang = l; store.set('fc_t', { lang: l, hash: r.t_hash, t: r.t }); haptic(); refresh(); } catch (e) { toast(esc(e.message), true); } },
  mode(el) { S.mode = el.dataset.v; S.tab = TABS[S.mode]()[0][0]; haptic(); render(); },
  tab(el) { if (S.tab === el.dataset.v) return window.scrollTo({ top: 0, behavior: 'smooth' }); S.tab = el.dataset.v; haptic(); render(); },
  pick(el) { S.aid = +el.dataset.v; S.data.payN = null; haptic(); refresh(); },
  reload() { render(); },
  anketa(el) { anketa(el.dataset.v ? +el.dataset.v : 0); },
  closesheet() { closeSheet(); },
  copy(el) { copyText(el.dataset.v); },
  ready(el) {
    const key = el.dataset.k, x = el.dataset.v, n = +el.dataset.n;
    const list = store.get(key) || [];
    const i = list.indexOf(x); if (i >= 0) list.splice(i, 1); else list.push(x);
    store.set(key, list); el.classList.toggle('on', i < 0); el.textContent = (i < 0 ? '✓ ' : '') + x; haptic();
    if (i < 0 && list.length === n) { confetti(); hapticN('success'); toast(T('bag_ready')); }
  },
  async cardorder() {
    const a = curA();
    if (!(await confirmSheet(T('card_confirm', { price: money(S.b.card_price) }), T('yes_order')))) return;
    try { const r = await api('card_order', { athlete_id: a.id }); hapticN('success'); confetti(); toast(T('card_ordered', { bal: money(r.balance) })); await reboot(); }
    catch (e) { toast(esc(e.message), true); }
  },
  cardlost() {
    const a = curA();
    sheet('<div style="font-size:40px;text-align:center">🪪</div><p class="confirm-q" style="white-space:pre-line;text-align:left">' + esc(T('card_lost_text', { price: money(S.b.card_price) })) + '</p>'
      + '<button class="btn" id="crOk">' + T('card_reorder') + '</button><button class="btn ghost" id="crNo">' + T('cancel') + '</button>');
    $('crNo').onclick = () => closeSheet();
    $('crOk').onclick = async () => {
      $('crOk').disabled = true;
      try { const r = await api('card_order', { athlete_id: a.id }); closeSheet(); hapticN('success'); toast(T('card_reordered', { bal: money(r.balance) })); await reboot(); }
      catch (e) { $('crOk').disabled = false; toast(esc(e.message), true); }
    };
  },
  async barbuy(el) {
    if (!(await confirmSheet(T('buy_confirm', { name: el.dataset.n, price: money(+el.dataset.p) }), T('buy')))) return;
    try { const r = await api('bar_order', { athlete_id: curA().id, product_id: +el.dataset.v, qty: 1 }); hapticN('success'); confetti(); toast(T('bar_ordered', { bal: money(r.balance) })); await reboot(); }
    catch (e) { toast(esc(e.message), true); }
  },
  scanqr() {
    if (!tg || !tg.showScanQrPopup || !tg.isVersionAtLeast || !tg.isVersionAtLeast('6.4')) return manualCode();
    tg.showScanQrPopup({ text: T('scan_text') }, (text) => {
      if (!/^FC:[a-f0-9]{36}$/.test(text || '')) return false;
      tg.closeScanQrPopup();
      api('scan', { token: text }).then((r) => showScanned(r.athlete)).catch((e) => toast(esc(e.message), true));
      return true;
    });
  },
  async keldi(el) {
    el.disabled = true;
    try {
      const r = await api('checkin', { athlete_id: +el.dataset.v });
      closeSheet();
      if (r.already) toast(T('already_came_at', { time: r.time }));
      else { confetti(); hapticN('success'); toast(T('checked_in')); }
      if (S.tab === 'scan' || S.tab === 'dash') refresh();
    } catch (e) { toast(esc(e.message), true); el.disabled = false; }
  },
  async checkin(el) { try { const r = await api('checkin', { athlete_id: +el.dataset.v, shift_id: +el.dataset.s }); if (!r.already) { hapticN('success'); toast(T('checked_in')); } refresh(); } catch (e) { toast(esc(e.message), true); } },
  async checkout(el) { try { await api('checkout', { athlete_id: +el.dataset.v }); toast(T('checked_out')); refresh(); } catch (e) { toast(esc(e.message), true); } },
  cancelshift(el) {
    sheet('<h2>' + T('cancel_today') + '</h2><p class="note">' + T('cancel_hint') + '</p><div class="field"><textarea id="cr" placeholder="' + T('reason') + '" maxlength="200"></textarea></div><button class="btn red" id="crOk">' + T('send_all') + '</button>');
    $('crOk').onclick = async () => { try { const r = await api('shift_cancel_today', { id: +el.dataset.v, reason: $('cr').value }); closeSheet(); toast(T('sent_n', { n: r.n })); } catch (e) { toast(esc(e.message), true); } };
  },
  athlete(el) { athleteSheet(+el.dataset.v); },
  async debtors() { S.data.af = 'debt'; S.tab = 'athletes'; render(); },
  rst(el) { S.data.rst = el.dataset.v; refresh(); },
  viewimg(el) { sheet('<img src="' + esc(el.dataset.v) + '" alt="" style="width:100%;border-radius:14px">'); },
  approve(el) {
    sheet('<h2>' + T('approve') + '</h2><p class="note">' + esc(el.dataset.n) + '</p><div class="field"><label for="apA">' + T('amount_check') + '</label><input id="apA" type="number" inputmode="numeric" value="' + esc(el.dataset.a) + '"></div><button class="btn" id="apOk">' + T('approve') + '</button>');
    $('apOk').onclick = async () => { $('apOk').disabled = true; try { await api('pay_review', { id: +el.dataset.v, ok: true, amount: +$('apA').value }); closeSheet(); hapticN('success'); toast(T('approved_ok')); refresh(); } catch (e) { toast(esc(e.message), true); $('apOk').disabled = false; } };
  },
  reject(el) {
    const quick = [T('rr_amount'), T('rr_unclear'), T('rr_not_found')];
    sheet('<h2>' + T('reject') + '</h2><div class="chips">' + quick.map((q) => '<button class="chip" data-q="' + esc(q) + '">' + esc(q) + '</button>').join('') + '</div><div class="field"><textarea id="rr" placeholder="' + T('reason') + '" maxlength="250"></textarea></div><button class="btn red" id="rrOk">' + T('reject') + '</button>');
    document.querySelectorAll('[data-q]').forEach((b) => b.onclick = () => { $('rr').value = b.dataset.q; });
    $('rrOk').onclick = async () => { try { await api('pay_review', { id: +el.dataset.v, ok: false, reason: $('rr').value }); closeSheet(); toast(T('rejected_ok')); refresh(); } catch (e) { toast(esc(e.message), true); } };
  },
  af(el) { S.data.af = el.dataset.v; refresh(); },
  async export(el) { el.disabled = true; try { await api('export'); toast(T('export_sent')); } catch (e) { toast(esc(e.message), true); } el.disabled = false; },
  async reissue(el) { if (!(await confirmSheet(T('reissue_q'), T('reissue_qr'), true))) return; try { await api('qr_reissue', { id: +el.dataset.v }); toast(T('reissued')); } catch (e) { toast(esc(e.message), true); } },
  async archive(el) { if (!(await confirmSheet(T('archive_q'), T('archive'), true))) return; try { await api('athlete_archive', { id: +el.dataset.v }); toast(T('archived')); refresh(); } catch (e) { toast(esc(e.message), true); } },
  async printcard(el) { try { const r = await api('card_link', { id: +el.dataset.v }); tg && tg.openLink ? tg.openLink(r.url) : window.open(r.url, '_blank'); } catch (e) { toast(esc(e.message), true); } },
  pwd(el) { S.data.pwd = +el.dataset.v; haptic(); refresh(); },
  plan(el) { planSheet(+el.dataset.wd, +el.dataset.s); },
  shift(el) { shiftSheet(+el.dataset.v); },
  gymset() { gymSettings(); },
  bcast() {
    sheet('<h2>' + T('broadcast') + '</h2><p class="note">' + T('bc_hint') + '</p><div class="seg" id="bcT"><button class="on" data-s="0">' + T('all') + '</button>' + S.b.shifts.map((s) => '<button data-s="' + s.id + '">' + esc(s.name) + '</button>').join('') + '</div><div class="field"><textarea id="bcx" maxlength="3500" placeholder="' + T('bc_ph') + '"></textarea></div><button class="btn" id="bcOk">' + T('send_all') + '</button>');
    let sid = 0;
    document.querySelectorAll('#bcT button').forEach((b) => b.onclick = () => { sid = +b.dataset.s; document.querySelectorAll('#bcT button').forEach((x) => x.classList.toggle('on', x === b)); });
    $('bcOk').onclick = async () => { $('bcOk').disabled = true; try { const r = await api('broadcast', { text: $('bcx').value, shift_id: sid }); closeSheet(); toast(T('sent_n', { n: r.n })); } catch (e) { toast(esc(e.message), true); $('bcOk').disabled = false; } };
  },
  async carddone(el) { try { await api('card_order_done', { id: +el.dataset.v }); el.closest('.li').remove(); toast(T('saved')); } catch (e) { toast(esc(e.message), true); } },
  async feat(el) {
    const on = !el.classList.contains('on'); el.classList.toggle('on', on); haptic('medium');
    try { await api('feature_set', { k: el.dataset.v, on }); S.b.features[el.dataset.v] = on; toast(on ? T('feat_on') : T('feat_off')); renderChrome(); } catch (e) { el.classList.toggle('on', !on); toast(esc(e.message), true); }
  },
  async invite(el) { try { const r = await api('invite', { role: el.dataset.v }); shareLink(r.link, T('invite_share', { role: T('role_' + el.dataset.v) })); } catch (e) { toast(esc(e.message), true); } },
  staffu(el) {
    const id = +el.dataset.v, cur = el.dataset.r;
    if (id === S.b.me.id) return;
    const opts = ['user', 'coach', 'admin'];
    sheet('<h2>' + esc(el.dataset.n) + '</h2><div class="list box">' + opts.map((r) => '<div class="li tap" data-act="setrole" data-u="' + id + '" data-v="' + r + '"><div class="t"><b>' + T('role_' + r) + '</b><span>' + (r === 'user' ? T('remove_staff') : '') + '</span></div>' + (r === cur ? '<span class="pill p-acc">✓</span>' : '') + '</div>').join('') + '</div>');
  },
  async setrole(el) { try { await api('role_set', { user_id: +el.dataset.u, role: el.dataset.v }); closeSheet(); toast(T('saved')); refresh(); } catch (e) { toast(esc(e.message), true); } },
  addathlete() { anketa(0, true); },
  async editathlete(el) { const a = S.data.sheetA; closeSheet(true); setTimeout(() => anketa(a.id, true, a), 50); },
  async mklink(el) { try { const r = await api('link_create', { id: +el.dataset.v }); const a = S.data.sheetA; shareLink(r.link, T('link_share1', { name: a.last_name + ' ' + a.first_name })); } catch (e) { toast(esc(e.message), true); } },
  async unlink(el) { if (!(await confirmSheet(T('unlink_q'), T('delete'), true))) return; try { await api('unlink', { id: +el.dataset.v, user_id: +el.dataset.u }); toast(T('deleted')); } catch (e) { toast(esc(e.message), true); } },
  cash(el) {
    const id = +el.dataset.v;
    sheet('<h2>' + T('add_money') + '</h2><p class="note">' + T('cash_hint') + '</p><div class="field"><label for="caA">' + T('amount') + '</label><input id="caA" type="number" inputmode="numeric" min="1000"></div><div class="field"><label for="caN">' + T('note') + '</label><input id="caN" maxlength="120" placeholder="' + T('cash_ph') + '"></div><button class="btn" id="caOk">' + T('add_money') + '</button>');
    $('caOk').onclick = async () => { $('caOk').disabled = true; try { const r = await api('cash', { id, amount: +$('caA').value, note: $('caN').value }); closeSheet(); hapticN('success'); toast(T('cash_ok', { bal: money(r.balance) })); refresh(); } catch (e) { toast(esc(e.message), true); $('caOk').disabled = false; } };
  },
  adjust(el) {
    const id = +el.dataset.v;
    sheet('<h2>' + T('adjust') + '</h2><p class="note">' + T('adjust_hint') + '</p><div class="field"><label for="adA">' + T('amount') + '</label><input id="adA" type="number" inputmode="numeric" placeholder="-10000"></div><div class="field"><label for="adN">' + T('note') + '</label><input id="adN" maxlength="120"></div><button class="btn" id="adOk">' + T('save') + '</button>');
    $('adOk').onclick = async () => { try { const r = await api('adjust', { id, amount: +$('adA').value, note: $('adN').value }); closeSheet(); toast(T('cash_ok', { bal: money(r.balance) })); refresh(); } catch (e) { toast(esc(e.message), true); } };
  },
  topup() { topupSheet(); },
  async allout(el) {
    if (!(await confirmSheet(T('all_left_q', { n: el.dataset.n }), T('all_left_yes'), true))) return;
    try { const r = await api('checkout_all'); hapticN('success'); toast(T('all_left_ok', { n: r.n })); refresh(); } catch (e) { toast(esc(e.message), true); }
  },
  sys(el) { S.data.sys = el.dataset.v; haptic(); refresh(); },
  async barhandle(el) { try { await api('bar_handle', { id: +el.dataset.v, give: el.dataset.g === '1' }); toast(el.dataset.g === '1' ? T('given') : T('cancelled_refund')); refresh(); } catch (e) { toast(esc(e.message), true); } },
  plans() { plansSheet(); },
  product(el) { productSheet(+el.dataset.v); },
  sched(el) { schedSheet(+el.dataset.v); },
  async schedtg(el) { const on = !el.classList.contains('on'); el.classList.toggle('on', on); try { await api('sched_toggle', { id: +el.dataset.v, on }); } catch (e) { el.classList.toggle('on', !on); toast(esc(e.message), true); } },
  async cronrun(el) { el.disabled = true; try { await api('cron_run'); toast(T('cron_done')); refresh(); } catch (e) { toast(esc(e.message), true); el.disabled = false; } },
  async mcpregen() { if (!(await confirmSheet(T('mcp_regen_q'), T('mcp_regen'), true))) return; try { await api('mcp_info', { regen: true }); toast(T('saved')); refresh(); } catch (e) { toast(esc(e.message), true); } },
  async fix(el) {
    el.disabled = true; el.textContent = '⏳ ' + T('fixing');
    try {
      const r = await api('fix');
      $('fixRes').innerHTML = '<div class="box"><div class="k">' + T('fix_done') + '</div><div class="list">' + r.done.map((x) => '<div class="li"><div class="t"><b style="white-space:normal;font-weight:600">' + esc(x) + '</b></div></div>').join('') + '</div></div>';
      hapticN(r.summary === 'fail' ? 'warning' : 'success');
      setTimeout(refresh, 1600);
    } catch (e) { toast(esc(e.message), true); el.disabled = false; el.textContent = '🛠 ' + T('fix_all'); }
  },
  async safe(el) { const on = !el.classList.contains('on'); try { await api('safe_mode', { on }); toast(on ? T('safe_on') : T('safe_off')); await reboot(); } catch (e) { toast(esc(e.message), true); } },
  async backup(el) { el.disabled = true; try { await api('backup_now', { send: el.dataset.v === 'send' }); toast(T('backup_done')); refresh(); } catch (e) { toast(esc(e.message), true); el.disabled = false; } },
  restore(el) {
    sheet('<h2>' + T('restore') + '</h2><p class="note">' + T('restore_hint') + '</p><div class="field"><label for="rc">' + T('type_confirm') + '</label><input id="rc" autocomplete="off" placeholder="TIKLASH"></div><button class="btn red" id="rcOk">' + T('restore') + '</button>');
    $('rcOk').onclick = async () => { $('rcOk').disabled = true; try { await api('restore', { file: el.dataset.v, confirm: $('rc').value.trim() }); closeSheet(); toast(T('restored')); await reboot(); } catch (e) { toast(esc(e.message), true); $('rcOk').disabled = false; } };
  },
};

function shareLink(link, text) {
  sheet('<h2>' + T('link_ready') + '</h2><p class="note">' + esc(text) + '</p><div class="copy" style="font-size:13px;letter-spacing:0"><span style="word-break:break-all">' + esc(link) + '</span></div><div class="grid2"><button class="btn ghost" data-act="copy" data-v="' + esc(link) + '">' + T('copy') + '</button><button class="btn" id="shareBtn">' + T('share') + '</button></div>');
  $('shareBtn').onclick = () => { const u = 'https://t.me/share/url?url=' + encodeURIComponent(link) + '&text=' + encodeURIComponent(text); tg && tg.openTelegramLink ? tg.openTelegramLink(u) : window.open(u, '_blank'); };
}

function manualCode() {
  sheet('<h2>' + T('find_by_code') + '</h2><p class="note">' + T('scan_unavailable') + '</p><div class="field"><input id="mc" placeholder="' + T('search_ph') + '"></div><button class="btn" id="mcOk">' + T('search') + '</button>');
  $('mcOk').onclick = () => { S.data.aq = $('mc').value; closeSheet(); S.tab = 'athletes'; render(); };
}

document.addEventListener('click', (ev) => {
  const el = ev.target.closest('[data-act]');
  if (!el || el.disabled) return;
  const fn = ACT[el.dataset.act];
  if (fn) { ev.preventDefault(); fn(el, ev); }
});
document.addEventListener('change', async (ev) => {
  const el = ev.target;
  if (el.dataset.change === 'photo') {
    try { const p = await readFile(el.files[0], 900); await api('photo', { athlete_id: +el.dataset.id, data: p.data }); toast(T('photo_saved')); await reboot(); } catch (e) { toast(esc(e.message), true); }
  }
});

boot();
