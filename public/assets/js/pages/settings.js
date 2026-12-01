/**
 * Settings & Configuration page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, showLoading, confirm } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  tab: 'general', // general, loyalty, discounts
  settings: null,
  loyalty: null,
  discounts: []
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('settings')}</h1>
        <p class="page-subtitle">${t('manage_store_settings')}</p>
      </div>
    </div>

    <div class="toolbar" style="border-bottom:1px solid var(--border);padding-bottom:0;margin-bottom:var(--sp-5);gap:var(--sp-4)">
      <button class="nav-link tab-link active" data-tab="general" style="width:auto;border-radius:0;border-bottom:2px solid var(--accent);padding-bottom:10px;font-weight:500;color:var(--text-primary)">
        ${t('general')}
      </button>
      <button class="nav-link tab-link" data-tab="loyalty" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('loyalty_program')}
      </button>
      <button class="nav-link tab-link" data-tab="discounts" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('discount_tiers')}
      </button>
    </div>

    <div id="settings-content" style="max-width:800px"></div>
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
  const content = root.querySelector('#settings-content');
  content.innerHTML = `<div style="padding:var(--sp-8);color:var(--text-tertiary)">${t('loading')}</div>`;

  try {
    if (state.tab === 'general') {
      const res = await api.get('/api/settings');
      state.settings = res;
      renderGeneral(content);
    } else if (state.tab === 'loyalty') {
      const res = await api.get('/api/settings/loyalty');
      state.loyalty = res;
      renderLoyalty(content);
    } else if (state.tab === 'discounts') {
      const res = await api.get('/api/settings/discounts');
      state.discounts = res || [];
      renderDiscounts(content, root);
    }
  } catch (e) {
    content.innerHTML = `<div class="alert alert-danger">${t('failed_to_load_settings')}</div>`;
    toast(t('failed_to_load_settings'), 'error');
  }
}

function renderGeneral(content) {
  const p = state.settings.pharmacy || {};
  const branches = state.settings.branches || [];

  content.innerHTML = `
    <div class="card mb-4">
      <div class="card-header"><span class="card-title">${t('pharmacy_details')}</span></div>
      <div class="card-body">
        <form id="general-form" class="flex-col gap-4">
          <div class="form-group" style="max-width:400px">
            <label>${t('pharmacy_name')}</label>
            <input class="input" type="text" name="name" value="${escHtml(p.name || '')}" required>
          </div>
          <div>
            <button class="btn btn-primary" type="submit">${t('save_changes')}</button>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span class="card-title">${t('branches')}</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>${t('name')}</th><th>${t('location')}</th><th>${t('status')}</th></tr></thead>
          <tbody>
            ${branches.length === 0 ? `<tr><td colspan="3" class="text-secondary text-sm">${t('no_branches')}</td></tr>` : ''}
            ${branches.map(b => `
              <tr>
                <td class="font-medium">${escHtml(b.name)}</td>
                <td class="text-secondary">${escHtml(b.location || '-')}</td>
                <td>${b.is_active ? `<span class="badge badge-success">${t('active')}</span>` : `<span class="badge badge-neutral">${t('inactive')}</span>`}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;

  content.querySelector('#general-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type=submit]');
    btn.disabled = true;
    try {
      await api.patch('/api/settings', { name: e.target.elements.name.value });
      toast(t('settings_updated'), 'success');
    } catch(err) {
      toast(err.message || t('failed_to_update'), 'error');
    } finally {
      btn.disabled = false;
    }
  });
}

function renderLoyalty(content) {
  const l = state.loyalty || {};

  content.innerHTML = `
    <div class="card">
      <div class="card-header"><span class="card-title">${t('loyalty_program_configuration')}</span></div>
      <div class="card-body">
        <form id="loyalty-form" class="flex-col gap-4">
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
              <input type="checkbox" name="is_active" ${l.is_active ? 'checked' : ''}>
              <strong>${t('enable_loyalty_program')}</strong>
            </label>
            <p class="text-xs text-secondary mt-1">${t('loyalty_disabled_hint')}</p>
          </div>
          
          <hr style="border:none;border-top:1px solid var(--border);margin:var(--sp-2) 0">
          
          <div class="grid-2">
            <div class="form-group">
              <label>${t('earning_rate_spending_per_point')}</label>
              <input class="input" type="number" name="spending_per_point" min="1" step="any" value="${l.spending_per_point || 100}">
            </div>
            <div class="form-group">
              <label>${t('redemption_rate_value_per_point')}</label>
              <input class="input" type="number" name="value_per_point" min="0.01" step="any" value="${l.value_per_point || 1}">
            </div>
          </div>

          <div class="grid-2">
            <div class="form-group">
              <label>${t('min_redemption_points')}</label>
              <input class="input" type="number" name="min_redemption_points" min="0" value="${l.min_redemption_points || 0}">
            </div>
            <div class="form-group">
              <label>${t('max_redemption_percentage')}</label>
              <input class="input" type="number" name="max_redemption_pct" min="0" max="100" value="${l.max_redemption_pct || 0}">
              <p class="text-xs text-secondary">${t('zero_no_limit')}</p>
            </div>
          </div>
          
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
              <input type="checkbox" name="earn_on_discounted" ${l.earn_on_discounted === false ? '' : 'checked'}>
              ${t('earn_on_discounted_items')}
            </label>
          </div>

          <div style="margin-top:var(--sp-2)">
            <button class="btn btn-primary" type="submit">${t('save_settings')}</button>
          </div>
        </form>
      </div>
    </div>
  `;

  content.querySelector('#loyalty-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type=submit]');
    btn.disabled = true;
    
    const fd = new FormData(e.target);
    const payload = {
      is_active: fd.get('is_active') === 'on',
      spending_per_point: Number(fd.get('spending_per_point')),
      value_per_point: Number(fd.get('value_per_point')),
      min_redemption_points: Number(fd.get('min_redemption_points')),
      max_redemption_pct: Number(fd.get('max_redemption_pct')),
      earn_on_discounted: fd.get('earn_on_discounted') === 'on'
    };

    try {
      await api.patch('/api/settings/loyalty', payload);
      toast(t('loyalty_settings_updated'), 'success');
    } catch(err) {
      toast(err.message || t('failed_to_update'), 'error');
    } finally {
      btn.disabled = false;
    }
  });
}

function renderDiscounts(content, root) {
  content.innerHTML = `
    <div class="card">
      <div class="card-header">
        <span class="card-title">${t('customer_discount_tiers')}</span>
        <button class="btn btn-secondary btn-sm" id="add-tier-btn" style="margin-left:auto">
          ${iconHtml('plus', 14)} ${t('add_tier')}
        </button>
      </div>
      <div class="card-body">
        <p class="text-sm text-secondary mb-4">${t('automatic_discount_description')}</p>
        <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
          <table style="margin:0">
            <thead style="background:var(--gray-50)">
              <tr>
                <th>${t('tier_name')}</th>
                <th>${t('min_spending_sar')}</th>
                <th>${t('evaluation_period')}</th>
                <th>${t('discount_percentage_symbol')}</th>
                <th style="width:40px"></th>
              </tr>
            </thead>
            <tbody>
              ${state.discounts.length === 0 ? `<tr><td colspan="5" class="text-secondary text-sm text-center py-4">${t('no_discount_tiers_configured')}</td></tr>` : ''}
              ${state.discounts.map(d => `
                <tr>
                  <td class="font-medium">${escHtml(d.name)}</td>
                  <td>${fmt.number(d.min_spending)}</td>
                  <td class="text-secondary text-sm">${d.period_type === 'lifetime' ? t('lifetime') : d.period_type === 'rolling_days' ? t('past_days').replace('{0}', d.period_days) : t(d.period_type)}</td>
                  <td><span class="badge badge-accent">${d.discount_percentage}%</span></td>
                  <td>
                    <button class="btn btn-ghost btn-icon btn-sm del-btn" data-id="${d.id}" aria-label="${t('delete')}">
                      ${iconHtml('trash-2', 14)}
                    </button>
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  content.querySelector('#add-tier-btn').addEventListener('click', () => showAddTierForm(root));

  content.querySelectorAll('.del-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
      if(await confirm({title:t('delete_tier'), message:t('delete_tier_confirm'), danger:true})) {
        try {
          await api.delete(`/api/settings/discounts/${btn.dataset.id}`);
          toast(t('tier_deleted'), 'success');
          load(root);
        } catch(e) {
          toast(e.message || t('failed_to_delete_tier'), 'error');
        }
      }
    });
  });
}

function showAddTierForm(root) {
  const { close } = openModal({
    title: t('add_discount_tier'),
    body: `
      <form id="tier-form" class="flex-col gap-4">
        <div class="grid-2">
          <div class="form-group">
            <label>${t('tier_name')}</label>
            <input class="input" type="text" name="name" placeholder="${t('eg_vip_gold')}" required>
          </div>
          <div class="form-group">
            <label>${t('discount_percentage')}</label>
            <input class="input" type="number" name="discount_percentage" min="1" max="100" step="any" required>
          </div>
        </div>
        
        <div class="form-group">
          <label>${t('min_spending_sar')}</label>
          <input class="input" type="number" name="min_spending" min="0" required>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label>${t('period_type')}</label>
            <select class="select" name="period_type" id="period-type" required>
              <option value="lifetime">${t('lifetime_all_time')}</option>
              <option value="monthly">${t('current_month')}</option>
              <option value="yearly">${t('current_year')}</option>
              <option value="rolling_days">${t('rolling_days')}</option>
            </select>
          </div>
          <div class="form-group" id="period-days-group" style="display:none">
            <label>${t('number_of_days')}</label>
            <input class="input" type="number" name="period_days" min="1">
          </div>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="t-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="t-save" form="tier-form">${t('save_tier')}</button>
    `
  });

  document.getElementById('t-cancel').addEventListener('click', close);
  
  const pType = document.getElementById('period-type');
  const pDays = document.getElementById('period-days-group');
  pType.addEventListener('change', () => {
    pDays.style.display = pType.value === 'rolling_days' ? 'flex' : 'none';
  });

  document.getElementById('tier-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('t-save');
    btn.disabled = true;
    
    const fd = new FormData(e.target);
    const payload = {
      name: fd.get('name'),
      discount_percentage: Number(fd.get('discount_percentage')),
      min_spending: Number(fd.get('min_spending')),
      period_type: fd.get('period_type'),
      period_days: fd.get('period_days') ? Number(fd.get('period_days')) : null
    };

    try {
      await api.post('/api/settings/discounts', payload);
      toast(t('tier_created'), 'success');
      close();
      load(root);
    } catch(err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

