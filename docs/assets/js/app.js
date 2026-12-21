'use strict';
{
const API = 'api/index.php/';
const S = { user: null, csrf: '', ui: {} };
const $ = s => document.querySelector(s);
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const rm = n => 'RM ' + Number(n || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dt = s => new Date(String(s).replace(' ', 'T'));
const fT = s => dt(s).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const fD = s => dt(s + ' 00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
const today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
const addDay = n => { const d = new Date(); d.setDate(d.getDate() + n); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
const initials = n => String(n).split(' ').slice(0, 2).map(w => w[0]).join('').toUpperCase();

const STAGES = ['received', 'inspection', 'in repair', 'quality check', 'ready', 'completed'];
const LABEL = { booked: 'Booked', received: 'Received', inspection: 'Inspection', 'in repair': 'In repair', 'quality check': 'Quality check', ready: 'Ready for pickup', completed: 'Completed' };
const ROLE = { customer: 'Customer', advisor: 'Service advisor', mechanic: 'Mechanic', parts: 'Parts manager', manager: 'Workshop manager' };
const NEXT = { received: 'inspection', inspection: 'in repair', 'in repair': 'quality check', 'quality check': 'ready' };
const pill = s => `<span class="pill s-${String(s).replace(' ', '-')}">${LABEL[s] || s}</span>`;
const NAV = {
  customer: [['my', 'My jobs', 'car'], ['book', 'Book a service', 'calendar'], ['garage', 'My garage', 'garage'], ['history', 'History', 'file'], ['msgs', 'Messages', 'msg']],
  advisor: [['board', 'Job board', 'board'], ['bookings', 'Bookings', 'calendar'], ['walkin', 'Walk-in', 'plus'], ['invoices', 'Invoices', 'file'], ['msgs', 'Messages', 'msg']],
  mechanic: [['mine', 'My jobs', 'wrench'], ['msgs', 'Messages', 'msg']],
  parts: [['stock', 'Stock', 'box'], ['alerts', 'Reorder alerts', 'alert'], ['moves', 'Movements', 'truck'], ['suppliers', 'Suppliers', 'users'], ['usage', 'Parts usage', 'chart'], ['msgs', 'Messages', 'msg']],
  manager: [['reports', 'Reports', 'chart'], ['board', 'Job board', 'board'], ['bookings', 'Bookings', 'calendar'], ['walkin', 'Walk-in', 'plus'], ['invoices', 'Invoices', 'file'], ['users', 'Staff', 'users'], ['prices', 'Prices', 'tag'], ['msgs', 'Messages', 'msg']],
};

/* ---------- api ---------- */
async function api(method, path, body, retry = true) {
  const r = await fetch(API + path, { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': S.csrf }, body: body ? JSON.stringify(body) : undefined });
  let j; try { j = await r.json(); } catch { j = { error: 'The server did not answer. Is Apache and MySQL running?' }; }
  if (j.csrf) S.csrf = j.csrf;
  if (r.status === 419 && retry) { await loadMe(); return api(method, path, body, false); }
  if (r.status === 401 && S.user && path !== 'auth/login') { S.user = null; go('login'); }
  if (!r.ok) throw new Error(j.error || 'Something went wrong.');
  return j;
}
const get = p => api('GET', p), post = (p, b = {}) => api('POST', p, b);
async function loadMe() { try { const j = await get('auth/me'); S.user = j.user; S.csrf = j.csrf; } catch (e) { S.offline = e.message; } }

function toast(head, text, bad) { const T = $('#toasts'); while (T.children.length > 2) T.firstChild.remove(); const d = document.createElement('div'); d.className = 'toast' + (bad ? ' bad' : ''); d.innerHTML = `<div><b>${esc(head)}</b>${esc(text)}</div>`; T.append(d); setTimeout(() => d.remove(), bad ? 6500 : 5000); }
const sent = r => r?.sent && toast('Message sent', r.sent);
async function run(fn) { try { return await fn(); } catch (e) { toast('Could not do that', e.message, true); } }
const go = h => { if (location.hash === '#/' + h) render(); else location.hash = '/' + h; };

/* ---------- small components ---------- */
const stat = (icon, n, label, cls = '') => `<div class="stat ${cls}"><div class="ic">${ic(icon)}</div><div><b>${n}</b><span>${label}</span></div></div>`;
const who = (n, sub = '') => `<div class="who"><span class="av">${esc(initials(n))}</span><div>${esc(n)}${sub ? `<small>${esc(sub)}</small>` : ''}</div></div>`;
function rail(status, log = []) {
  const cur = STAGES.indexOf(status);
  return `<div class="rail">${STAGES.map((s, i) => { const l = [...log].reverse().find(x => x.status === s); return `<div class="${i < cur || status === 'completed' ? 'done' : i === cur ? 'cur' : ''}"><span class="dot">${i < cur || status === 'completed' ? ic('check') : ''}</span><b>${LABEL[s]}</b><small>${l ? fT(l.at) : ''}</small></div>`; }).join('')}</div>`;
}
function lines(ls, total) {
  return `<div class="scroll"><table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">Amount</th></tr></thead><tbody>${ls.map(l => `<tr><td>${esc(l.description)} <span class="mut sm">${l.kind === 'svc' ? 'labour' : 'part'}</span></td><td class="num">${l.qty}</td><td class="num">${rm(l.unit_price)}</td><td class="num">${rm(l.qty * l.unit_price)}</td></tr>`).join('') || '<tr><td colspan="4" class="mut">Nothing added yet.</td></tr>'}</tbody><tfoot><tr><th colspan="3">Total</th><th class="num" style="font-size:17px;color:var(--ink)">${rm(total)}</th></tr></tfoot></table></div>`;
}
const bars = (rows, f = v => v) => { const max = Math.max(1, ...rows.map(r => +r.value)); return `<div class="bars">${rows.map(r => `<div class="br"><span>${esc(r.label)}</span><div><i class="${+r.value === max && max > 1 ? 'top' : ''}" style="width:${(r.value / max * 100).toFixed(1)}%"></i><b>${f(+r.value)}</b></div></div>`).join('') || '<p class="mut">No data yet.</p>'}</div>`; };
const noteList = (n, staff) => n.length ? `<ul class="notes">${n.map(x => `<li><span><span class="tag">${esc(x.channel)}</span> ${x.job_no ? '<b class="jc">' + esc(x.job_no) + '</b> ' : ''}${esc(x.message)}</span><small>${fT(x.at)}${staff && x.to_name ? ' · to ' + esc(x.to_name) : ''}</small></li>`).join('')}</ul>` : '<div class="empty">No messages yet.</div>';
const tabsBar = (key, list, cur) => `<div class="tabs" role="tablist">${list.map(([k, l]) => `<button role="tab" aria-selected="${k === cur}" data-act="tab" data-k="${key}" data-v="${k}">${l}</button>`).join('')}</div>`;

/* ---------- public pages ---------- */
function topnav(page) {
  const u = S.user, l = [['home', 'Home'], ['track', 'Track my car'], ['book', 'Book a service']];
  return `<header class="nav"><div class="wrap"><a class="logo" href="#/home"><span>${ic('wrench')}</span>Jaya Motor</a><nav>${l.map(([k, t]) => `<a href="#/${k}" class="${k === page ? 'on' : ''}">${t}</a>`).join('')}${u ? `<a class="btn blue sm" href="#/app/${NAV[u.role][0][0]}">${u.role === 'customer' ? 'My account' : 'Open workspace'}</a>` : `<a class="btn pri sm" href="#/login">Sign in</a>`}</nav></div></header>`;
}
function footer() {
  return `<footer class="foot"><div class="wrap gr"><div><b>Bengkel Jaya Motor</b>Jalan Parit Raja, Batu Pahat, Johor<br>Mon to Sat, 9:00 to 18:00 · 07-555 4120<br><span style="opacity:.7">A sample workshop. All names, plates and numbers are made up.</span></div>
  <div><b>Car Workshop Service Tracking System</b>Group project for BIE 10103 Software Engineering Principles, FSKTM, UTHM.</div>
  <div><b>Development team</b>Orwa Idris Osman Nafie (BI240039)<br>Omer Mohamed Hashim Mohamedkhier (BI240035)</div></div></footer>`;
}
const demoTrack = () => get('public/track?no=JC-0147&plate=JHB%204521').catch(() => null);

async function pageHome() {
  let info = { services: [], in_bay: 0, bays: 3, ready: 0, due_today: 0 }, demo = null;
  [info, demo] = await Promise.all([get('public/info').catch(() => info), demoTrack()]);
  const di = demo ? STAGES.indexOf(demo.status) : 0;
  const SUB = { oil: 'Fresh oil and filter with a 20-point health check.', engine: 'Spark plugs, filters and fluids for long-distance peace of mind.', brake: 'New pads fitted and tested. Parts quoted separately.', snow: 'Cold air back in the cabin. Leak check and gas top-up.', wheel: 'Straighter driving and even tyre wear.', search: 'We find the fault first, then tell you what it costs.', wrench: 'Extra work approved by you first.' };
  const roles = [['users', 'Service advisor', 'Opens job cards, writes estimates, assigns mechanics and takes payment.'], ['wrench', 'Mechanic', 'Updates the job on a phone in seconds and records parts used.'], ['box', 'Parts manager', 'Keeps stock accurate and gets a warning before parts run out.'], ['chart', 'Workshop manager', 'Sees jobs, revenue and workload, and manages staff and prices.']];
  return `
<section class="hero sec" style="padding-bottom:clamp(60px,8vw,110px)"><div class="wrap hg">
  <div><h1>Know <em>exactly</em> what is happening to your car.</h1>
  <p class="lead">Book a service online, then follow your car from inspection to repair to pickup. No more calling the workshop to ask.</p>
  <div class="tbox"><form data-form="track"><label>Job card number<input id="tNo" name="no" placeholder="JC-0147" required autocomplete="off"></label><label>Plate number<input id="tPlate" name="plate" placeholder="JHB 4521" required autocomplete="off"></label><button class="btn pri" type="submit">Track my car</button></form></div>
  <p class="sm mut">No job card yet? <a href="#/track?no=JC-0147&plate=JHB%204521">Open the sample job</a> (JC-0147, plate JHB 4521). New customer? <a href="#/login">Create an account</a> to book.</p></div>
  <div class="scene">${SCENE}${demo ? `<div class="phone"><div class="row"><small>${esc(demo.job_no)}</small><span class="plate" style="font-size:13px">${esc(demo.plate)}</span></div><b>${LABEL[demo.status]}</b><div class="bar">${STAGES.map((s, i) => `<i class="${i < di ? 'on' : i === di ? 'cur' : ''}"></i>`).join('')}</div><small>${esc(demo.make + ' ' + demo.model)}${demo.mechanic ? ' · ' + esc(demo.mechanic.split(' ')[0]) + ' is on it' : ''}</small></div>` : ''}</div>
</div></section>

<section class="wrap"><div class="facts">
  <div class="fact"><div class="ic">${ic('calendar')}</div><div><b>Book in under 3 minutes</b><span>Pick a free time slot, no phone call</span></div></div>
  <div class="fact"><div class="ic">${ic('clock')}</div><div><b>Live job status</b><span>Seven stages, updated by the mechanic</span></div></div>
  <div class="fact"><div class="ic">${ic('msg')}</div><div><b>We message you</b><span>SMS, email or WhatsApp at every change</span></div></div>
  <div class="fact"><div class="ic">${ic('file')}</div><div><b>Full service history</b><span>Every visit and invoice, kept for each car</span></div></div>
</div></section>

<section class="sec" id="services"><div class="wrap"><h2>Services and prices</h2><p class="mut" style="max-width:40em">Labour prices are fixed. Spare parts are added to your estimate at the counter price, and you approve the total before we start repair.</p>
<div class="svcs">${info.services.filter(s => +s.bookable).map(s => `<div class="svc"><div class="ic">${ic(s.icon)}</div><h3>${esc(s.name.replace(/ \(.*\)/, ''))}</h3><small>${SUB[s.icon] || ''}</small><div class="pr"><small>from </small>${rm(s.price)}</div></div>`).join('')}</div></div></section>

<section class="sec soft"><div class="wrap"><h2>How it works</h2>
<div class="steps4">${[['Book online', 'Choose your car, the service and a time that suits you.'], ['Drop off the car', 'The advisor opens a job card and the mechanic inspects your car.'], ['Follow the progress', 'Approve the estimate on your phone, then watch each stage change.'], ['Pick up and pay', 'You get a message when it is ready, with the invoice total.']].map(([t, p], i) => `<div class="st">${STEPART[i]}<div><h3>${t}</h3><p>${p}</p></div></div>`).join('')}</div></div></section>

${demo ? `<section class="sec"><div class="wrap grid2" style="align-items:center"><div><h2>This is what you will see</h2><p class="mut">Every time the mechanic moves your job to the next stage, the workshop system saves the time and sends you a message. Nothing is hidden and nothing gets lost between visits.</p><a class="btn blue" href="#/book">Book a service ${ic('arrow')}</a></div>
<div class="card"><div class="row sp"><div><span class="plate">${esc(demo.plate)}</span> <b>${esc(demo.make + ' ' + demo.model)}</b></div>${pill(demo.status)}</div>${rail(demo.status, demo.log)}<p class="sm mut" style="margin:0">${esc(demo.job_no)} · sample job</p></div></div></section>` : ''}

<section class="sec soft" id="staff"><div class="wrap"><h2>For workshop staff</h2><p class="mut">Each person signs in and sees only what their job needs.</p><div class="roles">${roles.map(([i, t, p]) => `<div class="role"><div class="ic">${ic(i)}</div><h3>${t}</h3><p>${p}</p></div>`).join('')}</div><p style="margin-top:22px"><a class="btn blue" href="#/login">Staff sign in</a></p></div></section>`;
}

async function pageTrack() {
  const q = S.ui.track || {}; let body = '<div class="card empty">Enter the job card number from your receipt and your plate number.</div>';
  if (q.no) { try { const j = await get(`public/track?no=${encodeURIComponent(q.no)}&plate=${encodeURIComponent(q.plate)}`);
    body = `<div class="card"><div class="row sp"><div><h3 style="margin:0">${esc(j.make + ' ' + j.model)}</h3><span class="plate">${esc(j.plate)}</span> <span class="mut sm">${esc(j.job_no)}</span></div>${pill(j.status)}</div>${rail(j.status, j.log)}
    <p><b>Reported problem:</b> ${esc(j.problems)}</p>${j.mechanic ? `<p><b>Mechanic:</b> ${esc(j.mechanic)}</p>` : ''}
    ${j.est_state === 'sent' ? `<div class="note">${ic('alert')}<div>An estimate of <b>${rm(j.est_total)}</b> is waiting for your approval. <a href="#/login">Sign in</a> to approve it.</div></div>` : ''}
    ${j.inv_no ? `<p><b>Invoice ${esc(j.inv_no)}:</b> ${rm(j.inv_total)} ${j.paid_at ? '(paid)' : '(pay at the counter on pickup)'}</p>` : ''}<p class="sm mut" style="margin:0">Last update ${fT(j.log.at(-1).at)}</p></div>`; }
    catch (e) { body = `<div class="card"><h3>${ic('alert')} No job found</h3><p class="mut" style="margin:0">${esc(e.message)}</p></div>`; } }
  return `<section class="sec"><div class="wrap"><h1 style="font-size:clamp(34px,4.5vw,48px)">Track my car</h1><div class="grid2" style="align-items:start"><form data-form="track" class="card"><label>Job card number<input id="tNo" name="no" value="${esc(q.no || '')}" required placeholder="JC-0147"></label><label>Plate number<input id="tPlate" name="plate" value="${esc(q.plate || '')}" required placeholder="JHB 4521"></label><button class="btn pri" type="submit">Track</button><p class="sm mut">The job card number is on your receipt (like JC-0147) and in <b>My jobs</b> after you sign in. <a href="#/track?no=JC-0147&plate=JHB%204521">Use the sample job</a>.</p></form><div>${body}</div></div></div></section>`;
}
function pageLogin() {
  const demo = [['aiman', 'Customer'], ['farah', 'Service advisor'], ['hafiz', 'Mechanic'], ['siti', 'Parts manager'], ['zul', 'Workshop manager']];
  return `<section class="sec"><div class="wrap"><h1 style="font-size:clamp(34px,4.5vw,48px)">Sign in</h1><div class="auth">
  <form data-form="login" class="card"><h3>Welcome back</h3><label>Username<input id="lu" name="username" required autocomplete="username"></label><label>Password<input id="lp" name="password" type="password" required autocomplete="current-password"></label><p class="err" id="lerr"></p><button class="btn blue" type="submit">Sign in</button>
  <h3 style="margin-top:26px">Try a demo account</h3><p class="sm mut">Sample users made by the installer. Password for all: demo1234</p><div class="demo">${demo.map(([u, r]) => `<button type="button" data-act="demo" data-u="${u}"><b>${u}</b><span>${r}</span></button>`).join('')}</div></form>
  <form data-form="register" class="card"><h3>New here? Sign up</h3><label>I am a<select id="rrole" name="role"><option value="customer">Customer (I want to book a service)</option><option value="advisor">Staff: service advisor</option><option value="mechanic">Staff: mechanic</option><option value="parts">Staff: parts manager</option></select></label><p class="sm mut" style="margin:-6px 0 10px">Staff sign-ups are checked by the workshop manager. You can sign in once you are approved, and you will get a message here.</p><label>Full name<input id="rn" name="name" required></label><div class="f2"><label>Username<input id="ru" name="username" required pattern="[a-z0-9._]{3,20}" title="3 to 20 lowercase letters or numbers"></label><label>Mobile number<input id="rph" name="phone" placeholder="012-555 1234"></label></div><label>Email<input id="rem" name="email" type="email" required></label><div class="f2"><label>Send updates by<select id="rch" name="channel"><option>WhatsApp</option><option>SMS</option><option>Email</option></select></label><label>Password (8+ characters)<input id="rpw" name="password" type="password" minlength="8" required autocomplete="new-password"></label></div><p class="err" id="rerr"></p><button class="btn pri" type="submit">Sign up</button></form></div></div></section>`;
}
function pageBookGate() { return `<section class="sec"><div class="wrap"><h1 style="font-size:clamp(34px,4.5vw,48px)">Book a service</h1><div class="card" style="max-width:560px"><p>Sign in or register as a customer so we can link the booking to your car and message you about it.</p><a class="btn pri" href="#/login">Sign in or register</a></div></div></section>`; }

/* ---------- app views ---------- */
const mechSel = (ms, sel) => ms.map(m => `<option value="${m.id}" ${+m.id === +sel ? 'selected' : ''}>${esc(m.name)} · ${m.open} open</option>`).join('');
const jobCard = (j, extra = '') => `<button class="jc" data-act="job" data-id="${j.id}"><span class="t"><span class="plate">${esc(j.plate)}</span><span class="mut sm">${esc(j.job_no)}</span></span><b>${esc(j.make + ' ' + j.model.split(' ')[0])}</b><span class="sm">${esc(j.customer)}</span><span class="sm mut">${j.mechanic ? esc(j.mechanic) : 'No mechanic yet'}</span>${extra}</button>`;

const VIEWS = {
  async my() {
    const [jobs, bk] = await Promise.all([get('jobs'), get('bookings')]);
    const act = jobs.filter(j => j.status !== 'completed'), pend = act.filter(j => j.est_state === 'sent'), up = bk.filter(b => ['pending', 'accepted', 'proposed'].includes(b.status));
    const dets = await Promise.all(pend.map(j => get('jobs/' + j.id)));
    return { title: `Hello, ${esc(S.user.name.split(' ')[0])}`, sub: `Updates reach you by ${esc(S.user.channel)}.`,
      html: `<div class="stats">${stat('car', act.length, 'cars in the workshop')}${stat('alert', pend.length, 'estimates to approve', pend.length ? 'o' : '')}${stat('calendar', up.length, 'upcoming bookings', 'g')}</div>
      ${dets.map(j => `<div class="card attn"><h3>Estimate waiting for you</h3><p><span class="plate">${esc(j.plate)}</span> ${esc(j.make + ' ' + j.model)} · ${esc(j.job_no)}</p>${lines(j.lines, j.est_total)}<div class="row" style="margin-top:14px"><button class="btn pri" data-act="est" data-d="approve" data-id="${j.id}">Approve ${rm(j.est_total)}</button><button class="btn" data-act="est" data-d="reject" data-id="${j.id}">Reject</button></div></div>`).join('')}
      <div class="jgrid">${act.map(j => `<div class="jg"><div class="row sp"><span class="plate">${esc(j.plate)}</span>${pill(j.status)}</div><h3>${esc(j.make + ' ' + j.model)}</h3><p class="mut sm" style="margin:0">${esc(j.job_no)}${j.mechanic ? ' · ' + esc(j.mechanic) : ''}</p>${rail(j.status)}${j.status === 'ready' && j.inv_no ? `<div class="note">${ic('check')}<div>Ready for pickup. Invoice ${esc(j.inv_no)}: <b>${rm(j.inv_total)}</b>, paid at the counter.</div></div>` : ''}<button class="btn sm" style="margin-top:12px" data-act="job" data-id="${j.id}">Details</button></div>`).join('') || `<div class="card empty" style="grid-column:1/-1">No cars in the workshop right now.<br><br><a class="btn pri" href="#/app/book">Book a service</a></div>`}</div>` };
  },
  async book() {
    const [vs, bk, info] = await Promise.all([get('vehicles'), get('bookings'), get('public/info')]);
    const d = S.ui.bdate && S.ui.bdate >= today() ? S.ui.bdate : addDay(1);
    const slots = (await get('slots?date=' + d)).slots;
    return { title: 'Book a service', sub: `${info.bays} bays per time slot. Full slots are hidden.`, html: `<div class="grid2" style="align-items:start"><form data-form="book" class="card">
      ${vs.length ? `<label>Car<select id="bv" name="vehicle_id">${vs.map(v => `<option value="${v.id}">${esc(v.plate)} · ${esc(v.make + ' ' + v.model)}</option>`).join('')}</select></label>` : `<div class="note">${ic('alert')}<div>Add a car first in <a href="#/app/garage">My garage</a>.</div></div>`}
      <label>Service<select id="bs" name="service_id">${info.services.filter(s => +s.bookable).map(s => `<option value="${s.id}">${esc(s.name)} · ${rm(s.price)}</option>`).join('')}</select></label>
      <div class="f2"><label>Date<input id="bd" name="date" type="date" min="${today()}" value="${d}" required data-chg="bdate"></label><label>Time<select id="bt" name="time" required>${slots.map(s => `<option value="${s.time}">${s.time} · ${s.free} bay${s.free > 1 ? 's' : ''} free</option>`).join('') || '<option value="">No free slots</option>'}</select></label></div>
      <label>Notes for the advisor<textarea id="bn" name="note" placeholder="Anything we should know"></textarea></label><button class="btn pri" ${vs.length ? '' : 'disabled'}>Confirm booking</button></form>
      <div class="panel"><div class="ph"><h3>Your bookings</h3></div>${bookTable(bk, true)}</div></div>` };
  },
  async garage() {
    const vs = await get('vehicles');
    return { title: 'My garage', sub: 'Cars registered to your account.', html: `<div class="grid2" style="align-items:start"><div>${vs.map(v => `<div class="card row sp"><div><span class="plate">${esc(v.plate)}</span><h3 style="margin:8px 0 2px">${esc(v.make + ' ' + v.model)}</h3><span class="mut sm">${v.year}${+v.km ? ' · ' + (+v.km).toLocaleString() + ' km at last visit' : ''}</span></div><span class="tag">${v.visits} past visit${+v.visits === 1 ? '' : 's'}</span></div>`).join('') || '<div class="card empty">No cars yet.</div>'}</div>
      <form data-form="vehicle" class="card"><h3>Add a car</h3><label>Plate number<input id="vp" name="plate" required placeholder="JHB 1234"></label><div class="f2"><label>Make<input id="vm" name="make" required placeholder="Perodua"></label><label>Model<input id="vmo" name="model" required placeholder="Bezza 1.3"></label></div><label>Year<input id="vy" name="year" type="number" min="1980" max="${new Date().getFullYear() + 1}" required></label><button class="btn blue">Add car</button></form></div>` };
  },
  async history() {
    const done = (await get('jobs')).filter(j => j.status === 'completed');
    return { title: 'Service history', sub: 'Every completed visit, newest first.', html: `<div class="panel">${done.length ? `<table class="stack"><thead><tr><th>Job</th><th>Car</th><th>Invoice</th><th class="num">Total</th></tr></thead><tbody>${done.map(j => `<tr><td><button class="link" data-act="job" data-id="${j.id}">${esc(j.job_no)}</button></td><td><span class="plate">${esc(j.plate)}</span> ${esc(j.make)}</td><td>${esc(j.inv_no)}</td><td class="num">${rm(j.inv_total)}</td></tr>`).join('')}</tbody></table>` : '<div class="empty">No completed visits yet.</div>'}</div>` };
  },
  async msgs() { const n = await get('notifications'); return { title: 'Messages', sub: 'What the workshop has sent.', html: `<div class="panel"><div class="pb">${noteList(n, S.user.role !== 'customer')}</div></div>` }; },

  async board() {
    const jobs = (await get('jobs')).filter(j => j.status !== 'completed'), bk = await get('bookings');
    const ready = jobs.filter(j => j.status === 'ready' && !j.paid_at).length;
    return { title: 'Job board', sub: 'Click a job card to work on it.', html: `<div class="stats">${stat('car', jobs.length, 'open jobs')}${stat('wrench', jobs.filter(j => ['inspection', 'in repair', 'quality check'].includes(j.status)).length, 'being worked on', 'o')}${stat('money', ready, 'waiting for payment', 'g')}${stat('calendar', bk.filter(b => b.book_date === today()).length, 'bookings due today')}</div>
      <div class="board">${['received', 'inspection', 'in repair', 'quality check', 'ready'].map(s => { const L = jobs.filter(j => j.status === s); return `<div class="col c-${s.replace(' ', '-')}"><h3>${LABEL[s]} <span>${L.length}</span></h3>${L.map(j => jobCard(j, (j.est_state === 'sent' ? '<span class="tag y">Estimate sent</span>' : j.est_state === 'rejected' ? '<span class="tag r">Estimate rejected</span>' : '') + (s === 'ready' && !j.paid_at ? '<span class="tag y">Awaiting payment</span>' : ''))).join('') || '<p class="mut sm" style="margin:6px">Empty</p>'}</div>`; }).join('')}</div>` };
  },
  async bookings() {
    const bk = await get('bookings'), np = bk.filter(b => b.status === 'pending').length;
    return { title: 'Bookings', sub: np ? `${np} new request${np > 1 ? 's' : ''} waiting for your answer.` : 'Accept a request, then mark the car as arrived to open its job card.', html: `<div class="panel">${bk.length ? `<table class="stack"><thead><tr><th>Job card</th><th>When</th><th>Customer</th><th>Car</th><th>Service</th><th>Status</th></tr></thead><tbody>${bk.map(b => `<tr><td>${jcTag(b)}</td><td>${b.book_date === today() ? '<b>Today</b>' : fD(b.book_date)}, ${b.book_time}${b.note ? `<div class="sm mut">${esc(b.note)}</div>` : ''}</td><td>${esc(b.customer)}<br><span class="sm mut">${esc(b.phone)}</span></td><td><span class="plate">${esc(b.plate)}</span></td><td>${esc(b.service)}</td><td>${bTag(b)}<div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap">
      ${b.status === 'pending' ? `<button class="btn pri sm" data-act="accept" data-id="${b.id}">Accept</button><button class="btn sm" data-act="rejectd" data-id="${b.id}">Reject</button><button class="btn sm" data-act="proposed" data-id="${b.id}">Suggest time</button>` : ''}
      ${b.status === 'accepted' ? `<button class="btn pri sm" data-act="arrive" data-id="${b.id}">Car arrived</button>` : ''}
      ${b.status === 'proposed' ? `<span class="sm mut">Waiting for the customer: ${fD(b.prop_date)}, ${b.prop_time}</span>` : ''}</div></td></tr>`).join('')}</tbody></table>` : '<div class="empty">No open bookings.</div>'}</div>` };
  },
  async walkin() {
    const [cs, ms] = await Promise.all([get('customers'), get('staff/mechanics')]);
    return { title: 'Walk-in customer', sub: 'Register the car and open a job card.', html: `<form data-form="walkin" class="card" style="max-width:720px"><label>Existing customer<select id="wc" name="customer_id"><option value="">New customer (fill in below)</option>${cs.map(c => `<option value="${c.id}">${esc(c.name)} · ${esc(c.phone || '')}</option>`).join('')}</select></label>
      <div class="f2"><label>New customer name<input id="wn" name="name"></label><label>Mobile<input id="wp" name="phone" placeholder="012-555 1234"></label></div>
      <div class="f2"><label>Plate number<input id="wpl" name="plate" required></label><label>Make<input id="wmk" name="make" required placeholder="Proton"></label><label>Model<input id="wmd" name="model" required placeholder="Persona"></label></div>
      <div class="f2"><label>Year<input id="wy" name="year" type="number" min="1980" required></label><label>Mileage (km)<input id="wkm" name="km" type="number" min="0" value="0"></label></div>
      <label>Reported problems<textarea id="wpr" name="problems" required></textarea></label><label>Assign mechanic<select id="wm" name="mechanic_id"><option value="">Later</option>${mechSel(ms)}</select></label><button class="btn pri">Open job card</button></form>` };
  },
  async invoices() {
    const iv = await get('invoices');
    return { title: 'Invoices', sub: `${iv.filter(i => !i.paid_at).length} unpaid.`, html: `<div class="panel"><table class="stack"><thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th>Job</th><th class="num">Total</th><th>Payment</th></tr></thead><tbody>${iv.map(i => `<tr><td>${esc(i.inv_no)}</td><td>${fT(i.created_at)}</td><td>${esc(i.customer)}</td><td><button class="link" data-act="job" data-id="${i.job_id}">${esc(i.job_no)}</button></td><td class="num">${rm(i.total)}</td><td>${i.paid_at ? `<span class="tag g">${esc(i.paid_method)}</span>` : '<span class="tag y">Unpaid</span>'}</td></tr>`).join('')}</tbody></table></div>` };
  },

  async mine() {
    const jobs = await get('jobs');
    return { title: `${esc(S.user.name.split(' ')[0])}'s jobs`, sub: `${jobs.length} assigned to you.`, html: `<div class="jgrid">${jobs.map(j => { const nx = NEXT[j.status], blk = nx === 'in repair' && j.est_state !== 'approved';
      return `<div class="jg"><div class="row sp"><span class="plate" style="font-size:18px">${esc(j.plate)}</span>${pill(j.status)}</div><h3>${esc(j.make + ' ' + j.model)}</h3><p class="mut sm">${esc(j.job_no)} · ${j.year}${+j.km ? ' · ' + (+j.km).toLocaleString() + ' km' : ''}</p><p>${esc(j.problems)}</p>${blk ? `<div class="note">${ic('clock')}<div>Waiting for the customer to approve the estimate before repair can start.</div></div>` : ''}
      <div class="row" style="margin-top:12px">${nx ? `<button class="btn pri big" data-act="next" data-id="${j.id}" ${blk ? 'disabled' : ''}>Move to ${LABEL[nx]}</button>` : ''}<button class="btn big" data-act="job" data-id="${j.id}">Log work or parts</button></div></div>`; }).join('') || '<div class="card empty" style="grid-column:1/-1">No jobs assigned to you right now.</div>'}</div>` };
  },

  async stock() {
    const parts = await get('parts'), low = parts.filter(p => p.qty <= p.min_qty), sup = await get('suppliers'), q = (S.ui.ps || '').toLowerCase();
    return { title: 'Parts stock', sub: 'Search, receive deliveries and add new parts.', html: `<div class="stats">${stat('box', parts.length, 'parts in the catalogue')}${stat('alert', low.length, 'at or below reorder level', low.length ? 'r' : 'g')}${stat('money', rm(parts.reduce((a, p) => a + p.qty * p.price, 0)), 'stock value', 'o')}</div>
      <div class="panel"><div class="ph"><h3>All parts</h3><input id="psearch" placeholder="Search by name or code" value="${esc(S.ui.ps || '')}" style="max-width:300px" data-chg="ps"></div><div class="scroll"><table class="stack"><thead><tr><th>Code</th><th>Part</th><th>Supplier</th><th class="num">Price</th><th class="num">In stock</th><th class="num">Reorder at</th><th></th></tr></thead><tbody id="ptb">${partRows(parts, q)}</tbody></table></div></div>
      <form data-form="part" class="card" style="margin-top:18px"><h3>Add a part</h3><div class="f2"><label>Code<input id="npc" name="code" required></label><label>Name<input id="npn" name="name" required></label><label>Price (RM)<input id="npp" name="price" type="number" step="0.01" min="0" required></label><label>Opening stock<input id="npq" name="qty" type="number" min="0" required></label><label>Reorder level<input id="npm" name="min_qty" type="number" min="0" required></label><label>Supplier<select id="nps" name="supplier_id">${sup.map(s => `<option value="${s.id}">${esc(s.name)}</option>`).join('')}</select></label></div><button class="btn blue">Add part</button></form>`, parts };
  },
  async alerts() {
    const [parts, sup] = await Promise.all([get('parts'), get('suppliers')]), low = parts.filter(p => p.qty <= p.min_qty), n = await get('notifications');
    return { title: 'Reorder alerts', sub: `${low.length} part${low.length === 1 ? '' : 's'} need ordering.`, html: `${low.map(p => { const s = sup.find(x => x.id == p.supplier_id); return `<div class="card attn row sp"><div><b>${esc(p.name)}</b><br><span class="sm mut">${esc(p.code)} · ${p.qty} left, reorder level ${p.min_qty}${s ? ' · ' + esc(s.name) + ' ' + esc(s.phone) + ' (' + esc(s.lead_time) + ')' : ''}</span></div><button class="btn pri sm" data-act="receive" data-id="${p.id}">Record delivery</button></div>`; }).join('') || '<div class="card empty">Every part is above its reorder level.</div>'}<h3 style="margin-top:28px">Recent alerts</h3><div class="panel"><div class="pb">${noteList(n)}</div></div>` };
  },
  async moves() { const m = await get('stock-moves'); return { title: 'Stock movements', sub: 'Parts in and out.', html: `<div class="panel"><table class="stack"><thead><tr><th>When</th><th>Part</th><th class="num">Change</th><th>Reason</th></tr></thead><tbody>${m.map(x => `<tr><td>${fT(x.at)}</td><td>${esc(x.name)}</td><td class="num" style="color:var(--${x.qty_change > 0 ? 'green' : 'red'});font-weight:700">${x.qty_change > 0 ? '+' : ''}${x.qty_change}</td><td>${esc(x.reason)}</td></tr>`).join('')}</tbody></table></div>` }; },
  async suppliers() { const s = await get('suppliers'); return { title: 'Suppliers', sub: '', html: `<div class="grid2" style="align-items:start"><div class="panel"><table><thead><tr><th>Supplier</th><th>Phone</th><th>Lead time</th><th class="num">Parts</th></tr></thead><tbody>${s.map(x => `<tr><td>${esc(x.name)}</td><td>${esc(x.phone)}</td><td>${esc(x.lead_time)}</td><td class="num">${x.parts}</td></tr>`).join('')}</tbody></table></div><form data-form="supplier" class="card"><h3>Add supplier</h3><label>Name<input id="sn" name="name" required></label><label>Phone<input id="sph" name="phone" required></label><label>Lead time<input id="sl" name="lead_time" placeholder="Next day" required></label><button class="btn blue">Add supplier</button></form></div>` }; },
  async usage() { const r = await get('reports/summary'); return { title: 'Parts usage', sub: 'Most used parts across all jobs.', html: `<div class="card">${bars(r.usage, v => v + ' used')}</div>` }; },

  async reports() {
    const r = await get('reports/summary');
    return { title: 'Reports', sub: 'Last 30 days unless stated.', html: `<div class="stats">${stat('check', r.completed, 'jobs completed', 'g')}${stat('money', 'RM ' + Math.round(r.revenue).toLocaleString(), 'revenue collected')}${stat('clock', r.avg_hours ? r.avg_hours + ' h' : '—', 'average drop-off to pickup', 'o')}${stat('car', r.open, 'jobs open now')}</div>
      <div class="rep"><div class="panel"><div class="ph"><h3>Revenue by week</h3></div><div class="pb">${bars(r.weeks.map(w => ({ label: w.label, value: w.value })), rm)}</div></div>
      <div class="panel"><div class="ph"><h3>Mechanic hours logged</h3></div><div class="pb">${bars(r.workload, v => v.toFixed(1) + ' h')}</div></div>
      <div class="panel"><div class="ph"><h3>Most used parts</h3></div><div class="pb">${bars(r.usage, v => v + ' used')}</div></div>
      <div class="panel"><div class="ph"><h3>Jobs by stage now</h3></div><div class="pb">${bars(STAGES.slice(0, 5).map(s => ({ label: LABEL[s], value: +(r.stages.find(x => x.label === s)?.value || 0) })), v => v)}</div></div></div>` };
  },
  async users() {
    const u = await get('users');
    const pend = u.filter(x => x.approval === 'pending'); return { title: 'Staff and users', sub: pend.length ? `${pend.length} sign-up${pend.length > 1 ? 's' : ''} waiting for your approval.` : `${u.length} staff accounts.`, html: `${pend.length ? `<h3>Waiting for approval</h3><div class="panel" style="margin-bottom:22px"><div class="scroll"><table class="stack"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th></th></tr></thead><tbody>${pend.map(x => `<tr><td>${who(x.name)}</td><td>${esc(x.username)}<div class="sm mut">${esc(x.email || '')}</div></td><td>${ROLE[x.role]}</td><td><button class="btn pri sm" data-act="approve" data-id="${x.id}">Approve</button> <button class="btn sm" data-act="declineu" data-id="${x.id}">Decline</button></td></tr>`).join('')}</tbody></table></div></div>` : ''}<h3>Staff</h3><div class="panel"><div class="scroll"><table class="stack"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th></tr></thead><tbody>${u.filter(x => x.approval !== 'pending').map(x => `<tr><td>${who(x.name)}</td><td>${esc(x.username)}</td><td>${ROLE[x.role]}</td><td>${x.approval === 'declined' ? '<span class="tag r">Declined</span>' : +x.id === +S.user.id ? '<span class="tag g">You</span>' : `<button class="btn sm" data-act="toggle" data-id="${x.id}">${+x.active ? 'Deactivate' : 'Reactivate'}</button>`} ${+x.active ? '' : '<span class="tag r">Inactive</span>'}</td></tr>`).join('')}</tbody></table></div></div>
      <form data-form="staff" class="card" style="margin-top:18px;max-width:720px"><h3>Add a staff account</h3><div class="f2"><label>Full name<input id="stn" name="name" required></label><label>Username<input id="stu" name="username" required pattern="[a-z0-9._]{3,20}"></label><label>Role<select id="str" name="role"><option value="advisor">Service advisor</option><option value="mechanic">Mechanic</option><option value="parts">Parts manager</option><option value="manager">Workshop manager</option></select></label><label>Temporary password<input id="stp" name="password" type="password" minlength="8" required autocomplete="new-password"></label></div><button class="btn blue">Create account</button></form>` };
  },
  async prices() {
    const s = (await get('public/info')).services;
    return { title: 'Service prices', sub: 'Changes apply to new estimates. Existing estimates keep their prices.', html: `<form data-form="prices" class="card" style="max-width:760px">${s.map(p => `<div class="prow"><label for="pr${p.id}">${esc(p.name)}</label><input id="pr${p.id}" name="${p.id}" type="number" step="1" min="0" value="${+p.price}"></div>`).join('')}<button class="btn blue" style="margin-top:16px">Save prices</button></form>` };
  },
};
const partRows = (parts, q) => parts.filter(p => !q || (p.name + p.code).toLowerCase().includes(q)).map(p => `<tr class="${p.qty <= p.min_qty ? 'lowr' : ''}"><td>${esc(p.code)}</td><td>${esc(p.name)}</td><td class="sm">${esc(p.supplier || '')}</td><td class="num">${rm(p.price)}</td><td class="num"><b>${p.qty}</b> ${p.qty <= p.min_qty ? '<span class="tag r">Low</span>' : ''}</td><td class="num">${p.min_qty}</td><td><button class="btn sm" data-act="receive" data-id="${p.id}">Delivery</button></td></tr>`).join('');
const BSTAT = { pending: ['', 'Waiting for the workshop'], accepted: ['g', 'Accepted'], proposed: ['o', 'New time suggested'], rejected: ['r', 'Not accepted'], arrived: ['g', 'Job card opened'], cancelled: ['r', 'Cancelled'] };
const bTag = b => { const [c, l] = BSTAT[b.status] || ['', b.status]; return `<span class="tag ${c}">${l}</span>`; };
const jcTag = b => b.job_no ? '<b class="jc">' + esc(b.job_no) + '</b>' : '—';
function bookTable(bk, mine) { return bk.length ? `<table class="stack"><thead><tr><th>Job card</th><th>When</th><th>Car</th><th>Service</th><th>Status</th></tr></thead><tbody>${bk.map(b => `<tr><td>${jcTag(b)}</td><td>${fD(b.book_date)}, ${b.book_time}</td><td><span class="plate">${esc(b.plate)}</span></td><td>${esc(b.service)}</td><td>${bTag(b)}
  ${b.status === 'rejected' && b.reason ? `<div class="sm mut">Reason: ${esc(b.reason)}</div>` : ''}
  ${b.status === 'proposed' ? `<div class="sm" style="margin:6px 0">The workshop suggests <b>${fD(b.prop_date)}, ${b.prop_time}</b>${b.reason ? ' (' + esc(b.reason) + ')' : ''}.</div><button class="btn pri sm" data-act="respond" data-id="${b.id}" data-d="accept">Accept new time</button> <button class="btn sm" data-act="respond" data-id="${b.id}" data-d="decline">Decline</button>` : ''}
  ${['pending', 'accepted'].includes(b.status) && mine ? `<button class="btn sm" data-act="cancelb" data-id="${b.id}">Cancel</button>` : ''}</td></tr>`).join('')}</tbody></table>` : '<div class="empty">No bookings yet.</div>'; }

/* ---------- shell and routing ---------- */
const parseRoute = () => location.hash.replace(/^#\/?/, '').split('/');
let token = 0;
async function render() {
  const my = ++token, [a, b] = parseRoute(), root = $('#root');
  if (S.offline && !S.user) { root.innerHTML = `<div class="wrap sec"><div class="card"><h3>${ic('alert')} Cannot reach the server</h3><p class="mut">${esc(S.offline)}</p><p>Start Apache and MySQL in XAMPP, then run the installer: <code>php database/install.php</code>. See the README.</p></div></div>`; return; }
  try {
    if (a === 'app') {
      if (!S.user) return go('login');
      const nav = NAV[S.user.role], view = nav.some(n => n[0] === b) ? b : nav[0][0];
      if (b !== view) return go('app/' + view);
      root.innerHTML = shell(view, '<div class="skel"></div>');
      const v = await VIEWS[view]();
      if (my !== token) return;
      $('#view').innerHTML = `<div class="mh"><div><h1>${v.title}</h1>${v.sub ? `<p>${v.sub}</p>` : ''}</div></div>${v.html}`;
      window.scrollTo(0, 0); return;
    }
    const page = ['home', 'track', 'book', 'login'].includes(a) ? a : 'home';
    let html;
    if (page === 'book' && S.user?.role === 'customer') return go('app/book');
    if (page === 'login' && S.user) return go('app/' + NAV[S.user.role][0][0]);
    html = page === 'home' ? await pageHome() : page === 'track' ? await pageTrack() : page === 'login' ? pageLogin() : pageBookGate();
    if (my !== token) return;
    root.innerHTML = topnav(page) + html + footer(); window.scrollTo(0, 0);
  } catch (e) { root.innerHTML = `<div class="wrap sec"><div class="card"><h3>Something went wrong</h3><p class="mut">${esc(e.message)}</p><a class="btn" href="#/home">Back home</a></div></div>`; }
}
function shell(view, inner) {
  const u = S.user;
  return `<div class="app"><aside class="side"><a class="logo" href="#/home"><span style="display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:var(--blue);color:#fff">${ic('wrench')}</span><b>Jaya Motor</b></a>
  ${NAV[u.role].map(([k, t, i]) => `<a class="nl ${k === view ? 'on' : ''}" href="#/app/${k}">${ic(i)}<span class="t">${t}</span></a>`).join('')}
  <div class="me"><span class="av">${esc(initials(u.name))}</span><div><span class="b">${esc(u.name)}</span>${ROLE[u.role]}</div><button class="btn sm" data-act="logout" title="Sign out" aria-label="Sign out" style="margin-left:auto;padding:0 10px">${ic('out')}</button></div></aside><main class="main" id="view">${inner}</main></div>`;
}
const refresh = async () => { await render(); if ($('#dlg').open && S.ui.job) await openJob(S.ui.job); };

/* ---------- job dialog ---------- */
async function openJob(id) {
  const u = S.user, j = await get('jobs/' + id), role = u.role;
  const adv = role === 'advisor' || role === 'manager', mine = role === 'mechanic' && +j.mechanic_id === +u.id, own = role === 'customer', open = j.status !== 'completed';
  let ms = [], parts = [], svcs = [];
  if (adv && open) [ms, parts, svcs] = await Promise.all([get('staff/mechanics'), get('parts'), get('public/info').then(i => i.services)]);
  if (mine) parts = await get('parts');
  const nx = NEXT[j.status], blk = nx === 'in repair' && j.est_state !== 'approved';
  const est = { draft: '<span class="tag">Draft</span>', sent: '<span class="tag y">Waiting for customer</span>', approved: '<span class="tag g">Approved</span>', rejected: '<span class="tag r">Rejected</span>' }[j.est_state];
  let h = `<div class="row sp"><div><span class="plate" style="font-size:17px">${esc(j.plate)}</span> <b>${esc(j.make + ' ' + j.model)}</b> <span class="mut">${j.year}</span></div>${pill(j.status)}</div>
  <p class="sm mut" style="margin:6px 0 0">${esc(j.customer)} · ${esc(j.phone || '')} · updates by ${esc(j.channel)}${+j.km ? ' · ' + (+j.km).toLocaleString() + ' km' : ''}</p>${rail(j.status, j.log)}
  <div class="grid2" style="gap:18px"><div><h3>Reported problems</h3><p>${esc(j.problems)}</p></div><div><h3>Mechanic</h3>${adv && open ? `<div class="row"><select id="amech" style="max-width:260px"><option value="">Not assigned</option>${mechSel(ms, j.mechanic_id)}</select><button class="btn sm" data-act="assign" data-id="${j.id}">Assign</button></div>` : `<p>${esc(j.mechanic || 'Not assigned')}</p>`}</div></div>
  <h3 style="margin-top:14px">Estimate ${est}</h3>${lines(j.lines, j.est_total)}`;
  if (adv && open && j.est_state !== 'approved') h += `<div class="mini"><select id="eadd"><optgroup label="Labour">${svcs.map(p => `<option value="svc:${p.id}">${esc(p.name)} · ${rm(p.price)}</option>`).join('')}</optgroup><optgroup label="Parts">${parts.map(p => `<option value="part:${p.id}">${esc(p.name)} · ${rm(p.price)}</option>`).join('')}</optgroup></select><input id="eq" type="number" min="1" value="1" aria-label="Quantity"><button class="btn sm" data-act="eadd" data-id="${j.id}">Add line</button>${j.lines.length ? `<button class="btn sm" data-act="eclear" data-id="${j.id}">Clear</button><button class="btn pri sm" data-act="esend" data-id="${j.id}">Send to customer</button>` : ''}</div>`;
  if (own && j.est_state === 'sent') h += `<div class="row" style="margin-top:12px"><button class="btn pri" data-act="est" data-d="approve" data-id="${j.id}">Approve ${rm(j.est_total)}</button><button class="btn" data-act="est" data-d="reject" data-id="${j.id}">Reject</button></div>`;
  h += `<div class="grid2" style="margin-top:18px;gap:18px"><div><h3>Work log</h3>${j.work.length ? `<ul class="notes">${j.work.map(w => `<li><span>${esc(w.description)}</span><small>${fT(w.at)} · ${esc(w.by_name)} · ${w.hours} h</small></li>`).join('')}</ul>` : '<p class="mut">Nothing logged yet.</p>'}${mine && !['ready', 'completed'].includes(j.status) ? `<div class="mini"><input id="wd" placeholder="Work done" aria-label="Work done"><input id="wh" type="number" step="0.25" min="0.25" value="0.5" aria-label="Hours"><button class="btn sm" data-act="wlog" data-id="${j.id}">Log</button></div>` : ''}</div>
  <div><h3>Parts used</h3>${j.used.length ? `<ul class="notes">${j.used.map(x => `<li><span>${x.qty} × ${esc(x.name)}</span><small>${fT(x.at)}</small></li>`).join('')}</ul>` : '<p class="mut">No parts recorded.</p>'}${mine && !['ready', 'completed'].includes(j.status) ? `<div class="mini"><select id="pu" aria-label="Part">${parts.map(p => `<option value="${p.id}" ${p.qty < 1 ? 'disabled' : ''}>${esc(p.name)} (${p.qty})</option>`).join('')}</select><input id="pq" type="number" min="1" value="1" aria-label="Quantity"><button class="btn sm" data-act="puse" data-id="${j.id}">Record</button></div>` : ''}</div></div>`;
  if ((mine || (role === 'manager')) && nx) h += `<div class="row" style="margin-top:16px"><button class="btn pri" data-act="next" data-id="${j.id}" ${blk ? 'disabled' : ''}>Move to ${LABEL[nx]}</button>${blk ? '<span class="sm mut">Needs an approved estimate first.</span>' : ''}</div>`;
  if (j.invoice) h += `<h3 style="margin-top:20px">Invoice ${esc(j.invoice.inv_no)} ${j.invoice.paid_at ? `<span class="tag g">Paid by ${esc(j.invoice.paid_method)}</span>` : '<span class="tag y">Unpaid</span>'}</h3>${lines(j.invoice.lines, j.invoice.total)}`;
  if (adv && j.invoice && !j.invoice.paid_at) h += `<div class="mini"><select id="pm" aria-label="Payment method"><option>Cash</option><option>Card</option><option>DuitNow QR</option><option>Bank transfer</option></select><button class="btn pri" data-act="pay" data-id="${j.id}">Record payment and release car</button></div>`;
  h += `<h3 style="margin-top:20px">Status history</h3><ul class="notes">${[...j.log].reverse().map(l => `<li><span>${LABEL[l.status]}</span><small>${fT(l.at)}${l.by_name ? ' · ' + esc(l.by_name) : ''}</small></li>`).join('')}</ul>`;
  $('#dlgT').textContent = j.job_no; $('#dlgB').innerHTML = h; S.ui.job = id; if (!$('#dlg').open) $('#dlg').showModal();
}
async function arriveDialog(id) {
  const bk = (await get('bookings')).find(b => +b.id === +id), ms = await get('staff/mechanics');
  $('#dlgT').textContent = 'Open job card'; S.ui.job = null;
  $('#dlgB').innerHTML = `<p><span class="plate">${esc(bk.plate)}</span> <b>${esc(bk.make + ' ' + bk.model)}</b> · ${esc(bk.customer)}</p><p class="mut sm">Booked: ${esc(bk.service)}${bk.note ? ' · Note: ' + esc(bk.note) : ''}</p><form data-form="arrive" data-id="${bk.id}"><label>Reported problems<textarea id="ap" name="problems" required>${esc(bk.service + (bk.note ? '. ' + bk.note : ''))}</textarea></label><div class="f2"><label>Mileage (km)<input id="akm" name="km" type="number" min="0" value="0"></label><label>Assign mechanic<select id="am" name="mechanic_id"><option value="">Later</option>${mechSel(ms)}</select></label></div><button class="btn pri">Open job card</button></form>`;
  $('#dlg').showModal();
}
async function rejectDialog(id) {
  const bk = (await get('bookings')).find(b => +b.id === +id); $('#dlgT').textContent = 'Reject ' + bk.job_no; S.ui.job = null;
  $('#dlgB').innerHTML = `<p><span class="plate">${esc(bk.plate)}</span> · ${esc(bk.customer)} · ${esc(bk.service)}</p><form data-form="reject" data-id="${bk.id}"><label>Reason (the customer will read this)<textarea id="rj" name="reason" required placeholder="For example: we are fully booked that day"></textarea></label><button class="btn pri">Send rejection</button></form>`;
  $('#dlg').showModal();
}
async function proposeDialog(id) {
  const bk = (await get('bookings')).find(b => +b.id === +id), d = bk.book_date >= today() ? bk.book_date : today(), sl = (await get('slots?date=' + d)).slots; $('#dlgT').textContent = 'Suggest another time for ' + bk.job_no; S.ui.job = null;
  $('#dlgB').innerHTML = `<p><span class="plate">${esc(bk.plate)}</span> · ${esc(bk.customer)} asked for ${fD(bk.book_date)}, ${bk.book_time}</p><form data-form="propose" data-id="${bk.id}"><div class="f2"><label>New date<input id="pd" name="date" type="date" min="${today()}" value="${d}" required data-chg="pdate"></label><label>New time<select id="pt" name="time" required>${sl.map(x => `<option value="${x.time}">${x.time} · ${x.free} bay${x.free > 1 ? 's' : ''} free</option>`).join('') || '<option value="">No free slot</option>'}</select></label></div><label>Note to the customer (optional)<input id="pn" name="reason" placeholder="For example: the mechanic is on leave"></label><button class="btn pri">Send suggestion</button></form>`;
  $('#dlg').showModal();
}
async function receiveDialog(id) {
  const p = (await get('parts')).find(x => +x.id === +id); $('#dlgT').textContent = 'Record delivery'; S.ui.job = null;
  $('#dlgB').innerHTML = `<p><b>${esc(p.name)}</b> · ${p.qty} in stock</p><form data-form="receive" data-id="${p.id}"><label>Quantity received<input id="rq" name="qty" type="number" min="1" value="${Math.max(1, p.min_qty * 2 - p.qty)}" required></label><label>Delivery note<input id="rr" name="ref" placeholder="DO-10023"></label><button class="btn pri">Add to stock</button></form>`; $('#dlg').showModal();
}

/* ---------- events ---------- */
document.addEventListener('click', e => {
  const b = e.target.closest('[data-act]'); if (!b) return; const a = b.dataset.act, id = b.dataset.id, v = s => $(s)?.value;
  run(async () => { switch (a) {
    case 'close': $('#dlg').close(); S.ui.job = null; break;
    case 'logout': await post('auth/logout'); S.user = null; go('home'); break;
    case 'demo': { const r = await post('auth/login', { username: b.dataset.u, password: 'demo1234' }); S.user = r.user; go('app/' + NAV[S.user.role][0][0]); break; }
    case 'tab': S.ui[b.dataset.k] = b.dataset.v; render(); break;
    case 'job': await openJob(id); break;
    case 'cancelb': await post(`bookings/${id}/cancel`); await refresh(); break;
    case 'arrive': await arriveDialog(id); break;
    case 'receive': await receiveDialog(id); break;
    case 'assign': sent(await post(`jobs/${id}/assign`, { mechanic_id: v('#amech') })); await refresh(); break;
    case 'eadd': { const [kind, ref] = v('#eadd').split(':'); await post(`jobs/${id}/estimate/line`, { kind, ref_id: +ref, qty: +v('#eq') || 1 }); await refresh(); break; }
    case 'eclear': await post(`jobs/${id}/estimate/clear`); await refresh(); break;
    case 'esend': sent(await post(`jobs/${id}/estimate/send`)); await refresh(); break;
    case 'est': { await post(`jobs/${id}/estimate/decision`, { decision: b.dataset.d }); toast(b.dataset.d === 'approve' ? 'Estimate approved' : 'Estimate rejected', b.dataset.d === 'approve' ? 'The mechanic can now start the repair.' : 'The advisor will contact you.'); await refresh(); break; }
    case 'next': sent(await post(`jobs/${id}/status`)); await refresh(); break;
    case 'wlog': await post(`jobs/${id}/work`, { description: v('#wd'), hours: +v('#wh') }); await refresh(); break;
    case 'puse': sent(await post(`jobs/${id}/parts`, { part_id: +v('#pu'), qty: +v('#pq') || 1 })); await refresh(); break;
    case 'pay': sent(await post(`jobs/${id}/pay`, { method: v('#pm') })); await refresh(); break;
    case 'accept': sent(await post(`bookings/${id}/accept`)); await refresh(); break;
    case 'rejectd': await rejectDialog(id); break;
    case 'proposed': await proposeDialog(id); break;
    case 'respond': { const r = await post(`bookings/${id}/respond`, { decision: b.dataset.d }); sent(r); await refresh(); break; }
    case 'approve': { const r = await post(`users/${id}/approve`); sent(r); await refresh(); break; }
    case 'declineu': { await post(`users/${id}/decline`); await refresh(); break; }
    case 'toggle': await post(`users/${id}/toggle`); await refresh(); break;
  } });
});
document.addEventListener('input', e => { if (e.target.dataset.chg === 'ps') { S.ui.ps = e.target.value; run(async () => { const p = await get('parts'); $('#ptb').innerHTML = partRows(p, S.ui.ps.toLowerCase()); }); } });
document.addEventListener('change', e => { if (e.target.dataset.chg === 'pdate') { run(async () => { const s = (await get('slots?date=' + e.target.value)).slots; $('#pt').innerHTML = s.map(x => `<option value="${x.time}">${x.time} · ${x.free} bay${x.free > 1 ? 's' : ''} free</option>`).join('') || '<option value="">No free slot</option>'; }); } if (e.target.dataset.chg === 'bdate') { S.ui.bdate = e.target.value; run(async () => { const s = (await get('slots?date=' + e.target.value)).slots; $('#bt').innerHTML = s.map(x => `<option value="${x.time}">${x.time} · ${x.free} bay${x.free > 1 ? 's' : ''} free</option>`).join('') || '<option value="">No free slots</option>'; }); } });
document.addEventListener('submit', e => {
  const f = e.target.closest('form[data-form]'); if (!f) return; e.preventDefault();
  const F = Object.fromEntries(new FormData(f)), k = f.dataset.form;
  run(async () => { switch (k) {
    case 'track': S.ui.track = { no: F.no.trim(), plate: F.plate.trim() }; go('track'); break;
    case 'reject': sent(await post(`bookings/${f.dataset.id}/reject`, F)); $('#dlg').close(); await refresh(); break;
    case 'propose': if (!F.time) throw new Error('Pick a date with a free time slot.'); sent(await post(`bookings/${f.dataset.id}/propose`, F)); $('#dlg').close(); await refresh(); break;
    case 'login': try { const r = await post('auth/login', F); S.user = r.user; go('app/' + NAV[S.user.role][0][0]); } catch (x) { $('#lerr').textContent = x.message; } break;
    case 'register': try { const r = await post('auth/register', F); if (r.pending) { f.reset(); $('#rerr').className = 'ok'; $('#rerr').textContent = r.message; toast('Sign-up sent', r.message); break; } S.user = r.user; go('app/garage'); toast('Welcome', 'Add your car to start booking.'); } catch (x) { $('#rerr').className = 'err'; $('#rerr').textContent = x.message; } break;
    case 'vehicle': await post('vehicles', { ...F, year: +F.year }); await render(); break;
    case 'book': if (!F.time) throw new Error('Pick a date with a free time slot.'); sent(await post('bookings', { ...F, vehicle_id: +F.vehicle_id, service_id: +F.service_id })); await render(); break;
    case 'arrive': { const r = await post(`bookings/${f.dataset.id}/arrive`, { ...F, km: +F.km || 0 }); sent(r); S.ui.board = 1; await render(); await openJob(r.id); break; }
    case 'walkin': { const r = await post('walkin', { ...F, customer_id: F.customer_id ? +F.customer_id : null, year: +F.year, km: +F.km || 0 }); sent(r); await openJob(r.id); f.reset(); break; }
    case 'receive': { const r = await post(`parts/${f.dataset.id}/receive`, F); $('#dlg').close(); toast('Stock updated', `Now ${r.qty} in stock.`); await render(); break; }
    case 'part': await post('parts', { ...F, price: +F.price, qty: +F.qty, min_qty: +F.min_qty, supplier_id: +F.supplier_id }); await render(); break;
    case 'supplier': await post('suppliers', F); await render(); break;
    case 'staff': await post('users', F); toast('Account created', `${F.name} can now sign in as ${F.username}.`); await render(); break;
    case 'prices': await post('services/prices', { prices: F }); toast('Saved', 'Service prices updated.'); break;
  } });
});
$('#dlg').addEventListener('close', () => { S.ui.job = null; });
addEventListener('hashchange', render);
loadMe().then(render);
}
