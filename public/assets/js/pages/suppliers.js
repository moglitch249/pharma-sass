/**
 * Suppliers & Purchase Orders page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, confirm, renderPagination, showLoading, showEmptyState, badge } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  tab: 'suppliers', // 'suppliers' | 'orders'
  page: 1,
  data: [],
  total: 0,
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('suppliers')}</h1>
        <p class="page-subtitle">${t('manage_suppliers')}</p>
      </div>
      <div style="display:flex;gap:8px" id="header-actions">
        <!-- Buttons injected based on tab -->
      </div>
    </div>

    <div class="toolbar" style="border-bottom:1px solid var(--border);padding-bottom:0;margin-bottom:var(--sp-5);gap:var(--sp-4)">
      <button class="nav-link tab-link active" data-tab="suppliers" style="width:auto;border-radius:0;border-bottom:2px solid var(--accent);padding-bottom:10px;font-weight:500;color:var(--text-primary)">
        ${t('suppliers')}
      </button>
      <button class="nav-link tab-link" data-tab="orders" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('purchase_orders')}
      </button>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table id="main-table">
          <!-- Content injected here -->
        </table>
      </div>
      <div class="pagination" id="pagination"></div>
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
      state.page = 1;
      load(root);
    });
  });

  load(root);
}

async function load(root) {
  const table = root.querySelector('#main-table');
  const actions = root.querySelector('#header-actions');
  
  if (state.tab === 'suppliers') {
    actions.innerHTML = `
      <button class="btn btn-primary" id="add-supplier-btn">
        ${iconHtml('plus', 16)} ${t('add_supplier')}
      </button>
    `;
    actions.querySelector('#add-supplier-btn').addEventListener('click', () => showSupplierForm(root));
    
    table.innerHTML = `
      <thead>
        <tr>
          <th>${t('supplier')}</th>
          <th>${t('contact')}</th>
          <th style="text-align:right">${t('total_purchases')}</th>
          <th style="text-align:right">${t('balance_due')}</th>
          <th style="width:80px"></th>
        </tr>
      </thead>
      <tbody id="table-body"></tbody>
    `;
  } else {
    actions.innerHTML = `
      <button class="btn btn-primary" id="add-po-btn">
        ${iconHtml('file-plus', 16)} ${t('create_po')}
      </button>
    `;
    actions.querySelector('#add-po-btn').addEventListener('click', () => showPOForm(root));
    
    table.innerHTML = `
      <thead>
        <tr>
          <th>${t('po_number')}</th>
          <th>${t('supplier')}</th>
          <th>${t('total')}</th>
          <th>${t('status')}</th>
          <th>${t('date')}</th>
          <th style="width:40px"></th>
        </tr>
      </thead>
      <tbody id="table-body"></tbody>
    `;
  }

  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    const endpoint = state.tab === 'suppliers' ? '/api/suppliers' : '/api/purchase-orders';
    const res = await api.get(`${endpoint}?page=${state.page}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: state.tab === 'suppliers' ? t('no_suppliers') : t('no_purchase_orders'),
        message: t('get_started_adding_records'),
        colspan: 6
      });
    } else {
      if (state.tab === 'suppliers') {
        tbody.innerHTML = state.data.map((s, i) => `
          <tr>
            <td><div class="font-medium">${escHtml(s.name)}</div></td>
            <td>
              <div class="text-sm">${escHtml(s.contact_name || '-')}</div>
              <div class="text-xs text-secondary">${escHtml(s.phone || '')}</div>
            </td>
            <td style="text-align:right">${fmt.currency(s.total_purchases)}</td>
            <td style="text-align:right">
              ${s.balance_due > 0 ? `<span class="text-danger font-medium">${fmt.currency(s.balance_due)}</span>` : `<span class="text-secondary">${fmt.currency(0)}</span>`}
            </td>
            <td>
              <button class="btn btn-ghost btn-icon btn-sm view-btn" data-idx="${i}" aria-label="View ledger">
                ${iconHtml('file-text', 14)}
              </button>
            </td>
          </tr>
        `).join('');
        
        tbody.querySelectorAll('.view-btn').forEach(btn => {
          btn.addEventListener('click', () => showSupplierLedger(root, state.data[btn.dataset.idx]));
        });
      } else {
        tbody.innerHTML = state.data.map((o, i) => `
          <tr>
            <td><span class="text-xs font-medium" style="font-family:monospace">${escHtml(o.po_number)}</span></td>
            <td>${escHtml(o.supplier_name)}</td>
            <td class="font-medium">${fmt.currency(o.total_amount)}</td>
            <td>${badge(o.status)}</td>
            <td class="text-xs text-secondary">${fmt.date(o.created_at)}</td>
            <td>
              ${o.status === 'pending' ? `
                <button class="btn btn-ghost btn-icon btn-sm receive-btn" data-idx="${i}" aria-label="Receive stock">
                  ${iconHtml('download', 14)}
                </button>
              ` : ''}
            </td>
          </tr>
        `).join('');
        
        tbody.querySelectorAll('.receive-btn').forEach(btn => {
          btn.addEventListener('click', () => receivePO(root, state.data[btn.dataset.idx]));
        });
      }
    }

    renderPagination(root.querySelector('#pagination'), { page: state.page, pages, total: state.total }, p => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Failed to load data.</td></tr>`;
    toast('Failed to load data.', 'error');
  }
}

function showSupplierForm(root) {
  const { close } = openModal({
    title: t('add_supplier'),
    body: `
      <form id="supplier-form" class="flex-col gap-4">
        <div class="form-group">
          <label>${t('company_name')}</label>
          <input class="input" type="text" name="name" required>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label>${t('contact_person')}</label>
            <input class="input" type="text" name="contact_name">
          </div>
          <div class="form-group">
            <label>${t('phone')}</label>
            <input class="input" type="text" name="phone">
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label>${t('email')}</label>
            <input class="input" type="email" name="email">
          </div>
          <div class="form-group">
            <label>${t('tax_id')}</label>
            <input class="input" type="text" name="tax_id">
          </div>
        </div>
        <div class="form-group">
          <label>${t('address')}</label>
          <textarea class="input" name="address" rows="2"></textarea>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="supplier-form">${t('save_supplier')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('supplier-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = Object.fromEntries(fd.entries());

    try {
      await api.post('/api/suppliers', payload);
      toast(t('supplier_created'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

async function showSupplierLedger(root, supplier) {
  const { close, backdrop } = openModal({
    title: `${supplier.name} — ${t('ledger_and_payments')}`,
    size: 'lg',
    body: `<div id="ledger-content" style="min-height:200px">
      <div style="padding:var(--sp-8);text-align:center;color:var(--text-tertiary)">${t('loading')}</div>
    </div>`,
  });

  const loadLedger = async () => {
    try {
      const data = await api.get(`/api/suppliers/${supplier.id}`);
      const ledger = data.ledger || [];
      
      let html = `
        <div class="grid-2" style="margin-bottom:var(--sp-5)">
          <div class="stat-card">
            <div class="stat-label">${t('total_purchases')}</div>
            <div class="stat-value">${fmt.currency(supplier.total_purchases)}</div>
          </div>
          <div class="stat-card" style="display:flex;flex-direction:column;justify-content:center">
            <div style="display:flex;justify-content:space-between;align-items:center">
              <div>
                <div class="stat-label">${t('balance_due')}</div>
                <div class="stat-value ${supplier.balance_due > 0 ? 'text-danger' : ''}">${fmt.currency(supplier.balance_due)}</div>
              </div>
              ${supplier.balance_due > 0 ? `<button class="btn btn-primary btn-sm" id="pay-btn">${t('make_payment')}</button>` : ''}
            </div>
          </div>
        </div>
      `;

      html += `
        <div class="font-medium mb-2">${t('transaction_history')}</div>
        <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
          <table style="margin:0">
            <thead style="background:var(--gray-50)">
              <tr>
                <th>${t('type')}</th>
                <th>${t('reference')}</th>
                <th style="text-align:right">${t('amount')}</th>
                <th style="text-align:right">${t('balance')}</th>
                <th style="text-align:right">${t('date')}</th>
              </tr>
            </thead>
            <tbody>
              ${ledger.length === 0 ? `<tr><td colspan="5" class="text-secondary text-sm text-center py-4">${t('no_transactions')}</td></tr>` : ''}
              ${ledger.map(l => {
                let color = l.type === 'purchase' ? 'var(--danger)' : 'var(--success)';
                let prefix = l.type === 'purchase' ? '+' : '-';
                return `
                <tr>
                  <td>
                    ${l.type === 'purchase' ? `<span class="badge badge-warning">${t('po_badge')}</span>` : `<span class="badge badge-success">${t('payment_badge')}</span>`}
                  </td>
                  <td class="text-xs" style="font-family:monospace">${escHtml(l.reference_id || '-')}</td>
                  <td style="text-align:right;color:${color}">${prefix}${fmt.currency(l.amount)}</td>
                  <td style="text-align:right">${fmt.currency(l.balance_after)}</td>
                  <td style="text-align:right" class="text-xs text-secondary">${fmt.date(l.created_at)}</td>
                </tr>
              `}).join('')}
            </tbody>
          </table>
        </div>
      `;

      backdrop.querySelector('#ledger-content').innerHTML = html;
      
      backdrop.querySelector('#pay-btn')?.addEventListener('click', () => {
        close();
        showPaymentForm(root, supplier);
      });
      
    } catch (e) {
      backdrop.querySelector('#ledger-content').innerHTML = `<div class="alert alert-danger">${t('failed_load_details')}</div>`;
    }
  };
  
  loadLedger();
}

function showPaymentForm(root, supplier) {
  const { close } = openModal({
    title: `${t('payment_to')} ${supplier.name}`,
    body: `
      <form id="payment-form" class="flex-col gap-4">
        <div class="alert alert-info mb-2">
          ${t('current_balance_due')} <strong>${fmt.currency(supplier.balance_due)}</strong>
        </div>
        <div class="form-group">
          <label>${t('amount_sar')}</label>
          <input class="input" type="number" name="amount" step="0.01" min="0.01" max="${supplier.balance_due}" value="${supplier.balance_due}" required>
        </div>
        <div class="form-group">
          <label>${t('payment_method')}</label>
          <select class="select" name="method" required>
            <option value="bank_transfer">${t('bank_transfer')}</option>
            <option value="cash">${t('cash')}</option>
            <option value="cheque">${t('cheque')}</option>
          </select>
        </div>
        <div class="form-group">
          <label>${t('notes_reference')}</label>
          <input class="input" type="text" name="notes">
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="p-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="p-save" form="payment-form">${t('submit_payment')}</button>
    `
  });

  document.getElementById('p-cancel').addEventListener('click', close);
  document.getElementById('payment-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('p-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = {
      amount: Number(fd.get('amount')),
      method: fd.get('method'),
      notes: fd.get('notes')
    };

    try {
      await api.post(`/api/suppliers/${supplier.id}/pay`, payload);
      toast(t('payment_recorded_successfully'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('payment_failed'), 'error');
      btn.disabled = false;
    }
  });
}

function showPOForm(root) {
  // Skeleton. Complex form would fetch suppliers and products first.
  toast(t('create_po_placeholder'), 'info');
}

function receivePO(root, po) {
  // Skeleton. Would show quantities to receive per item.
  toast(t('receive_po_placeholder').replace('{0}', po.po_number), 'info');
}

