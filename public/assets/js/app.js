/* =========================================================
   SkillsBridge - Frontend JavaScript
   ========================================================= */

// Derive the API path from this script so the app works from any install folder.
const appScriptUrl = document.currentScript
  ? document.currentScript.src
  : new URL('assets/js/app.js', window.location.href).toString();
const API = new URL('../../api/', appScriptUrl).toString();

/* ---------- Helpers ---------- */

// Escape HTML to prevent XSS
function safe(s) {
  return String(s == null ? '' : s)
    .replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
window.safe = safe;

const $  = s => document.querySelector(s);
const $$ = s => document.querySelectorAll(s);

// Show message in an element
const msg = (id, text, isError = false) => {
  const el = $(id);
  if (!el) return;
  el.textContent = text;
  el.style.color = isError ? '#c0392b' : '#27ae60';
  el.classList.toggle('error', isError);
};

// Format currency
const money = n => 'PKR ' + Number(n || 0).toLocaleString('en-PK');

// Generic API request
async function request(file, method = 'GET', data = null) {
  const url = API.endsWith('/') ? API + file : API + '/' + file;
  const opt = {
    method,
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin'
  };
  if (data) opt.body = JSON.stringify(data);

  const r = await fetch(url, opt);
  let j;
  try { j = await r.json(); } catch { throw new Error('Server did not return JSON. Check: ' + url); }
  if (!r.ok || j.ok === false) throw new Error(j.message || 'Request failed');
  return j;
}
window.request = request;

/* ---------- Navbar: show logged-in user ---------- */
(async function updateNavbar() {
  try {
    const me = await request('me.php');
    const authLink = $('#auth-link');
    if (authLink) {
      authLink.textContent = me.user.name;
      authLink.href = 'profile.html';
    }
    const joinLink = $('#join-link');
    if (joinLink) joinLink.style.display = 'none';
    window.currentUser = me.user;
  } catch (err) { window.currentUser = null; }
})();

// Convert form to plain object
function formData(f) {
  return Object.fromEntries(new FormData(f).entries());
}

/* ---------- Project card renderer ---------- */
function card(p, apply = false) {
  const beginnerBadge = (p.level === 'Beginner')
    ? '<span class="badge" style="background:#27ae60;color:white;padding:2px 8px;border-radius:4px;font-size:0.8em;margin-right:5px;">Beginner Friendly</span>'
    : '';

  const fileLink = p.attachment
    ? `<p style="margin:10px 0;"><a href="uploads/${safe(p.attachment)}" target="_blank" style="color:#3498db;font-weight:bold;">View Attachment</a></p>`
    : '';

  return `<article class="project-card" style="position:relative;">
    <div style="margin-bottom:10px;">
      ${beginnerBadge}
      <span class="badge" style="background:#444;color:white;padding:2px 8px;border-radius:4px;font-size:0.8em;">${safe(p.category || 'Project')}</span>
    </div>
    <h3>${safe(p.title)}</h3>
    <p>${safe(p.description || '')}</p>
    ${fileLink}
    <p><b>${money(p.contract_amount || p.budget || p.price || 0)}</b>${
      p.match_percent !== undefined && p.match_percent !== null
        ? ' - <span style="color:var(--purple-bright);font-weight:bold;">' + p.match_percent + '% skill match</span>'
        : ''
    }</p>
    <div class="tag-row" style="margin:10px 0;">
      ${(p.skills || '').split(',').filter(Boolean)
          .map(s => `<span>${safe(s)}</span>`).join('')}
    </div>
    ${apply ? `<button class="btn" data-apply="${p.id}" data-budget="${safe(p.budget || 0)}" style="width:100%;">Apply Now</button>` : ''}
  </article>`;
}

/* ---------- Projects: load, search, filter ---------- */
async function loadProjects() {
  const box = $('#projects-list');
  if (!box) return;

  try {
    const q = $('#project-search')?.value?.trim() || '';
    const level = $('#project-level-filter')?.value || '';
    const query = [];
    if (q) query.push('q=' + encodeURIComponent(q));
    if (level) query.push('level=' + encodeURIComponent(level));

    const url = 'projects.php' + (query.length ? '?' + query.join('&') : '');
    box.innerHTML = '<p class="muted">Loading projects...</p>';

    const j = await request(url);
    box.innerHTML = j.projects.length
      ? j.projects.map(p => card(p, true)).join('')
      : '<p>No projects found.</p>';
  } catch (e) {
    box.innerHTML = `<p style="color:red">Error: ${e.message}</p>`;
  }
}

$('#search-projects')?.addEventListener('click', loadProjects);
$('#project-search')?.addEventListener('keydown', e => { if (e.key === 'Enter') loadProjects(); });
$('#project-level-filter')?.addEventListener('change', loadProjects);
if ($('#projects-list')) loadProjects();

/* ---------- Post project (with file upload) ---------- */
$('#project-form')?.addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.target;
  const fd = new FormData(form);
  const btn = form.querySelector('button[type="submit"]');
  const originalText = btn.textContent;
  btn.disabled = true;
  btn.textContent = 'Publishing...';

  try {
    const res = await fetch(API + 'projects.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    });
    const j = await res.json();
    if (!res.ok || j.ok === false) throw new Error(j.message || 'Error');
    msg('#project-message', j.message);
    form.reset();
    loadProjects();
  } catch (x) {
    msg('#project-message', x.message, true);
  } finally {
    btn.disabled = false;
    btn.textContent = originalText;
  }
});

/* ---------- Services: load + create ---------- */
async function loadServices() {
  const box = $('#services-list');
  if (!box) return;
  try {
    const j = await request('services.php');
    box.innerHTML = j.services.length
      ? j.services.map(s => `
          <article class="project-card">
            <small>${safe(s.category)} - ${s.delivery_days} days</small>
            <h3>${safe(s.title)}</h3>
            <p>${safe(s.description)}</p>
            <b>${money(s.price)}</b>
            <p>By ${safe(s.seller_name)}</p>
          </article>`).join('')
      : '<p>No services listed yet.</p>';
  } catch (e) { box.innerHTML = `<p style="color:red">Error: ${e.message}</p>`; }
}

$('#search-services')?.addEventListener('click', loadServices);
if ($('#services-list')) loadServices();

$('#service-form')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    const j = await request('services.php', 'POST', formData(e.target));
    msg('#service-message', j.message);
    e.target.reset();
    loadServices();
  } catch (x) { msg('#service-message', x.message, true); }
});

/* ---------- Auth forms ---------- */
$('#register-form')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await request('register.php', 'POST', formData(e.target));
    msg('#form-message', 'Account created. Redirecting...');
    setTimeout(() => { location.href = 'profile.html'; }, 400);
  } catch (x) { msg('#form-message', x.message, true); }
});

$('#login-form')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await request('login.php', 'POST', formData(e.target));
    msg('#form-message', 'Login successful. Redirecting...');
    setTimeout(() => { location.href = 'dashboard.html'; }, 300);
  } catch (x) { msg('#form-message', x.message, true); }
});

$('#logout-btn')?.addEventListener('click', async () => {
  try { await request('logout.php', 'GET'); } catch (e) {}
  location.href = 'login.html';
});

$('#profile-form')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    const j = await request('profile.php', 'POST', formData(e.target));
    msg('#profile-message', j.message);
  } catch (x) { msg('#profile-message', x.message, true); }
});

/* ---------- Dashboard ---------- */
async function dashboard() {
  if (!$('#welcome-name')) return;

  try {
    const me = await request('me.php');
    window.currentUser = me.user;

    $('#welcome-name').textContent = me.user.name || 'there';
    $('#user-role').textContent = 'Account: ' + me.user.role + ' | Mode: ' + (me.user.active_mode || 'freelancer');

    // Load wallet display
    if ($('#wallet-box')) loadWallet();

    // Load notifications
    if ($('#notif-box')) loadNotifications();

    // Load disputes
    if ($('#disputes-box')) loadDisputes();

    $('#loading-state').style.display = 'none';
    $('#dashboard-content').style.display = 'block';
  } catch (e) {
    if (/log[\s_-]*in|unauthori|session|auth/i.test(e.message)) { location.href = 'login.html'; return; }
    const roleEl = $('#user-role');
    if (roleEl) roleEl.textContent = e.message;
    $('#loading-state').style.display = 'none';
    $('#dashboard-content').style.display = 'block';
  }
}
dashboard();

/* ---------- Switch mode ---------- */
$('#switch-mode')?.addEventListener('click', async function () {
  this.disabled = true;
  try {
    const j = await request('me.php');
    const next = (j.user.active_mode === 'client') ? 'freelancer' : 'client';
    await request('switch-mode.php', 'POST', { role: next });
    location.reload();
  } catch (e) { alert(e.message); this.disabled = false; }
});

/* ---------- Apply to project ---------- */
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-apply]');
  if (!b) return;

  const cover = prompt('Write a short cover message:');
  if (cover === null) return;
  const price = prompt('Your expected price (PKR, at or below project budget):', b.dataset.budget || '');
  if (price === null) return;
  if (!Number.isFinite(Number(price)) || Number(price) <= 0) {
    alert('Enter a valid positive price.');
    return;
  }

  try {
    const j = await request('applications.php', 'POST', {
      project_id: Number(b.dataset.apply),
      cover_message: cover,
      expected_price: Number(price || 0)
    });
    alert(j.message);
  } catch (x) { alert(x.message); }
});

/* ---------- Wallet functions ---------- */
async function loadWallet() {
  const box = $('#wallet-box');
  if (!box) return;
  try {
    const w = await request('wallet.php');
    box.innerHTML = `
      <p><b>Available:</b> PKR ${w.balance}</p>
      <p><b>In Escrow:</b> PKR ${w.escrow}</p>
      <h4>Recent transactions</h4>
      <ul>${(w.transactions || []).map(t => `<li>${t.type} - PKR ${t.amount} - ${t.created_at}</li>`).join('') || '<li>No transactions</li>'}</ul>
    `;
  } catch (e) { box.innerHTML = `<p style="color:red">${e.message}</p>`; }
}

async function topUp() {
  const amt = prompt('How much to add? (demo)');
  if (!amt) return;
  try {
    const j = await request('wallet.php', 'POST', { action: 'deposit', amount: Number(amt) });
    alert(j.message);
    loadWallet();
  } catch (e) { alert(e.message); }
}

/* ---------- Notifications ---------- */
async function loadNotifications() {
  const box = $('#notif-box');
  if (!box) return;
  try {
    const j = await request('notifications.php');
    box.innerHTML = j.notifications.length
      ? j.notifications.map(n => `<p>${safe(n.message)} <small>${n.created_at}</small></p>`).join('')
      : '<p>No notifications.</p>';
  } catch (e) { box.innerHTML = `<p style="color:red">${e.message}</p>`; }
}

/* ---------- Disputes ---------- */
async function loadDisputes() {
  const box = $('#disputes-box');
  if (!box) return;
  try {
    const j = await request('disputes.php');
    box.innerHTML = j.disputes.length
      ? j.disputes.map(d => `<p><b>${safe(d.project_title)}</b> - ${d.status} - ${safe(d.reason)}</p>`).join('')
      : '<p>No disputes.</p>';
  } catch (e) { box.innerHTML = `<p style="color:red">${e.message}</p>`; }
}

function openDisputeForm() {
  const pid = prompt('Project ID?');
  const reason = prompt('What is the issue?');
  if (!pid || !reason) return;
  request('disputes.php', 'POST', { project_id: Number(pid), reason })
    .then(j => { alert(j.message); loadDisputes(); })
    .catch(e => alert(e.message));
}

/* ---------- Milestones ---------- */
async function loadMilestones(projectId) {
  try {
    const j = await request('milestones.php?project_id=' + projectId);
    return j.milestones;
  } catch (e) { return []; }
}

async function createMilestone(projectId, title, amount) {
  try {
    const j = await request('milestones.php', 'POST', { project_id: projectId, title, amount });
    alert(j.message);
  } catch (e) { alert(e.message); }
}

async function fundMilestone(milestoneId) {
  try {
    const j = await request('wallet.php', 'POST', { action: 'fund', milestone_id: milestoneId });
    alert(j.message);
    loadWallet();
  } catch (e) { alert(e.message); }
}

async function releaseMilestone(milestoneId) {
  try {
    const j = await request('wallet.php', 'POST', { action: 'release', milestone_id: milestoneId });
    alert(j.message);
    loadWallet();
  } catch (e) { alert(e.message); }
}

async function submitMilestone(milestoneId) {
  try {
    const j = await request('milestones.php', 'PATCH', { milestone_id: milestoneId });
    alert(j.message);
  } catch (e) { alert(e.message); }
}

/* ---------- Site-wide chatbot ---------- */
function addChatLine(messages, text, isUser) {
  const line = document.createElement('p');
  line.textContent = text;
  line.style.cssText = 'margin:6px 0;color:' + (isUser ? '#a18fff' : '#cbd5e1') + ';text-align:' + (isUser ? 'right' : 'left');
  messages.appendChild(line);
  messages.scrollTop = messages.scrollHeight;
}

function setupChatbot() {
  if (!document.getElementById('chatbot-widget')) {
    const widget = document.createElement('div');
    widget.id = 'chatbot-widget';
    widget.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999';
    widget.innerHTML = `
      <button id="chat-toggle" type="button" aria-label="Open SkillsBridge helper" style="width:56px;height:56px;border-radius:50%;background:#6366f1;color:white;border:none;font-size:24px;cursor:pointer">?</button>
      <div id="chat-box" style="display:none;width:320px;height:400px;background:#1e293b;border-radius:12px;margin-top:10px;flex-direction:column;border:1px solid #334155;overflow:hidden">
        <div style="padding:12px;background:#0f172a;font-weight:bold;color:white">SkillsBridge Helper</div>
        <div id="chat-messages" role="log" aria-live="polite" style="flex:1;overflow-y:auto;padding:12px;font-size:14px"></div>
        <form id="chat-form" style="display:flex;padding:8px;gap:8px">
          <input id="chat-input" aria-label="Ask SkillsBridge Helper" placeholder="Ask about projects or payments..." style="flex:1;min-width:0;padding:8px;border-radius:6px;border:1px solid #334155;background:#0f172a;color:white">
          <button id="chat-send" type="submit" style="padding:8px 14px;background:#6366f1;color:white;border:none;border-radius:6px;cursor:pointer">Send</button>
        </form>
      </div>`;
    document.body.appendChild(widget);
  }

  const toggle = document.getElementById('chat-toggle');
  const box = document.getElementById('chat-box');
  const form = document.getElementById('chat-form');
  const input = document.getElementById('chat-input');
  const messages = document.getElementById('chat-messages');
  if (!toggle || !box || !form || !input || !messages) return;

  toggle.addEventListener('click', () => {
    box.style.display = box.style.display === 'none' ? 'flex' : 'none';
    if (box.style.display === 'flex') input.focus();
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    addChatLine(messages, text, true);
    input.value = '';
    const send = form.querySelector('button[type="submit"]');
    send.disabled = true;
    try {
      const response = await request('chatbot.php', 'POST', {message: text});
      addChatLine(messages, response.reply || 'No answer was returned.', false);
    } catch (error) {
      addChatLine(messages, 'Could not contact the helper: ' + error.message, false);
    } finally {
      send.disabled = false;
      input.focus();
    }
  });
}
setupChatbot();

/* ---------- DOM Lab ---------- */
$('#change-text')?.addEventListener('click', () => {
  $('#dom-title').textContent = $('#dom-input').value || 'Hello, SkillsBridge';
  $('#dom-output').textContent = 'Changed with textContent.';
});
$('#toggle-style')?.addEventListener('click', () => {
  $('.dom-text')?.classList.toggle('changed');
  $('#dom-output').textContent = 'classList.toggle() used.';
});
$('#add-item')?.addEventListener('click', () => {
  const li = document.createElement('li');
  li.textContent = $('#dom-input').value || 'New skill';
  $('#dom-list')?.appendChild(li);
  $('#dom-output').textContent = 'createElement + appendChild used.';
});
$('#remove-item')?.addEventListener('click', () => {
  const ul = $('#dom-list');
  if (ul && ul.lastElementChild) {
    ul.removeChild(ul.lastElementChild);
    $('#dom-output').textContent = 'removeChild used.';
  } else {
    $('#dom-output').textContent = 'Nothing to remove.';
  }
});