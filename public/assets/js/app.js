/**
 * Main application entry point.
 *
 * Responsibilities:
 *   - Boot the app (check auth, load user)
 *   - Render login or main shell
 *   - Hash-based client-side routing
 *   - Sidebar navigation
 */

import { api } from './api.js?v=40';
import { store } from './store.js?v=40';
import { toast, iconHtml, fmt, escHtml } from './ui.js?v=40';
import { t, getLang, setLang } from './i18n.js?v=40';

const v = '?v=40';

// Page modules — loaded lazily
const PAGES = {
  dashboard:  () => import('./pages/dashboard.js' + v),
  pos:        () => import('./pages/pos.js?v=40'),
  products:   () => import('./pages/products.js?v=40'),
  inventory:  () => import('./pages/inventory.js?v=40'),
  sales:      () => import('./pages/sales.js' + v),
    returns:    () => import('./pages/returns.js' + v),
    accounting: () => import('./pages/accounting.js' + v),
  customers:  () => import('./pages/customers.js' + v),
  suppliers:  () => import('./pages/suppliers.js' + v),
  expenses:   () => import('./pages/expenses.js' + v),
  reports:    () => import('./pages/reports.js' + v),
  settings:   () => import('./pages/settings.js' + v),
  users:      () => import('./pages/users.js' + v),
};

const NAV = [
  { section: t('overview') },
  { key: 'dashboard',  label: t('dashboard'),  icon: 'layout-dashboard' },
  { key: 'pos',        label: t('pos'),         icon: 'shopping-cart', perm: 'sales.create' },
  { section: t('inventory_section') },
  { key: 'products',   label: t('products'),    icon: 'package',       perm: 'products.view' },
  { key: 'inventory',  label: t('stock'),       icon: 'boxes',         perm: 'inventory.view' },
  { key: 'suppliers',  label: t('suppliers'),   icon: 'truck' },
  { section: t('sales_section') },
  { key: 'sales',      label: t('sales'),       icon: 'receipt',       perm: 'sales.view' },
  { key: 'returns',    label: t('returns_history') || 'Returns', icon: 'rotate-ccw', perm: 'sales.view' },
  { key: 'customers',  label: t('customers'),   icon: 'users',         perm: 'customers.view' },
  { key: 'expenses',   label: t('expenses'),    icon: 'credit-card' },
  { key: 'accounting', label: t('accounting') || 'Accounting', icon: 'book', perm: 'reports.view' },
  { section: t('reports_section') },
  { key: 'reports',    label: t('reports'),     icon: 'bar-chart-2',   perm: 'reports.view' },
  { section: t('admin_section') },
  { key: 'users',      label: t('team'),        icon: 'user-cog',      perm: 'employees.view' },
  { key: 'settings',   label: t('settings'),    icon: 'settings',      perm: 'settings.manage' },
];

// ----------------------------------------------------------------
// Boot
// ----------------------------------------------------------------

async function boot() {
  try {
    const res = await api.get('/api/auth/me');
    store.set('user', res.user);
    store.set('permissions', res.permissions || []);
    renderShell();
    route();
  } catch (e) {
    if (e.status === 401) {
      renderLogin();
    } else {
      renderLogin('Could not connect to the server.');
    }
  }
}

// ----------------------------------------------------------------
// Login view
// ----------------------------------------------------------------

function renderLogin(errorMsg = '') {
  document.getElementById('root').innerHTML = `
    <div class="login-wrap">
      <div class="login-card">
        <div class="login-logo">Pharma<span>.</span></div>
        <h1 class="login-heading">Sign in</h1>
        <p class="login-sub">Enter your credentials to continue.</p>
        ${errorMsg ? `<div class="alert alert-danger mb-4" role="alert">${iconHtml('alert-circle', 16)} ${escHtml(errorMsg)}</div>` : ''}
        <form class="login-form" id="login-form" novalidate>
          <div class="form-group">
            <label for="login-email">Email</label>
            <input class="input" type="email" id="login-email" name="email" autocomplete="username" required placeholder="you@pharmacy.com">
          </div>
          <div class="form-group">
            <label for="login-password">Password</label>
            <input class="input" type="password" id="login-password" name="password" autocomplete="current-password" required>
          </div>
          <div id="login-error" class="hidden" role="alert"></div>
          <button class="btn btn-primary btn-lg w-full" type="submit" id="login-btn">
            Sign in
          </button>
        </form>
      </div>
    </div>
  `;

  document.getElementById('login-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('login-btn');
    const errEl = document.getElementById('login-error');
    const email = document.getElementById('login-email').value.trim();
    const password = document.getElementById('login-password').value;

    btn.disabled = true;
    btn.textContent = 'Signing in...';
    errEl.className = 'hidden';

    try {
      const res = await api.post('/api/auth/login', { email, password });
      
      if (res.user && res.user.role === 'super_admin') {
        window.location.href = '/super-admin';
        return;
      }

      store.set('user', res.user);
      store.set('permissions', res.permissions || []);
      renderShell();
      route();
    } catch (err) {
      errEl.className = 'alert alert-danger';
      errEl.innerHTML = `${iconHtml('alert-circle', 16)} ${escHtml(err.message || 'Login failed.')}`;
      btn.disabled = false;
      btn.textContent = 'Sign in';
    }
  });
}

// ----------------------------------------------------------------
// App shell
// ----------------------------------------------------------------

function renderShell() {
  const user = store.get('user');
  const perms = store.get('permissions');

  const navItems = NAV.map(item => {
    if (item.section) {
      return `<div class="sidebar-section-label">${escHtml(item.section)}</div>`;
    }
    if (item.perm && !perms.includes(item.perm)) return '';
    return `
      <button class="nav-link" data-route="${item.key}" id="nav-${item.key}">
        ${iconHtml(item.icon, 16)}
        ${escHtml(item.label)}
      </button>
    `;
  }).join('');

  document.getElementById('root').innerHTML = `
    <div class="app-shell">

      <!-- Sidebar -->
      <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <div class="sidebar-brand">
          <span class="sidebar-brand-name">Pharma<span>.</span></span>
        </div>
        <nav class="sidebar-nav" aria-label="Navigation">
          ${navItems}
        </nav>
        <div class="sidebar-footer">
          <div style="font-size:var(--text-sm);font-weight:500;color:var(--text-primary)">${escHtml(user?.name || '')}</div>
          <div style="font-size:var(--text-xs);color:var(--text-secondary)">${escHtml(user?.role_name || '')}</div>
          <button class="btn btn-ghost btn-sm w-full" id="logout-btn" style="justify-content:flex-start;margin-top:4px">
            ${iconHtml('log-out', 14)} ${t('sign_out')}
          </button>
        </div>
      </aside>

      <!-- Topbar -->
      <header class="topbar" role="banner">
        <button class="btn btn-ghost btn-icon" id="menu-toggle" aria-label="Toggle menu" style="display:none">
          ${iconHtml('menu', 18)}
        </button>
        <span class="topbar-title" id="topbar-title">Dashboard</span>
        <div class="topbar-actions">
          <button class="btn btn-ghost btn-sm" id="lang-toggle" style="font-weight:600">
            ${getLang() === 'ar' ? 'EN' : 'عربي'}
          </button>
          <button class="btn btn-ghost btn-icon" id="theme-toggle" aria-label="${t('toggle_theme')}">
            ${iconHtml('moon', 16)}
          </button>
          <button class="btn btn-ghost btn-icon" id="notifications-btn" aria-label="Notifications" style="position:relative">
            ${iconHtml('bell', 16)}
            <span id="notif-badge" class="hidden" style="position:absolute;top:6px;right:6px;width:7px;height:7px;border-radius:50%;background:var(--danger)"></span>
          </button>
          <div style="display:flex;align-items:center;margin-left:var(--sp-2)">
            <img src="https://ui-avatars.com/api/?name=${encodeURIComponent(user?.name || 'U')}&background=random&color=fff" class="avatar avatar-sm" alt="Avatar">
          </div>
        </div>
      </header>

      <!-- Main content -->
      <main class="main-content" id="main-content" role="main">
        <div id="page-root"></div>
      </main>

    </div>
  `;

  // Sidebar nav click
  document.querySelectorAll('.nav-link[data-route]').forEach(btn => {
    btn.addEventListener('click', () => navigate(btn.dataset.route));
  });

  // Logout
  document.getElementById('logout-btn').addEventListener('click', async () => {
    await api.post('/api/auth/logout').catch(() => {});
    store.set('user', null);
    store.set('permissions', []);
    renderLogin();
  });

  // Theme toggle
  const themeBtn = document.getElementById('theme-toggle');
  themeBtn.addEventListener('click', () => {
    const isDark = document.documentElement.dataset.theme === 'dark';
    document.documentElement.dataset.theme = isDark ? 'light' : 'dark';
    themeBtn.innerHTML = iconHtml(isDark ? 'moon' : 'sun', 16);
    localStorage.setItem('theme', isDark ? 'light' : 'dark');
  });

  // Restore saved theme
  const savedTheme = localStorage.getItem('theme') || 'light';
  document.documentElement.dataset.theme = savedTheme;
  themeBtn.innerHTML = iconHtml(savedTheme === 'dark' ? 'sun' : 'moon', 16);

  // Lang toggle
  document.getElementById('lang-toggle').addEventListener('click', () => {
    setLang(getLang() === 'ar' ? 'en' : 'ar');
  });

  // Mobile menu
  const menuBtn = document.getElementById('menu-toggle');
  if (window.innerWidth <= 900) menuBtn.style.display = '';
  menuBtn.addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
  });

  // Hash routing
  window.addEventListener('hashchange', route);
}

// ----------------------------------------------------------------
// Router
// ----------------------------------------------------------------

export function navigate(key) {
  window.location.hash = '#/' + key;
}

async function route() {
  const hash = window.location.hash.replace('#/', '') || 'dashboard';
  const key  = hash.split('/')[0];

  if (!PAGES[key]) {
    navigate('dashboard');
    return;
  }

  // Update active nav
  document.querySelectorAll('.nav-link[data-route]').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.route === key);
  });

  // Update topbar title
  const nav = NAV.find(n => n.key === key);
  const title = nav?.label || key;
  const titleEl = document.getElementById('topbar-title');
  if (titleEl) titleEl.textContent = title;

  // Update page title
  document.title = `${title} – Pharma`;

  // Render page
  const pageRoot = document.getElementById('page-root');
  if (!pageRoot) return;

  pageRoot.innerHTML = `<div style="padding:var(--sp-8);text-align:center;color:var(--text-tertiary);font-size:var(--text-sm)">Loading...</div>`;

  try {
    const mod = await PAGES[key]();
    mod.render(pageRoot, hash);
  } catch (e) {
    console.error('Page load error', e);
    pageRoot.innerHTML = `<div class="alert alert-danger">${iconHtml('alert-circle', 16)} Failed to load this page. Try refreshing.</div>`;
  }
}

// ----------------------------------------------------------------
// Start
// ----------------------------------------------------------------

boot();


