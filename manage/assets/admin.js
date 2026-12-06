/* ============================================================
 * Emberlyn Admin Panel — shared client
 * Vanilla JS + Alpine.js + Tailwind (CDN). Talks to the Core PHP
 * admin API (backend/public/index.php).
 * ============================================================ */

window.EmberlynAdmin = (function () {
  'use strict';

  // API base — override with ?api=<url> or localStorage 'emberlyn_api_url'.
  const API_BASE =
    new URLSearchParams(location.search).get('api') ||
    localStorage.getItem('emberlyn_api_url') ||
    'http://localhost:7000';

  const TOKEN_KEY = 'emberlyn_admin_token';
  const PROFILE_KEY = 'emberlyn_admin_profile';

  function token() {
    return localStorage.getItem(TOKEN_KEY);
  }

  function setToken(t) {
    t ? localStorage.setItem(TOKEN_KEY, t) : localStorage.removeItem(TOKEN_KEY);
  }

  function profile() {
    try {
      return JSON.parse(localStorage.getItem(PROFILE_KEY) || 'null');
    } catch {
      return null;
    }
  }

  function setProfile(p) {
    p ? localStorage.setItem(PROFILE_KEY, JSON.stringify(p)) : localStorage.removeItem(PROFILE_KEY);
  }

  async function api(path, options = {}) {
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
    const t = token();
    if (t) headers.Authorization = 'Bearer ' + t;

    const res = await fetch(API_BASE + path, {
      method: options.method || 'GET',
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
    });

    let body = null;
    const text = await res.text();
    if (text) {
      try {
        body = JSON.parse(text);
      } catch {
        body = { status: 'error', message: 'Invalid server response.' };
      }
    }

    if (!res.ok) {
      if (res.status === 401 && path !== '/admin/auth/login') {
        logout();
        location.href = 'login.html';
      }
      const err = new Error((body && body.message) || 'Request failed');
      err.status = res.status;
      err.body = body;
      throw err;
    }
    return body ? body.data : null;
  }

  function logout() {
    setToken(null);
    setProfile(null);
    localStorage.removeItem('emberlyn_admin_permissions');
  }

  async function requireAuth() {
    if (!token()) {
      location.replace('login.html');
      return null;
    }
    try {
      const data = await api('/admin/auth/me');
      setProfile(data.admin);
      localStorage.setItem('emberlyn_admin_permissions', JSON.stringify(data.admin.permissions || []));
      return data.admin;
    } catch (e) {
      logout();
      location.replace('login.html');
      return null;
    }
  }

  function can(permission) {
    const perms = JSON.parse(localStorage.getItem('emberlyn_admin_permissions') || '[]');
    return perms.includes('*') || perms.includes(permission);
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
  }

  function timeAgo(iso) {
    if (!iso) return '—';
    const sec = Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / 1000));
    if (sec < 60) return 'just now';
    if (sec < 3600) return Math.floor(sec / 60) + 'm ago';
    if (sec < 86400) return Math.floor(sec / 3600) + 'h ago';
    return Math.floor(sec / 86400) + 'd ago';
  }

  function toast(message, type = 'success') {
    const el = document.getElementById('toast');
    if (!el) return;
    el.textContent = message;
    el.className =
      'fixed bottom-6 right-6 z-50 px-4 py-3 rounded-lg text-white text-sm shadow-lg ' +
      (type === 'error' ? 'bg-red-600' : type === 'warn' ? 'bg-amber-600' : 'bg-emerald-600');
    el.style.display = 'block';
    clearTimeout(el._t);
    el._t = setTimeout(() => (el.style.display = 'none'), 3200);
  }

  /* Sidebar + topbar shell injected into #layout. */
  const NAV = [
    { key: 'dashboard', label: 'Dashboard', href: 'dashboard.html', icon: '📊', perm: null },
    { key: 'analytics', label: 'Executive', href: 'analytics.html', icon: '📈', perm: 'analytics.view' },
    { key: 'product', label: 'Product', href: 'product.html', icon: '🧩', perm: 'analytics.view' },
    { key: 'user-analytics', label: 'Users (Analytics)', href: 'user-analytics.html', icon: '🌍', perm: 'analytics.view' },
    { key: 'revenue', label: 'Revenue', href: 'revenue.html', icon: '💰', perm: 'analytics.view' },
    { key: 'billing', label: 'Billing', href: 'billing.html', icon: '🧾', perm: 'billing.manage' },
    { key: 'subscriptions', label: 'Subscriptions', href: 'subscriptions.html', icon: '🔁', perm: 'subscriptions.view' },
    { key: 'payments', label: 'Payments', href: 'payments.html', icon: '💳', perm: 'payments.view' },
    { key: 'invoices', label: 'Invoices', href: 'invoices.html', icon: '📄', perm: 'finance.view' },
    { key: 'refunds', label: 'Refunds', href: 'refunds.html', icon: '↩️', perm: 'refunds.manage' },
    { key: 'fraud', label: 'Fraud', href: 'fraud.html', icon: '🛡️', perm: 'fraud.view' },
    { key: 'plans', label: 'Plans', href: 'plans.html', icon: '🏷️', perm: 'subscriptions.manage' },
    { key: 'entitlements', label: 'Entitlements', href: 'entitlements.html', icon: '🔓', perm: 'entitlements.manage' },
    { key: 'ai-ops', label: 'AI Ops', href: 'ai-ops.html', icon: '🤖', perm: 'aiops.view' },
    { key: 'health', label: 'System Health', href: 'health.html', icon: '💚', perm: 'monitoring.view' },
    { key: 'infra', label: 'Infrastructure', href: 'infra.html', icon: '🖥️', perm: 'monitoring.view' },
    { key: 'queue', label: 'Queue Monitor', href: 'queue.html', icon: '📨', perm: 'monitoring.view' },
    { key: 'flags', label: 'Feature Flags', href: 'flags.html', icon: '🚩', perm: 'feature_flags.manage' },
    { key: 'incidents', label: 'Incidents', href: 'incidents.html', icon: '🚨', perm: 'incidents.manage' },
    { key: 'logs', label: 'Log Explorer', href: 'logs.html', icon: '📜', perm: 'logs.view' },
    { key: 'retention', label: 'Retention', href: 'retention.html', icon: '🔁', perm: 'analytics.view' },
    { key: 'cohorts', label: 'Cohorts', href: 'cohorts.html', icon: '🗂️', perm: 'analytics.view' },
    { key: 'reporting', label: 'Report Center', href: 'reporting.html', icon: '📄', perm: 'reports.export' },
    { key: 'dashboards', label: 'Dashboards', href: 'dashboards.html', icon: '📐', perm: 'analytics.manage' },
    { key: 'users', label: 'Users', href: 'users.html', icon: '👥', perm: 'users.view' },
    { key: 'couples', label: 'Couples', href: 'couples.html', icon: '💑', perm: 'couples.view' },
    { key: 'moderation', label: 'Moderation', href: 'moderation.html', icon: '🚩', perm: 'content.moderation' },
    { key: 'reports', label: 'Reports', href: 'reports.html', icon: '📮', perm: 'content.moderation' },
    { key: 'support', label: 'Support', href: 'support.html', icon: '🎫', perm: 'support.manage' },
    { key: 'cases', label: 'Cases', href: 'cases.html', icon: '🔍', perm: 'content.moderation' },
    { key: 'roles', label: 'Roles', href: 'roles.html', icon: '🎭', perm: 'roles.manage' },
    { key: 'permissions', label: 'Permissions', href: 'permissions.html', icon: '🔑', perm: 'permissions.manage' },
    { key: 'sessions', label: 'Sessions', href: 'sessions.html', icon: '🖥️', perm: null },
    { key: 'security', label: 'Security Center', href: 'security.html', icon: '🛡️', perm: 'security.view' },
    { key: 'activity', label: 'Audit Logs', href: 'activity.html', icon: '📜', perm: 'audit.view' },
    { key: 'profile', label: 'Profile', href: 'profile.html', icon: '👤', perm: null },
  ];

  function renderLayout(active, admin) {
    const layout = document.getElementById('layout');
    if (!layout) return;
    const items = NAV.filter((n) => !n.perm || can(n.perm))
      .map(
        (n) => `<a href="${n.href}" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium transition
        ${n.key === active ? 'bg-emerald-600/20 text-emerald-400' : 'text-slate-300 hover:bg-slate-700/40'}">
        <span>${n.icon}</span>${n.label}</a>`,
      )
      .join('');

    layout.innerHTML = `
      <aside class="fixed inset-y-0 left-0 w-64 bg-slate-900 border-r border-slate-800 flex flex-col z-30">
        <div class="px-5 py-5 border-b border-slate-800">
          <div class="text-emerald-400 font-extrabold text-lg tracking-tight">Emberlyn<span class="text-slate-400"> Admin</span></div>
          <div class="text-[11px] text-slate-500 mt-0.5">The moments between us.</div>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">${items}</nav>
        <div class="p-4 border-t border-slate-800">
          <button onclick="window.EmberlynAdmin.doLogout()" class="w-full text-left text-sm text-slate-400 hover:text-red-400 flex items-center gap-2 px-2 py-1">
            ⏻ Sign out
          </button>
        </div>
      </aside>
      <div class="md:pl-64">
        <header class="sticky top-0 z-20 bg-slate-900/80 backdrop-blur border-b border-slate-800 px-6 py-4 flex items-center justify-between">
          <div class="text-slate-300 text-sm capitalize">${active}${admin ? ' · ' + esc(admin.first_name) : ''}</div>
          <div class="text-xs text-slate-500">Role: ${admin && admin.roles ? admin.roles.join(', ') : ''}</div>
        </header>
        <main id="page-body" class="p-6"></main>
      </div>
      <div id="toast" style="display:none"></div>`;

    // Move the page's own content into the shell.
    const host = document.getElementById('page');
    if (host && host.innerHTML.trim()) {
      document.getElementById('page-body').innerHTML = host.innerHTML;
      host.innerHTML = '';
    }
  }

  async function boot(active) {
    const admin = await requireAuth();
    if (!admin) return;
    renderLayout(active, admin);
    return admin;
  }

  function doLogout() {
    api('/admin/auth/logout', { method: 'POST' }).catch(() => undefined);
    logout();
    location.href = 'login.html';
  }

  /* ============================================================
   * Lightweight SVG charts (no external lib) for analytics pages.
   * ============================================================ */
  function fmt(n) {
    if (n == null || isNaN(n)) return '0';
    if (Math.abs(n) >= 1000000) return (n / 1000000).toFixed(1) + 'M';
    if (Math.abs(n) >= 1000) return (n / 1000).toFixed(1) + 'k';
    if (Math.abs(n) < 1 && n !== 0) return Number(n).toFixed(2);
    return Math.round(n).toString();
  }

  function escAttr(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  }

  function lineChart(labels, values, opts = {}) {
    const w = opts.w || 560, h = opts.h || 220;
    const pad = { t: 20, r: 16, b: 30, l: 44 };
    const n = labels.length;
    if (n === 0) return '<div class="text-slate-500 text-xs py-8 text-center">No data</div>';
    const max = Math.max(1, ...values.map(Number));
    const iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
    const x = (i) => pad.l + (n === 1 ? iw / 2 : (i / (n - 1)) * iw);
    const y = (v) => pad.t + ih - (v / max) * ih;
    const points = labels.map((_, i) => [x(i), y(Number(values[i]))]);
    const line = points.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ');
    const area = 'M' + points[0][0].toFixed(1) + ',' + (pad.t + ih) + ' ' + line + ' L' + points[points.length - 1][0].toFixed(1) + ',' + (pad.t + ih) + ' Z';
    const grid = [];
    for (let g = 0; g <= 4; g++) {
      const gy = pad.t + (ih / 4) * g;
      grid.push(`<line x1="${pad.l}" y1="${gy}" x2="${w - pad.r}" y2="${gy}" stroke="#1e293b" stroke-width="1"/>`);
      grid.push(`<text x="${pad.l - 6}" y="${gy + 3}" text-anchor="end" font-size="9" fill="#64748b">${fmt(max - (max / 4) * g)}</text>`);
    }
    const dots = points.map((p, i) =>
      `<circle cx="${p[0].toFixed(1)}" cy="${p[1].toFixed(1)}" r="2.5" fill="#10B981"><title>${escAttr(labels[i])}: ${escAttr(values[i])}</title></circle>`).join('');
    const xLabels = labels.map((l, i) =>
      (n <= 14 || i % Math.ceil(n / 14) === 0 || i === n - 1)
        ? `<text x="${x(i).toFixed(1)}" y="${h - 10}" text-anchor="middle" font-size="9" fill="#64748b">${escAttr(String(l))}</text>` : '').join('');
    return `<svg viewBox="0 0 ${w} ${h}" class="w-full h-auto">${grid.join('')}
      <path d="${area}" fill="${opts.fill || '#10B981'}" opacity="0.12"/>
      <path d="${line}" fill="none" stroke="${opts.color || '#10B981'}" stroke-width="2" stroke-linejoin="round"/>
      ${dots}${xLabels}</svg>`;
  }

  function barChart(labels, values, opts = {}) {
    const w = opts.w || 560, h = opts.h || 220;
    const pad = { t: 16, r: 16, b: 30, l: 44 };
    const n = labels.length;
    if (n === 0) return '<div class="text-slate-500 text-xs py-8 text-center">No data</div>';
    const max = Math.max(1, ...values.map(Number));
    const iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
    const bw = Math.max(2, Math.min(28, iw / n - 4));
    const bars = labels.map((l, i) => {
      const bx = pad.l + (i / n) * iw + (iw / n - bw) / 2;
      const bh = (Number(values[i]) / max) * ih;
      const by = pad.t + ih - bh;
      return `<rect x="${bx.toFixed(1)}" y="${by.toFixed(1)}" width="${bw}" height="${bh.toFixed(1)}" rx="2" fill="${opts.color || '#10B981'}"><title>${escAttr(l)}: ${escAttr(values[i])}</title></rect>`;
    }).join('');
    const grid = [];
    for (let g = 0; g <= 4; g++) {
      const gy = pad.t + (ih / 4) * g;
      grid.push(`<line x1="${pad.l}" y1="${gy}" x2="${w - pad.r}" y2="${gy}" stroke="#1e293b"/>`);
      grid.push(`<text x="${pad.l - 6}" y="${gy + 3}" text-anchor="end" font-size="9" fill="#64748b">${fmt(max - (max / 4) * g)}</text>`);
    }
    const xLabels = labels.map((l, i) =>
      (n <= 14 || i % Math.ceil(n / 14) === 0 || i === n - 1)
        ? `<text x="${(pad.l + (i / n) * iw + (iw / n) / 2).toFixed(1)}" y="${h - 10}" text-anchor="middle" font-size="9" fill="#64748b">${escAttr(String(l))}</text>` : '').join('');
    return `<svg viewBox="0 0 ${w} ${h}" class="w-full h-auto">${grid.join('')}${bars}${xLabels}</svg>`;
  }

  function pieChart(labels, values, opts = {}) {
    const total = values.reduce((a, b) => a + Number(b), 0);
    if (total <= 0) return '<div class="text-slate-500 text-xs py-8 text-center">No data</div>';
    const colors = opts.colors || ['#10B981', '#0ea5e9', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#f43f5e', '#84cc16'];
    let angle = -90;
    const segs = labels.map((l, i) => {
      const frac = Number(values[i]) / total;
      const a2 = angle + frac * 360;
      const x1 = 50 + 40 * Math.cos((angle * Math.PI) / 180);
      const y1 = 50 + 40 * Math.sin((angle * Math.PI) / 180);
      const x2 = 50 + 40 * Math.cos((a2 * Math.PI) / 180);
      const y2 = 50 + 40 * Math.sin((a2 * Math.PI) / 180);
      const large = frac > 0.5 ? 1 : 0;
      const seg = `<path d="M50,50 L${x1.toFixed(1)},${y1.toFixed(1)} A40,40 0 ${large} 1 ${x2.toFixed(1)},${y2.toFixed(1)} Z" fill="${colors[i % colors.length]}"><title>${escAttr(l)}: ${fmt(values[i])} (${(frac * 100).toFixed(1)}%)</title></path>`;
      angle = a2;
      return seg;
    }).join('');
    return `<svg viewBox="0 0 100 100" class="w-full h-auto max-h-56">${segs}</svg>`;
  }

  function funnelChart(steps, opts = {}) {
    if (!steps || steps.length === 0) return '<div class="text-slate-500 text-xs py-8 text-center">No funnel data</div>';
    const max = Math.max(1, ...steps.map((s) => Number(s.users)));
    const w = 100;
    return steps.map((s, i) => {
      const frac = Number(s.users) / max;
      const left = (w - frac * w) / 2;
      const conv = s.conversion != null ? ' · ' + (s.conversion * 100).toFixed(1) + '%' : '';
      return `<div class="flex items-center gap-3 mb-2">
        <div class="w-24 text-right text-[10px] text-slate-400 uppercase" >${escAttr(s.step)}</div>
        <div class="relative h-8" style="width:${(frac * 100).toFixed(1)}%;min-width:8%">
          <div class="absolute inset-0 rounded" style="background:${opts.color || '#10B981'};opacity:${(0.35 + 0.65 * (i / Math.max(1, steps.length - 1))).toFixed(2)}"></div>
          <div class="absolute inset-0 flex items-center justify-center text-[10px] text-white font-medium" >${fmt(s.users)}${conv}</div>
        </div>
      </div>`;
    }).join('');
  }

  function heatmap(rows, opts = {}) {
    if (!rows || rows.length === 0) return '<div class="text-slate-500 text-xs py-8 text-center">No cohort data</div>';
    const cols = opts.days || [0, 1, 7, 30, 60, 90];
    const header = '<div class="w-28"></div>' + cols.map((c) => `<div class="w-9 text-center text-[9px] text-slate-500">D${c}</div>`).join('');
    const body = rows.map((r) => {
      const cells = cols.map((c) => {
        const rate = r.curve && r.curve[c] != null ? r.curve[c] : null;
        if (rate == null) return '<div class="w-9 h-7 bg-slate-800/30 rounded"></div>';
        const alpha = Math.min(1, rate * 4);
        return `<div class="w-9 h-7 rounded flex items-center justify-center text-[9px] font-medium" style="background:rgba(16,185,129,${alpha.toFixed(2)})" title="${escAttr(r.cohort_name)} D${c}: ${(rate * 100).toFixed(1)}%">${(rate * 100).toFixed(0)}</div>`;
      }).join('');
      return `<div class="flex items-center gap-1 mb-1"><div class="w-28 text-[10px] text-slate-400 truncate" title="${escAttr(r.cohort_name)}">${escAttr(r.cohort_name)}</div>${cells}</div>`;
    }).join('');
    return `<div class="overflow-x-auto"><div class="flex gap-1 mb-2">${header}</div>${body}</div>`;
  }

  return {
    API_BASE, token, setToken, profile, setProfile, api, logout, requireAuth,
    can, esc, timeAgo, toast, boot, renderLayout, doLogout, NAV,
    fmt, lineChart, barChart, pieChart, funnelChart, heatmap,
  };
})();
