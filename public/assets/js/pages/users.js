/**
 * Users & Roles management page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, showLoading, showEmptyState, confirm, badge, renderPagination } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';
import { store } from '../store.js?v=38';

let state = {
  tab: 'users', // users, roles
  users: [],
  roles: [],
  branches: [],
};

export async function render(root) {
  try {
    const res = await api.get('/api/settings');
    state.branches = res.branches || [];
  } catch(e) {}

  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('team_management')}</h1>
        <p class="page-subtitle">${t('manage_staff')}</p>
      </div>
      <div id="header-actions"></div>
    </div>

    <div class="toolbar" style="border-bottom:1px solid var(--border);padding-bottom:0;margin-bottom:var(--sp-5);gap:var(--sp-4)">
      <button class="nav-link tab-link active" data-tab="users" style="width:auto;border-radius:0;border-bottom:2px solid var(--accent);padding-bottom:10px;font-weight:500;color:var(--text-primary)">
        ${t('employees')}
      </button>
      <button class="nav-link tab-link" data-tab="roles" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('roles_permissions')}
      </button>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table id="main-table"></table>
      </div>
    </div>
  `;

  root.querySelectorAll('.tab-link').forEach(btn => {
    btn.addEventListener('click', () => {
      root.querySelectorAll('.tab-link').forEach(b => {
        b.style.borderBottomColor = 'transparent';
        b.style.fontWeight = 'normal';
        b.style.color = 'var(--text-secondary)';
      });
      btn.style.borderBottomColor = 'var(--accent)';
      btn.style.fontWeight = '500';
      btn.style.color = 'var(--text-primary)';
      state.tab = btn.dataset.tab;
      load(root);
    });
  });

  load(root);
}

async function load(root) {
  const table = root.querySelector('#main-table');
  const actions = root.querySelector('#header-actions');
  
  if (state.tab === 'users') {
    actions.innerHTML = `
      <button class="btn btn-primary" id="add-user-btn">
        ${iconHtml('user-plus', 16)} ${t('add_user')}
      </button>
    `;
    actions.querySelector('#add-user-btn').addEventListener('click', () => showUserForm(root));
    
    table.innerHTML = `
      <thead>
        <tr>
          <th>${t('name')}</th>
          <th>${t('role')}</th>
          <th>${t('branch')}</th>
          <th>${t('status')}</th>
          <th>${t('last_login')}</th>
          <th style="width:80px"></th>
        </tr>
      </thead>
      <tbody id="table-body"></tbody>
    `;
  } else {
    actions.innerHTML = `
      <button class="btn btn-primary" id="add-role-btn">
        ${iconHtml('shield', 16)} ${t('create_role')}
      </button>
    `;
    actions.querySelector('#add-role-btn').addEventListener('click', () => showRoleForm(root));
    
    table.innerHTML = `
      <thead>
        <tr>
          <th>${t('role_name')}</th>
          <th>${t('description')}</th>
          <th>${t('permissions')}</th>
        </tr>
      </thead>
      <tbody id="table-body"></tbody>
    `;
  }

  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    if (state.tab === 'users') {
      // Need roles to render the edit form anyway
      const rolesRes = await api.get('/api/roles').catch(()=>[]);
      state.roles = rolesRes;
      
      const res = await api.get('/api/users');
      state.users = res || [];
      
      if (state.users.length === 0) {
        showEmptyState(tbody, { title: t('no_employees'), message: t('add_employee_to_get_started'), colspan: 6 });
      } else {
        tbody.innerHTML = state.users.map((u, i) => `
          <tr>
            <td>
              <div class="font-medium">${escHtml(u.name)}</div>
              <div class="text-xs text-secondary">${escHtml(u.email)}</div>
            </td>
            <td><span class="badge badge-neutral">${escHtml(u.role_name)}</span></td>
            <td class="text-secondary text-sm">${escHtml(u.branch_name || t('all_branches'))}</td>
            <td>${u.status === 'active' ? badge('active', t('active')) : badge('inactive', t('inactive'))}</td>
            <td class="text-secondary text-xs">${u.last_login_at ? fmt.datetime(u.last_login_at) : t('never')}</td>
            <td>
              <div style="display:flex;gap:4px">
                <button class="btn btn-ghost btn-icon btn-sm edit-btn" data-idx="${i}" aria-label="${t('edit')}">
                  ${iconHtml('edit-2', 14)}
                </button>
                <button class="btn btn-ghost btn-icon btn-sm reset-btn" data-id="${u.id}" aria-label="${t('reset_password')}">
                  ${iconHtml('key', 14)}
                </button>
                <button class="btn btn-ghost btn-icon btn-sm del-btn" data-id="${u.id}" ${u.id === store.get('user')?.id ? 'disabled' : ''} aria-label="${t('deactivate')}">
                  ${iconHtml('slash', 14)}
                </button>
              </div>
            </td>
          </tr>
        `).join('');

        tbody.querySelectorAll('.edit-btn').forEach(btn => {
          btn.addEventListener('click', () => showUserForm(root, state.users[btn.dataset.idx]));
        });
        tbody.querySelectorAll('.del-btn').forEach(btn => {
          btn.addEventListener('click', async () => {
            if(await confirm({title:t('deactivate_user'), message:t('deactivate_user_confirm'), danger:true})) {
              try {
                await api.delete(`/api/users/${btn.dataset.id}`);
                toast(t('user_deactivated'), 'success');
                load(root);
              } catch(e) {
                toast(e.message || t('failed'), 'error');
              }
            }
          });
        });
        tbody.querySelectorAll('.reset-btn').forEach(btn => {
          btn.addEventListener('click', async () => {
            const newPassword = window.prompt(t('enter_new_password'));
            if (!newPassword) return;
            if (newPassword.length < 8) {
              toast(t('password_min_8'), 'error');
              return;
            }
            try {
              await api.post(`/api/users/${btn.dataset.id}/reset-password`, { password: newPassword });
              toast(t('password_reset_success'), 'success');
            } catch(e) {
              toast(e.message || t('failed_reset_password'), 'error');
            }
          });
        });
      }
    } else {
      const res = await api.get('/api/roles');
      state.roles = res || [];
      
      if (state.roles.length === 0) {
        showEmptyState(tbody, { title: t('no_roles'), message: t('create_role_first'), colspan: 3 });
      } else {
        tbody.innerHTML = state.roles.map(r => `
          <tr>
            <td class="font-medium">${escHtml(r.name)}</td>
            <td class="text-secondary text-sm">${escHtml(r.description || '-')}</td>
            <td>
              <div style="display:flex;flex-wrap:wrap;gap:4px">
                ${(r.permissions||[]).map(p => `<span class="badge badge-neutral" style="font-size:10px">${p}</span>`).join('')}
              </div>
            </td>
          </tr>
        `).join('');
      }
    }

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Failed to load data.</td></tr>`;
    toast('Failed to load data.', 'error');
  }
}

function showUserForm(root, user = null) {
  const isEdit = !!user;

  const { close } = openModal({
    title: isEdit ? t('edit_employee') : t('add_employee'),
    body: `
      <form id="user-form" class="flex-col gap-4">
        <div class="grid-2">
          <div class="form-group">
            <label>${t('name')}</label>
            <input class="input" type="text" name="name" required value="${escHtml(user?.name || '')}">
          </div>
          <div class="form-group">
            <label>${t('email')}</label>
            <input class="input" type="email" name="email" required value="${escHtml(user?.email || '')}" ${isEdit ? 'disabled' : ''}>
          </div>
        </div>
        
        ${!isEdit ? `
        <div class="form-group">
          <label>${t('password')}</label>
          <input class="input" type="password" name="password" minlength="8" required>
        </div>
        ` : ''}

        <div class="grid-2">
          <div class="form-group">
            <label>${t('role')}</label>
            <select class="select" name="role_id" required>
              <option value="">${t('select_role')}</option>
              ${state.roles.map(r => `<option value="${r.id}" ${user?.role_id === r.id ? 'selected' : ''}>${escHtml(r.name)}</option>`).join('')}
            </select>
          </div>
          <div class="form-group">
            <label>${t('branch_assignment')}</label>
            <select class="select" name="branch_id">
              <option value="">${t('all_branches')}</option>
              ${state.branches.map(b => `<option value="${b.id}" ${user?.branch_id === b.id ? 'selected' : ''}>${escHtml(b.name)}</option>`).join('')}
            </select>
          </div>
        </div>
        
        ${isEdit ? `
        <div class="form-group">
          <label>${t('status')}</label>
          <select class="select" name="status">
            <option value="active" ${user.status === 'active' ? 'selected' : ''}>${t('active')}</option>
            <option value="inactive" ${user.status === 'inactive' ? 'selected' : ''}>${t('inactive')}</option>
          </select>
        </div>
        ` : ''}
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="user-form">${isEdit ? t('save_changes') : t('add_employee')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('user-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = {
      name: fd.get('name'),
      role_id: Number(fd.get('role_id')),
      branch_id: fd.get('branch_id') ? Number(fd.get('branch_id')) : null,
    };
    if (!isEdit) {
      payload.email = fd.get('email');
      payload.password = fd.get('password');
    } else {
      payload.status = fd.get('status');
    }

    try {
      if (isEdit) {
        await api.patch(`/api/users/${user.id}`, payload);
        toast(t('employee_updated'), 'success');
      } else {
        await api.post('/api/users', payload);
        toast(t('employee_created'), 'success');
      }
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

const ALL_PERMS = [
  'products.view', 'products.create', 'products.update', 'products.delete',
  'inventory.view', 'inventory.adjust', 'inventory.transfer',
  'sales.view', 'sales.create', 'sales.cancel', 'sales.refund',
  'customers.view', 'customers.create', 'customers.update',
  'reports.view', 'reports.view_profit',
  'employees.view', 'employees.manage',
  'settings.manage'
];

function showRoleForm(root) {
  const { close } = openModal({
    title: t('create_role'),
    size: 'lg',
    body: `
      <form id="role-form" class="flex-col gap-4">
        <div class="grid-2">
          <div class="form-group">
            <label>${t('role_name')}</label>
            <input class="input" type="text" name="name" required placeholder="${t('eg_pharmacist')}">
          </div>
          <div class="form-group">
            <label>${t('description')}</label>
            <input class="input" type="text" name="description">
          </div>
        </div>
        
        <div class="form-group" style="margin-top:var(--sp-2)">
          <label>${t('permissions')}</label>
          <div style="border:1px solid var(--border);border-radius:var(--radius);padding:var(--sp-4);display:grid;grid-template-columns:1fr 1fr 1fr;gap:var(--sp-3)">
            ${ALL_PERMS.map(p => `
              <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer;font-size:var(--text-sm)">
                <input type="checkbox" name="permissions[]" value="${p}"> ${p}
              </label>
            `).join('')}
          </div>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="role-form">${t('create_role')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('role-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const perms = [];
    e.target.querySelectorAll('input[name="permissions[]"]:checked').forEach(c => perms.push(c.value));
    
    const payload = {
      name: fd.get('name'),
      description: fd.get('description'),
      permissions: perms
    };

    try {
      await api.post('/api/roles', payload);
      toast(t('role_created'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

