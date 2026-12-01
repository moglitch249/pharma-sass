/**
 * Super Admin Pharmacies List
 */
import { api } from '../api.js?v=38';
import { fmt, escHtml, iconHtml, badge, toast, openModal, showLoading, showEmptyState, confirm } from '../../ui.js?v=38';

let state = {
  data: []
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header" style="display:flex;justify-content:space-between;align-items:center">
      <div>
        <h1 class="page-title">Tenant Pharmacies</h1>
        <p class="page-subtitle">Manage registered pharmacies and their access.</p>
      </div>
      <button class="btn btn-primary" id="add-tenant-btn">
        ${iconHtml('plus', 16)} Add Tenant
      </button>
    </div>
    
    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Pharmacy Name</th>
              <th>Owner Email</th>
              <th>Subscription Plan</th>
              <th>Status</th>
              <th>Created At</th>
              <th style="width:40px"></th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
    </div>
  `;

  root.querySelector('#add-tenant-btn').addEventListener('click', () => showCreateForm(root));
  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 6);

  try {
    const res = await api.get('/super-admin/api/pharmacies');
    state.data = res.data || res || [];

    if (state.data.length === 0) {
      showEmptyState(tbody, { title: 'No pharmacies', message: 'No tenants registered yet.', colspan: 6 });
      return;
    }

    tbody.innerHTML = state.data.map((p, i) => `
      <tr>
        <td class="font-medium">${escHtml(p.name)}</td>
        <td class="text-secondary">${escHtml(p.owner_email || '-')}</td>
        <td><span class="badge badge-accent">${escHtml(p.plan_name || 'None')}</span></td>
        <td>${p.status === 'active' ? badge('active') : badge('suspended')}</td>
        <td class="text-secondary text-xs">${fmt.date(p.created_at)}</td>
        <td>
          <button class="btn btn-ghost btn-icon btn-sm view-btn" data-idx="${i}" aria-label="View">
            ${iconHtml('eye', 14)}
          </button>
        </td>
      </tr>
    `).join('');

    tbody.querySelectorAll('.view-btn').forEach(btn => {
      btn.addEventListener('click', () => showDetails(root, state.data[btn.dataset.idx]));
    });
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Failed to load pharmacies.</td></tr>`;
    toast('Error loading pharmacies.', 'error');
  }
}

async function showDetails(root, pharmacy) {
  const { close, backdrop } = openModal({
    title: `${pharmacy.name} Details`,
    body: `<div id="details-content" style="min-height:200px">
      <div style="padding:var(--sp-8);text-align:center;color:var(--text-tertiary)">Loading...</div>
    </div>`,
    footer: `
      <button class="btn btn-secondary" id="d-close">Close</button>
      <div style="display:flex;gap:var(--sp-2)">
        <button class="btn btn-primary" id="edit-pharmacy-btn" style="display:none">Edit Pharmacy</button>
        <button class="btn ${pharmacy.status === 'active' ? 'btn-danger' : 'btn-primary'}" id="toggle-status">
          ${pharmacy.status === 'active' ? 'Suspend Account' : 'Activate Account'}
        </button>
      </div>
    `
  });

  backdrop.querySelector('#d-close').addEventListener('click', close);
  
  const toggleBtn = backdrop.querySelector('#toggle-status');
  toggleBtn.addEventListener('click', async () => {
    const action = pharmacy.status === 'active' ? 'suspend' : 'activate';
    if(await confirm({title: 'Confirm', message: `Are you sure you want to ${action} this pharmacy?`, danger: action==='suspend'})){
      try {
        await api.patch(`/super-admin/api/pharmacies/${pharmacy.id}`, { status: action === 'suspend' ? 'suspended' : 'active' });
        toast(`Pharmacy ${action}d.`, 'success');
        close();
        load(root);
      } catch(e) {
        toast('Failed to change status.', 'error');
      }
    }
  });

  try {
    const p = await api.get(`/super-admin/api/pharmacies/${pharmacy.id}`);
    
    const editBtn = backdrop.querySelector('#edit-pharmacy-btn');
    editBtn.style.display = 'block';
    editBtn.addEventListener('click', () => {
      close();
      showEditForm(root, p);
    });
    backdrop.querySelector('#details-content').innerHTML = `
      <div class="grid-2">
        <div>
          <div class="text-xs text-secondary">Owner</div>
          <div class="font-medium mb-4">
            ${escHtml(p.owner_name)} (${escHtml(p.owner_email)})
            <br>
            <button class="btn btn-ghost btn-sm text-primary" id="reset-owner-btn" style="padding:4px 8px;margin-top:4px">Reset Password</button>
          </div>
          <div class="text-xs text-secondary">Total Branches</div>
          <div class="font-medium mb-4">${p.branches_count}</div>
        </div>
        <div>
          <div class="text-xs text-secondary">Current Plan</div>
          <div class="font-medium mb-4">${escHtml(p.subscription?.plan_name || 'None')}</div>
          <div class="text-xs text-secondary">Next Billing</div>
          <div class="font-medium mb-4">${p.subscription?.end_date ? fmt.date(p.subscription.end_date) : '-'}</div>
        </div>
      </div>
    `;

    backdrop.querySelector('#reset-owner-btn').addEventListener('click', async () => {
      const newPassword = window.prompt("Enter new password for the owner (min 6 chars):");
      if (!newPassword) return;
      if (newPassword.length < 6) {
        toast('Password must be at least 6 characters.', 'error');
        return;
      }
      try {
        await api.post(`/super-admin/api/pharmacies/${pharmacy.id}/reset-owner`, { password: newPassword });
        toast('Owner password reset successfully.', 'success');
      } catch(e) {
        toast(e.message || 'Failed to reset password.', 'error');
      }
    });

  } catch(e) {
    backdrop.querySelector('#details-content').innerHTML = `<div class="alert alert-danger">Failed to load details.</div>`;
  }
}

async function showCreateForm(root) {
  let plans = [];
  try {
    const res = await api.get('/super-admin/api/plans');
    plans = res.data || res || [];
  } catch(e) {}
  
  const planOptions = plans.map(p => `<option value="${p.id}">${escHtml(p.name)} - ${p.price_monthly}/mo</option>`).join('');

  const { close, backdrop } = openModal({
    title: 'Add New Tenant',
    body: `
      <form id="tenant-form" class="flex-col gap-4">
        <div class="form-group">
          <label>Pharmacy Name</label>
          <input class="input" type="text" name="name" required placeholder="e.g. Al-Noor Pharmacy">
        </div>
        <div class="form-group">
          <label>Subscription Plan</label>
          <select class="input" name="plan_id" required>
            <option value="" disabled selected>Select a plan...</option>
            ${planOptions}
          </select>
        </div>
        <div class="form-group">
          <label>Owner Name</label>
          <input class="input" type="text" name="owner_name" required placeholder="e.g. Ahmed Ali">
        </div>
        <div class="form-group">
          <label>Owner Email</label>
          <input class="input" type="email" name="owner_email" required placeholder="ahmed@example.com">
        </div>
        <div class="form-group">
          <label>Owner Password (Temporary)</label>
          <input class="input" type="password" name="owner_password" required minlength="6" placeholder="At least 6 characters">
          <div class="text-xs text-secondary mt-1">The owner can change this after logging in.</div>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="tf-cancel">Cancel</button>
      <button class="btn btn-primary" id="tf-save" form="tenant-form">Create Tenant</button>
    `
  });

  backdrop.querySelector('#tf-cancel').addEventListener('click', close);
  backdrop.querySelector('#tenant-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = backdrop.querySelector('#tf-save');
    btn.disabled = true;
    
    const fd = new FormData(e.target);
    const payload = Object.fromEntries(fd.entries());
    
    try {
      await api.post('/super-admin/api/pharmacies', payload);
      toast('Tenant created successfully.', 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || 'Failed to create tenant.', 'error');
      btn.disabled = false;
    }
  });
}

async function showEditForm(root, pharmacy) {
  const { close, backdrop } = openModal({
    title: 'Edit Pharmacy',
    body: `
      <form id="edit-tenant-form" class="flex-col gap-4">
        <div class="form-group">
          <label>Pharmacy Name</label>
          <input class="input" type="text" name="name" value="${escHtml(pharmacy.name)}" required>
        </div>
        <div class="form-group">
          <label>Status</label>
          <select class="input" name="status" required>
            <option value="active" ${pharmacy.status === 'active' ? 'selected' : ''}>Active</option>
            <option value="suspended" ${pharmacy.status === 'suspended' ? 'selected' : ''}>Suspended</option>
            <option value="closed" ${pharmacy.status === 'closed' ? 'selected' : ''}>Closed</option>
          </select>
        </div>
        <div class="form-group">
          <label>Owner Name</label>
          <input class="input" type="text" name="owner_name" value="${escHtml(pharmacy.owner_name || '')}" required>
        </div>
        <div class="form-group">
          <label>Owner Email</label>
          <input class="input" type="email" name="owner_email" value="${escHtml(pharmacy.owner_email || '')}" required>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="ef-cancel">Cancel</button>
      <button class="btn btn-primary" id="ef-save" form="edit-tenant-form">Save Changes</button>
    `
  });

  backdrop.querySelector('#ef-cancel').addEventListener('click', close);
  backdrop.querySelector('#edit-tenant-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = backdrop.querySelector('#ef-save');
    btn.disabled = true;
    
    const fd = new FormData(e.target);
    const payload = Object.fromEntries(fd.entries());
    
    try {
      await api.patch(`/super-admin/api/pharmacies/${pharmacy.id}`, payload);
      toast('Pharmacy updated successfully.', 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || 'Failed to update pharmacy.', 'error');
      btn.disabled = false;
    }
  });
}
