/**
 * Returns History page.
 */
import { api } from '../api.js?v=40';
import { fmt, iconHtml, escHtml, toast, renderPagination, showLoading, showEmptyState, badge } from '../ui.js?v=40';
import { t } from '../i18n.js?v=40';

let state = {
  page: 1,
  data: [],
  total: 0,
  q: '',
};

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('returns_history') || 'Returns History'}</h1>
        <p class="page-subtitle">${t('view_returns') || 'View past refunds and returned items'}</p>
      </div>
    </div>

    <div class="toolbar">
      <div class="input-group toolbar-search">
        <span class="input-group-icon">${iconHtml('search', 16)}</span>
        <input class="input" type="search" id="search-input" placeholder="${escHtml(t('search_invoices')) || 'Search invoices...'}" value="${escHtml(state.q || '')}">
      </div>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('invoice')}</th>
              <th>${t('customer')}</th>
              <th>${t('time')}</th>
              <th>Refund Amount</th>
              <th>Items Returned</th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
      <div class="pagination" id="pagination"></div>
    </div>
  `;

  const searchInput = root.querySelector('#search-input');
  if (searchInput) {
    let searchTimeout;
    searchInput.addEventListener('input', (e) => {
      clearTimeout(searchTimeout);
      searchTimeout = setTimeout(() => {
        state.q = e.target.value;
        state.page = 1;
        load(root);
      }, 300);
    });
  }

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    const qParam = state.q ? `&q=${encodeURIComponent(state.q)}` : '';
    const res = await api.get(`/api/returns?page=${state.page}${qParam}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: 'No Returns Found',
        subtitle: 'There are no returned items matching your criteria.',
        icon: 'rotate-ccw'
      }, 5);
      root.querySelector('#pagination').innerHTML = '';
      return;
    }

    tbody.innerHTML = state.data.map(r => `
      <tr>
        <td class="bold">${escHtml(r.invoice_number)}</td>
        <td>
          <div class="text-sm">${r.customer_name ? escHtml(r.customer_name) : `<span class="text-secondary">${t('walk_in_customer')}</span>`}</div>
        </td>
        <td>
          <div class="text-sm">${fmt.date(r.created_at)}</div>
          <div class="text-xs text-secondary">${fmt.time(r.created_at)}</div>
        </td>
        <td class="bold text-danger">-${fmt.currency(r.total_refund_amount)}</td>
        <td>
          ${r.items ? r.items.map(i => `<div class="text-sm">${escHtml(i.product_name)} <span class="text-secondary">(x${i.quantity})</span></div>`).join('') : ''}
        </td>
      </tr>
    `).join('');

    renderPagination(root.querySelector('#pagination'), state.page, pages, (p) => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="5" class="text-center text-danger">Failed to load returns.</td></tr>`;
  }
}
