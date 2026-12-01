/**
 * Super Admin Subscription Plans
 */
import { api } from '../api.js?v=38';
import { fmt, escHtml, iconHtml, toast, openModal, showLoading } from '../../ui.js?v=38';

let state = {
  plans: []
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">Pricing Plans</h1>
        <p class="page-subtitle">Configure SaaS subscription tiers.</p>
      </div>
      <button class="btn btn-primary" id="add-plan-btn">
        ${iconHtml('plus', 16)} Add Plan
      </button>
    </div>
    
    <div class="grid-3" id="plans-grid"></div>
  `;

  root.querySelector('#add-plan-btn').addEventListener('click', () => showForm(root));
  load(root);
}

async function load(root) {
  const grid = root.querySelector('#plans-grid');
  showLoading(grid, 1);

  try {
    const res = await api.get('/super-admin/api/plans');
    state.plans = res.data || res || [];

    grid.innerHTML = state.plans.map((p, i) => `
      <div class="card" style="border: ${p.is_active ? '1px solid var(--border)' : '1px dashed var(--text-tertiary)'};opacity:${p.is_active ? '1' : '0.6'}">
        <div class="card-body">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:var(--sp-4)">
            <div>
              <div class="font-medium" style="font-size:var(--text-lg)">${escHtml(p.name)}</div>
              <div class="text-xs text-secondary mt-1">${p.max_branches} Branches allowed</div>
            </div>
            <button class="btn btn-ghost btn-icon btn-sm edit-btn" data-idx="${i}">
              ${iconHtml('edit-2', 14)}
            </button>
          </div>
          <div style="font-size:32px;font-weight:600;margin-bottom:var(--sp-4)">
            ${fmt.currency(p.price_monthly)}<span class="text-sm text-secondary font-normal">/mo</span>
          </div>
          <div style="font-size:var(--text-sm);color:var(--text-secondary);margin-bottom:var(--sp-4)">
            Yearly: ${fmt.currency(p.price_yearly)}/yr
          </div>
          <div class="text-xs ${p.is_active ? 'text-success' : 'text-danger'}">
            ${p.is_active ? 'Active (Available for subscription)' : 'Inactive (Archived)'}
          </div>
        </div>
      </div>
    `).join('');

    grid.querySelectorAll('.edit-btn').forEach(btn => {
      btn.addEventListener('click', () => showForm(root, state.plans[btn.dataset.idx]));
    });
  } catch (e) {
    grid.innerHTML = `<div class="alert alert-danger" style="grid-column:1/-1">Failed to load plans.</div>`;
  }
}

function showForm(root, plan = null) {
  const isEdit = !!plan;

  const { close } = openModal({
    title: isEdit ? 'Edit Plan' : 'Create Plan',
    body: `
      <form id="plan-form" class="flex-col gap-4">
        <div class="form-group">
          <label>Plan Name</label>
          <input class="input" type="text" name="name" required value="${escHtml(plan?.name || '')}">
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label>Monthly Price (SAR)</label>
            <input class="input" type="number" name="price_monthly" min="0" step="any" required value="${plan?.price_monthly || 0}">
          </div>
          <div class="form-group">
            <label>Yearly Price (SAR)</label>
            <input class="input" type="number" name="price_yearly" min="0" step="any" required value="${plan?.price_yearly || 0}">
          </div>
        </div>
        <div class="form-group">
          <label>Max Branches Allowed</label>
          <input class="input" type="number" name="max_branches" min="1" required value="${plan?.max_branches || 1}">
        </div>
        <div class="form-group flex-col justify-between" style="padding-top:12px">
          <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
            <input type="checkbox" name="is_active" ${!isEdit || plan?.is_active ? 'checked' : ''}>
            Active (Available to customers)
          </label>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">Cancel</button>
      <button class="btn btn-primary" id="form-save" form="plan-form">Save plan</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('plan-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = {
      name: fd.get('name'),
      price_monthly: Number(fd.get('price_monthly')),
      price_yearly: Number(fd.get('price_yearly')),
      max_branches: Number(fd.get('max_branches')),
      is_active: fd.get('is_active') === 'on'
    };

    try {
      if (isEdit) {
        await api.patch(`/super-admin/api/plans/${plan.id}`, payload);
      } else {
        await api.post('/super-admin/api/plans', payload);
      }
      toast('Plan saved.', 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || 'Failed to save.', 'error');
      btn.disabled = false;
    }
  });
}



