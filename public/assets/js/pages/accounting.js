/**
 * Accounting Module Page.
 * Manages Chart of Accounts and Journal Entries.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, renderPagination, showLoading, showEmptyState, openModal } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';
import { store } from '../store.js?v=38';

let state = {
  tab: 'accounts', // 'accounts' or 'journals'
  accounts: [],
  journals: {
    page: 1,
    data: [],
    total: 0
  }
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('accounting') || 'Accounting'}</h1>
        <p class="page-subtitle">${t('accounting_desc') || 'Manage Chart of Accounts and Journal Entries'}</p>
      </div>
      <div>
        <button class="btn btn-primary" id="btn-add">
          ${iconHtml('plus', 16)} ${t('add')}
        </button>
      </div>
    </div>

    <div class="tabs" style="margin-bottom: 20px; border-bottom: 1px solid var(--border); display: flex; gap: 20px;">
      <button class="tab-btn active" data-tab="accounts" style="padding: 10px; background: none; border: none; cursor: pointer; border-bottom: 2px solid var(--primary); font-weight: bold; color: var(--primary);">Chart of Accounts</button>
      <button class="tab-btn" data-tab="journals" style="padding: 10px; background: none; border: none; cursor: pointer; color: var(--text-secondary);">Journal Entries</button>
    </div>

    <div id="tab-content"></div>
  `;

  root.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', (e) => {
      root.querySelectorAll('.tab-btn').forEach(b => {
        b.style.borderBottom = 'none';
        b.style.color = 'var(--text-secondary)';
        b.style.fontWeight = 'normal';
      });
      e.target.style.borderBottom = '2px solid var(--primary)';
      e.target.style.color = 'var(--primary)';
      e.target.style.fontWeight = 'bold';
      
      state.tab = e.target.dataset.tab;
      load(root);
    });
  });

  root.querySelector('#btn-add').addEventListener('click', () => {
    if (state.tab === 'accounts') showAddAccountModal(root);
    else showAddJournalModal(root);
  });

  load(root);
}

async function load(root) {
  const content = root.querySelector('#tab-content');
  if (state.tab === 'accounts') {
    await loadAccounts(content);
  } else {
    await loadJournals(content, root);
  }
}

async function loadAccounts(content) {
  content.innerHTML = `<div class="card"><div class="table-wrap"><table>
    <thead><tr><th>Code</th><th>Name</th><th>Type</th><th style="text-align:right">Balance</th></tr></thead>
    <tbody id="accounts-body"></tbody>
  </table></div></div>`;
  
  const tbody = content.querySelector('#accounts-body');
  showLoading(tbody, 4);

  try {
    const res = await api.get('/api/accounting/accounts');
    state.accounts = res.data || [];
    
    if (state.accounts.length === 0) {
      showEmptyState(tbody, { title: 'No Accounts', subtitle: 'Add an account to get started.', icon: 'book' }, 4);
      return;
    }

    tbody.innerHTML = state.accounts.map(a => `
      <tr>
        <td class="bold">${escHtml(a.code)}</td>
        <td>${escHtml(a.name)}</td>
        <td><span class="badge" style="background: var(--gray-100); color: var(--gray-700)">${escHtml(a.type.toUpperCase())}</span></td>
        <td style="text-align:right" class="bold">${fmt.currency(a.balance)}</td>
      </tr>
    `).join('');
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-danger">Failed to load accounts.</td></tr>`;
  }
}

async function loadJournals(content, root) {
  content.innerHTML = `<div class="card">
    <div class="table-wrap"><table>
      <thead><tr><th>Date</th><th>Reference</th><th>Description</th><th style="text-align:right">Total Amount</th></tr></thead>
      <tbody id="journals-body"></tbody>
    </table></div>
    <div class="pagination" id="pagination"></div>
  </div>`;
  
  const tbody = content.querySelector('#journals-body');
  showLoading(tbody, 4);

  try {
    const res = await api.get(`/api/accounting/journals?page=${state.journals.page}`);
    state.journals.data = res.data || [];
    state.journals.total = res.total || 0;
    const pages = Math.ceil(state.journals.total / 50);

    if (state.journals.data.length === 0) {
      showEmptyState(tbody, { title: 'No Journal Entries', subtitle: 'No transactions found.', icon: 'file-text' }, 4);
      content.querySelector('#pagination').innerHTML = '';
      return;
    }

    tbody.innerHTML = state.journals.data.map(j => `
      <tr>
        <td>${fmt.date(j.date)}</td>
        <td class="bold">${escHtml(j.reference)}</td>
        <td>${escHtml(j.description)}</td>
        <td style="text-align:right" class="bold">${fmt.currency(j.total_amount)}</td>
      </tr>
      ${j.lines ? j.lines.map(l => `
        <tr style="background-color: var(--gray-50); font-size: 0.9em;">
          <td></td>
          <td colspan="2"><span style="display:inline-block; width:80px" class="text-secondary">${escHtml(l.account_code)}</span> ${escHtml(l.account_name)}</td>
          <td style="text-align:right">
            ${l.debit > 0 ? `<span class="text-success">Dr ${fmt.currency(l.debit)}</span>` : ''}
            ${l.credit > 0 ? `<span class="text-danger">Cr ${fmt.currency(l.credit)}</span>` : ''}
          </td>
        </tr>
      `).join('') : ''}
    `).join('');

    renderPagination(content.querySelector('#pagination'), state.journals.page, pages, (p) => {
      state.journals.page = p;
      loadJournals(content, root);
    });
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="4" class="text-center text-danger">Failed to load journals.</td></tr>`;
  }
}

function showAddAccountModal(root) {
  const { close, backdrop } = openModal({
    title: 'Add Account',
    body: `
      <form id="add-account-form">
        <div class="form-group">
          <label class="label">Account Code *</label>
          <input type="text" class="input" name="code" required>
        </div>
        <div class="form-group">
          <label class="label">Account Name *</label>
          <input type="text" class="input" name="name" required>
        </div>
        <div class="form-group">
          <label class="label">Type *</label>
          <select class="input" name="type" required>
            <option value="asset">Asset</option>
            <option value="liability">Liability</option>
            <option value="equity">Equity</option>
            <option value="revenue">Revenue</option>
            <option value="expense">Expense</option>
          </select>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="modal-cancel">Cancel</button>
      <button class="btn btn-primary" id="modal-save">Save</button>
    `
  });

  backdrop.querySelector('#modal-cancel').addEventListener('click', close);
  backdrop.querySelector('#modal-save').addEventListener('click', async () => {
    const form = backdrop.querySelector('#add-account-form');
    if (!form.reportValidity()) return;
    const fd = new FormData(form);
    const data = Object.fromEntries(fd.entries());
    
    try {
      await api.post('/api/accounting/accounts', data);
      toast('Account created', 'success');
      close();
      load(root);
    } catch (e) {
      toast(e.message, 'error');
    }
  });
}

function showAddJournalModal(root) {
  toast('Manual journal entries are coming soon!', 'info');
}
