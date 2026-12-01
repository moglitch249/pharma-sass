/**
 * Super Admin Frontend App
 */
import { api } from './api.js?v=38';
import { iconHtml, toast, showLoading } from '../ui.js?v=38';

let saUser = null;

const v = '?v=38';
const PAGES = {
  '/dashboard': () => import('./pages/dashboard.js' + v),
  '/pharmacies': () => import('./pages/pharmacies.js' + v),
  '/subscriptions': () => import('./pages/subscriptions.js' + v),
  '/plans': () => import('./pages/plans.js' + v),
  '/audit': () => import('./pages/audit.js' + v),
};

async function boot() {
  const hash = window.location.hash.slice(1) || '/dashboard';
  
  // Login route exception
  if (hash === '/login') {
    renderLogin();
    return;
  }
  
  // Auth check
  saUser = { name: 'Super Admin' };
  try {
    const res = await api.get('/super-admin/api/dashboard'); // Use dashboard as quick auth check for now
    if (res.user) saUser = res.user;
  } catch (e) {
    if (e.message === 'Unauthorized' || e.message === 'Forbidden') return;
  }
  
  renderLayout();
  navigate(hash);
  
  window.addEventListener('hashchange', () => {
    navigate(window.location.hash.slice(1) || '/dashboard');
  });
}

function renderLogin() {
  const root = document.getElementById('app');
  root.innerHTML = `
    <div style="width:100%;max-width:360px;padding:var(--sp-8);background:#fff;border-radius:var(--radius);border:1px solid var(--border)">
      <div style="text-align:center;margin-bottom:var(--sp-6)">
        <h1 style="font-size:var(--text-xl);margin-bottom:var(--sp-2)">Super Admin Portal</h1>
        <p class="text-secondary text-sm">System administration only</p>
      </div>
      <form id="sa-login-form" class="flex-col gap-4">
        <div class="form-group">
          <label>Email Address</label>
          <input class="input" type="email" name="email" required>
        </div>
        <div class="form-group">
          <label>Password</label>
          <input class="input" type="password" name="password" required>
        </div>
        <button class="btn btn-primary w-full" type="submit" style="margin-top:var(--sp-4)">Sign In</button>
      </form>
    </div>
  `;

  document.getElementById('sa-login-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button');
    btn.disabled = true;
    btn.textContent = 'Verifying...';
    
    try {
      await api.post('/super-admin/api/auth/login', {
        email: e.target.email.value,
        password: e.target.password.value
      });
      window.location.hash = '#/dashboard';
      window.location.reload();
    } catch(err) {
      toast(err.message || 'Login failed.', 'error');
      btn.disabled = false;
      btn.textContent = 'Sign In';
    }
  });
}

function renderLayout() {
  const root = document.getElementById('app');
  root.innerHTML = `
    <div class="app-shell">
      <!-- Sidebar -->
      <aside class="sidebar" style="background:var(--sidebar-bg);color:var(--sidebar-text)">
        <div class="sidebar-brand" style="border-bottom:1px solid rgba(255,255,255,0.1)">
          <div class="sidebar-brand-name" style="color:var(--sidebar-text);font-size:var(--text-lg)">Platform Admin</div>
        </div>
        <nav class="sidebar-nav" style="padding-top:var(--sp-4)">
          <a href="#/dashboard" class="nav-link" style="color:var(--sidebar-text)">
            ${iconHtml('activity', 18)} Metrics
          </a>
          <a href="#/pharmacies" class="nav-link" style="color:var(--sidebar-text)">
            ${iconHtml('server', 18)} Tenants
          </a>
          <a href="#/subscriptions" class="nav-link" style="color:var(--sidebar-text)">
            ${iconHtml('credit-card', 18)} Subscriptions
          </a>
          <a href="#/plans" class="nav-link" style="color:var(--sidebar-text)">
            ${iconHtml('layers', 18)} Pricing Plans
          </a>
          <a href="#/audit" class="nav-link" style="color:var(--sidebar-text)">
            ${iconHtml('shield', 18)} Audit Logs
          </a>
        </nav>
        
        <div class="sidebar-footer" style="margin-top:auto;border-top:1px solid rgba(255,255,255,0.1)">
          <button id="sa-logout-btn" class="nav-link" style="color:var(--sidebar-text);width:100%">
            ${iconHtml('log-out', 18)} Logout
          </button>
        </div>
      </aside>
      
      <main style="display:flex;flex-direction:column;min-width:0;height:100vh">
        <header class="topbar">
          <div style="flex:1"></div>
          <div class="topbar-actions" style="display:flex;align-items:center;gap:var(--sp-2)">
            <div style="font-size:var(--text-sm);font-weight:500">${saUser?.name || 'Admin'}</div>
            <img src="https://ui-avatars.com/api/?name=${encodeURIComponent(saUser?.name || 'Admin')}&background=random&color=fff" class="avatar avatar-sm" alt="Avatar">
          </div>
        </header>
        <div class="main-content" id="page-root">
          <!-- Page loaded here -->
        </div>
      </main>
    </div>
  `;

  document.getElementById('sa-logout-btn').addEventListener('click', async () => {
    try {
      await api.post('/super-admin/api/auth/logout');
    } catch(e){}
    window.location.hash = '#/login';
    window.location.reload();
  });
}

async function navigate(path) {
  if (path === '/login') return;
  const pageRoot = document.getElementById('page-root');
  if (!pageRoot) return;

  // Active state
  document.querySelectorAll('.sidebar-link').forEach(l => {
    if (l.getAttribute('href') === '#' + path) {
      l.classList.add('active');
      l.style.background = 'var(--sidebar-active)';
    } else {
      l.classList.remove('active');
      l.style.background = '';
    }
  });

  const loadModule = PAGES[path];
  if (!loadModule) {
    pageRoot.innerHTML = `<div class="empty-state"><div class="empty-state-title">404</div><p>Page not found</p></div>`;
    return;
  }

  showLoading(pageRoot, 1);
  try {
    const mod = await loadModule();
    if (mod.render) await mod.render(pageRoot);
  } catch(e) {
    pageRoot.innerHTML = `<div class="alert alert-danger">Failed to load page: ${e.message}</div>`;
  }
}

// Start
boot();

