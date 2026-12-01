/**
 * Expenses page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, renderPagination, showLoading, showEmptyState } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  page: 1,
  category: '',
  from: '',
  to: '',
  data: [],
  total: 0,
  total_amount: 0,
  branches: [],
};

const CATEGORIES = [
  'Rent', 'Utilities', 'Salaries', 'Marketing', 'Maintenance', 'Office Supplies', 'Other'
];

export async function render(root) {
  try {
    const res = await api.get('/api/settings');
    state.branches = res.branches || [];
  } catch(e) {}

  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('expenses')}</h1>
        <p class="page-subtitle">${t('track_expenses')}</p>
      </div>
      <button class="btn btn-primary" id="add-expense-btn">
        ${iconHtml('plus', 16)} ${t('record_expense')}
      </button>
    </div>

    <div class="toolbar">
      <select class="select" id="cat-filter" style="width:160px">
        <option value="">${t('all_categories')}</option>
        ${CATEGORIES.map(c => `<option value="${c}">${t(c) || c}</option>`).join('')}
      </select>
      <input type="date" class="input" id="from-filter" style="width:140px">
      <span class="text-secondary text-sm">${t('to')}</span>
      <input type="date" class="input" id="to-filter" style="width:140px">
      
      <div style="margin-left:auto;text-align:right">
        <div class="text-xs text-secondary">${t('total_period')}</div>
        <div class="font-medium" style="font-size:var(--text-lg)" id="period-total">SAR 0.00</div>
      </div>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('date')}</th>
              <th>${t('category')}</th>
              <th>${t('description')}</th>
              <th>${t('branch')}</th>
              <th>${t('recorded_by')}</th>
              <th style="text-align:right">${t('amount')}</th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
      <div class="pagination" id="pagination"></div>
    </div>
  `;

  root.querySelector('#cat-filter').addEventListener('change', e => { state.category = e.target.value; state.page = 1; load(root); });
  root.querySelector('#from-filter').addEventListener('change', e => { state.from = e.target.value; state.page = 1; load(root); });
  root.querySelector('#to-filter').addEventListener('change', e => { state.to = e.target.value; state.page = 1; load(root); });
  
  root.querySelector('#add-expense-btn').addEventListener('click', () => showExpenseForm(root));

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 6);

  try {
    const q = new URLSearchParams({
      page: state.page,
      category: state.category,
      from: state.from,
      to: state.to
    }).toString();

    const res = await api.get(`/api/expenses?${q}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    state.total_amount = res.total_amount || 0;
    
    root.querySelector('#period-total').textContent = fmt.currency(state.total_amount);

    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: t('no_expenses_found'),
        message: t('record_expense_or_adjust_filters'),
        colspan: 6
      });
    } else {
      tbody.innerHTML = state.data.map(e => `
        <tr>
          <td>${fmt.date(e.expense_date)}</td>
          <td><span class="badge badge-neutral">${escHtml(t(e.category) || e.category)}</span></td>
          <td>${escHtml(e.description || '-')}</td>
          <td class="text-secondary text-sm">${escHtml(e.branch_name || t('all_branches'))}</td>
          <td class="text-secondary text-sm">${escHtml(e.user_name || '-')}</td>
          <td style="text-align:right" class="font-medium">${fmt.currency(e.amount)}</td>
        </tr>
      `).join('');
    }

    renderPagination(root.querySelector('#pagination'), { page: state.page, pages, total: state.total }, p => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">${t('failed_load_expenses')}</td></tr>`;
    toast(t('failed_load_expenses'), 'error');
  }
}

function showExpenseForm(root) {
  const today = new Date().toISOString().split('T')[0];
  
  const { close } = openModal({
    title: t('record_expense'),
    body: `
      <form id="expense-form" class="flex-col gap-4">
        <div class="grid-2">
          <div class="form-group">
            <label>${t('category')}</label>
            <select class="select" name="category" required>
              <option value="">${t('select_category')}</option>
              ${CATEGORIES.map(c => `<option value="${c}">${t(c) || c}</option>`).join('')}
            </select>
          </div>
          <div class="form-group">
            <label>${t('amount_sar')}</label>
            <input class="input" type="number" name="amount" min="0.01" step="0.01" required>
          </div>
        </div>
        
        <div class="grid-2">
          <div class="form-group">
            <label>${t('date')}</label>
            <input class="input" type="date" name="expense_date" value="${today}" required>
          </div>
          <div class="form-group">
            <label>${t('branch_optional')}</label>
            <select class="select" name="branch_id">
              <option value="">${t('general_branch')}</option>
              ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
            </select>
          </div>
        </div>
        
        <div class="form-group">
          <label>${t('description')}</label>
          <input class="input" type="text" name="description" placeholder="${t('eg_printer_ink')}">
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="expense-form">${t('record_expense_btn')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  document.getElementById('expense-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(e.target);
    const payload = {
      category: fd.get('category'),
      amount: Number(fd.get('amount')),
      expense_date: fd.get('expense_date'),
      description: fd.get('description'),
      branch_id: fd.get('branch_id') ? Number(fd.get('branch_id')) : null,
    };

    try {
      await api.post('/api/expenses', payload);
      toast(t('expense_recorded'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

