/**
 * Customers & Loyalty management page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, confirm, renderPagination, showLoading, showEmptyState } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  page: 1,
  q: '',
  data: [],
  total: 0,
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('customers')}</h1>
        <p class="page-subtitle">${t('manage_customers')}</p>
      </div>
      <button class="btn btn-primary" id="add-customer-btn">
        ${iconHtml('plus', 16)} ${t('add_customer')}
      </button>
    </div>

    <div class="toolbar">
      <div class="input-group toolbar-search">
        <span class="input-group-icon">${iconHtml('search', 16)}</span>
        <input class="input" type="search" id="search-input" placeholder="${escHtml(t('search_customers'))}" value="${escHtml(state.q)}">
      </div>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('name')}</th>
              <th>${t('phone')}</th>
              <th>${t('tier')}</th>
              <th>${t('loyalty_points')}</th>
              <th>${t('total_spending')}</th>
              <th style="width:80px"></th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
      <div class="pagination" id="pagination"></div>
    </div>
  `;

  const searchInput = root.querySelector('#search-input');
  let searchDebounce;
  searchInput.addEventListener('input', e => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
      state.q = e.target.value;
      state.page = 1;
      load(root);
    }, 300);
  });

  root.querySelector('#add-customer-btn').addEventListener('click', () => showCustomerForm(root));

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 6);

  try {
    const res = await api.get(`/api/customers?page=${state.page}&q=${encodeURIComponent(state.q)}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: t('no_customers_found'),
        message: state.q ? t('try_adjusting_search') : t('add_customer_to_start'),
        colspan: 6
      });
    } else {
      tbody.innerHTML = state.data.map((c, i) => `
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:12px">
              <img src="https://api.dicebear.com/7.x/adventurer-neutral/svg?seed=${encodeURIComponent(c.name)}&backgroundColor=b6e3f4,c0aede,d1d4f9,ffd5dc,ffdfbf" style="width:32px;height:32px;border-radius:50%;background:#eee" alt="Avatar">
              <div class="font-medium">${escHtml(c.name)}</div>
            </div>
          </td>
          <td>${escHtml(c.phone)}</td>
          <td>${c.current_tier ? `<span class="badge badge-accent">${escHtml(c.current_tier)}</span>` : `<span class="text-secondary text-xs">${t('standard_tier')}</span>`}</td>
          <td>${fmt.number(c.loyalty_points)}</td>
          <td>${fmt.currency(c.total_spending)}</td>
          <td>
            <div style="display:flex;gap:4px">
              <button class="btn btn-ghost btn-icon btn-sm view-btn" data-idx="${i}" aria-label="${t('view_ledger')}">
                ${iconHtml('file-text', 14)}
              </button>
              <button class="btn btn-ghost btn-icon btn-sm edit-btn" data-idx="${i}" aria-label="${t('edit')}">
                ${iconHtml('edit-2', 14)}
              </button>
            </div>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', () => showCustomerForm(root, state.data[btn.dataset.idx]));
      });

      tbody.querySelectorAll('.view-btn').forEach(btn => {
        btn.addEventListener('click', () => showCustomerLedger(state.data[btn.dataset.idx]));
      });
    }

    renderPagination(root.querySelector('#pagination'), { page: state.page, pages, total: state.total }, p => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">${t('failed_load_customers')}</td></tr>`;
    toast(t('failed_load_customers'), 'error');
  }
}

function showCustomerForm(root, customer = null) {
  const isEdit = !!customer;

  const { close } = openModal({
    title: isEdit ? t('edit_customer') : t('add_customer'),
    body: `
      <form id="customer-form" class="flex-col gap-4">
        <div class="form-group">
          <label>${t('name')}</label>
          <input class="input" type="text" name="name" required value="${escHtml(customer?.name || '')}">
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label>${t('phone')}</label>
            <input class="input" type="text" name="phone" required value="${escHtml(customer?.phone || '')}">
          </div>
          <div class="form-group">
            <label>${t('email')}</label>
            <input class="input" type="email" name="email" value="${escHtml(customer?.email || '')}">
          </div>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="customer-form">${t('save_customer')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('customer-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = Object.fromEntries(fd.entries());

    try {
      if (isEdit) {
        await api.patch(`/api/customers/${customer.id}`, payload);
        toast(t('customer_updated'), 'success');
      } else {
        await api.post('/api/customers', payload);
        toast(t('customer_created'), 'success');
      }
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

async function showCustomerLedger(customer) {
  const { close, backdrop } = openModal({
    title: `${customer.name} — ${t('loyalty_and_ledger')}`,
    size: 'lg',
    body: `<div id="ledger-content" style="min-height:200px">
      <div style="padding:var(--sp-8);text-align:center;color:var(--text-tertiary)">${t('loading')}</div>
    </div>`,
  });

  try {
    const data = await api.get(`/api/customers/${customer.id}`);
    const ledger = data.spending_ledger || [];
    const loyalty = data.loyalty_ledger || [];

    let html = `
      <div class="grid-2" style="margin-bottom:var(--sp-5)">
        <div class="stat-card">
          <div class="stat-label">${t('total_spending')}</div>
          <div class="stat-value">${fmt.currency(customer.total_spending)}</div>
          <div class="stat-sub">${t('tier')}: ${escHtml(customer.current_tier || t('standard_tier'))}</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">${t('loyalty_points')}</div>
          <div class="stat-value">${fmt.number(customer.loyalty_points)}</div>
        </div>
      </div>
    `;

    html += `<div style="display:flex;gap:var(--sp-6)">`;

    // Sales ledger
    html += `<div style="flex:1">
      <div class="font-medium mb-2">${t('recent_purchases')}</div>
      <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
        <table style="margin:0">
          <thead style="background:var(--gray-50)">
            <tr>
              <th>${t('invoice')}</th>
              <th style="text-align:right">${t('total')}</th>
              <th style="text-align:right">${t('date')}</th>
            </tr>
          </thead>
          <tbody>
            ${ledger.length === 0 ? `<tr><td colspan="3" class="text-secondary text-sm text-center py-4">${t('no_purchases_yet')}</td></tr>` : ''}
            ${ledger.map(l => `
              <tr>
                <td><span class="text-xs" style="font-family:monospace">${escHtml(l.invoice_number)}</span></td>
                <td style="text-align:right">${fmt.currency(l.total)}</td>
                <td style="text-align:right" class="text-xs text-secondary">${fmt.date(l.created_at)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>`;

    // Loyalty ledger
    html += `<div style="flex:1">
      <div class="font-medium mb-2">${t('loyalty_history')}</div>
      <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
        <table style="margin:0">
          <thead style="background:var(--gray-50)">
            <tr>
              <th>${t('type')}</th>
              <th style="text-align:right">${t('points')}</th>
              <th style="text-align:right">${t('date')}</th>
            </tr>
          </thead>
          <tbody>
            ${loyalty.length === 0 ? `<tr><td colspan="3" class="text-secondary text-sm text-center py-4">${t('no_points_history')}</td></tr>` : ''}
            ${loyalty.map(l => `
              <tr>
                <td>${l.type === 'earned' ? `<span class="text-success text-xs">${t('earned')}</span>` : `<span class="text-danger text-xs">${t('redeemed')}</span>`}</td>
                <td style="text-align:right" class="font-medium">${l.type === 'earned' ? '+' : '-'}${fmt.number(l.points)}</td>
                <td style="text-align:right" class="text-xs text-secondary">${fmt.date(l.created_at)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>`;

    html += `</div>`;

    backdrop.querySelector('#ledger-content').innerHTML = html;
  } catch (e) {
    backdrop.querySelector('#ledger-content').innerHTML = `<div class="alert alert-danger">${t('failed_load_details')}</div>`;
  }
}

