/**
 * Inventory management page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, renderPagination, showLoading, showEmptyState, badge } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  page: 1,
  filter: 'all',
  branchId: 0,
  data: [],
  total: 0,
  branches: [],
  products: [],
};

export async function render(root) {
  // Load initial settings for branches
  try {
    const res = await api.get('/api/settings');
    state.branches = res.branches || [];
    if (state.branches.length > 0 && !state.branchId) {
      state.branchId = state.branches[0].id;
    }
  } catch (e) {}

  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('inventory_section')}</h1>
        <p class="page-subtitle">${t('track_stock')}</p>
      </div>
      <div style="display:flex;gap:8px">
        <button class="btn btn-secondary" id="transfer-stock-btn" ${state.branches.length < 2 ? 'style="display:none"' : ''}>
          ${iconHtml('arrow-right-left', 16)} ${t('transfer')}
        </button>
        <button class="btn btn-primary" id="adjust-stock-btn">
          ${iconHtml('sliders', 16)} ${t('adjust_stock')}
        </button>
      </div>
    </div>

    <div class="toolbar">
      ${state.branches.length > 1 ? `
        <select class="select" id="branch-filter" style="width:200px">
          ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
        </select>
      ` : ''}
      <select class="select" id="status-filter" style="width:200px">
        <option value="all" ${state.filter === 'all' ? 'selected' : ''}>${t('all_stock')}</option>
        <option value="low" ${state.filter === 'low' ? 'selected' : ''}>${t('low_stock')} (≤ 10)</option>
        <option value="expiring" ${state.filter === 'expiring' ? 'selected' : ''}>${t('expiring_soon')} (30 days)</option>
        <option value="expired" ${state.filter === 'expired' ? 'selected' : ''}>${t('expired')}</option>
      </select>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('product_name')}</th>
              <th>${t('batch')}</th>
              <th>${t('expiry')}</th>
              <th>${t('qty')} (${t('base')})</th>
              <th>${t('value')} (SAR)</th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
      <div class="pagination" id="pagination"></div>
    </div>
  `;

  if (state.branches.length > 1) {
    const branchSel = root.querySelector('#branch-filter');
    branchSel.value = state.branchId;
    branchSel.addEventListener('change', e => {
      state.branchId = Number(e.target.value);
      state.page = 1;
      load(root);
    });
  }

  root.querySelector('#status-filter').addEventListener('change', e => {
    state.filter = e.target.value;
    state.page = 1;
    load(root);
  });

  root.querySelector('#adjust-stock-btn').addEventListener('click', () => showAdjustForm(root));
  root.querySelector('#transfer-stock-btn')?.addEventListener('click', () => showTransferForm(root));

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    const res = await api.get(`/api/reports/inventory?filter=${state.filter}&branch_id=${state.branchId}`);
    state.data = res.data || [];
    state.total = state.data.length; // Reports endpoint returns all matching, paginate locally for UI if needed

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: t('no_inventory_found'),
        message: t('no_stock_matches'),
        colspan: 5
      });
    } else {
      const grouped = {};
      state.data.forEach(item => {
         if (!grouped[item.product_name]) {
             grouped[item.product_name] = { 
                 product_name: item.product_name, 
                 barcode: item.barcode, 
                 base_unit_name: item.base_unit_name, 
                 units: item.units || [],
                 total_quantity: 0, 
                 total_value: 0, 
                 batches: [] 
             };
         }
         grouped[item.product_name].total_quantity += Number(item.quantity);
         grouped[item.product_name].total_value += Number(item.stock_value);
         grouped[item.product_name].batches.push(item);
      });

      const rowsHtml = [];
      let idx = 0;
      for (const [prodName, prod] of Object.entries(grouped)) {
          let totalQtyBadge = '';
          const qtyFormatted = fmt.stock(prod.total_quantity, prod.units, prod.base_unit_name);
          if (prod.total_quantity === 0) totalQtyBadge = `<span class="text-danger font-medium">${t('out_of_stock')}</span>`;
          else if (prod.total_quantity <= 10) totalQtyBadge = `<span class="text-warning font-medium">${qtyFormatted}</span>`;
          else totalQtyBadge = `<span>${qtyFormatted}</span>`;

          rowsHtml.push(`
            <tr style="background-color: var(--surface); cursor: pointer;" onclick="const b = document.getElementById('batches-${idx}'); b.style.display = b.style.display === 'none' ? 'table-row' : 'none'; this.querySelector('.toggle-icon').style.transform = b.style.display === 'none' ? 'rotate(0deg)' : 'rotate(90deg)'">
              <td>
                <div style="display:flex; align-items:center; gap:8px">
                  <span class="toggle-icon" style="transition: transform 0.2s; display:inline-block; color:var(--primary)">${iconHtml('chevron-right', 16)}</span>
                  <div>
                    <div class="font-medium">${escHtml(prod.product_name)}</div>
                    <div class="text-xs text-secondary">${escHtml(prod.barcode || '')}</div>
                  </div>
                </div>
              </td>
              <td><span class="text-xs text-secondary">${prod.batches.length} ${t('batches')}</span></td>
              <td>-</td>
              <td>${totalQtyBadge}</td>
              <td>${fmt.currency(prod.total_value)}</td>
            </tr>
          `);
          
          rowsHtml.push(`
            <tr id="batches-${idx}" style="display:none; background-color: var(--surface-hover)">
              <td colspan="5" style="padding:0">
                <div style="padding: var(--sp-2) var(--sp-4) var(--sp-2) 40px;">
                  <table style="width:100%; font-size: 13px; background: transparent; border:none; box-shadow:none">
                    <thead>
                      <tr>
                        <th style="padding: 4px 8px; border:none; background:transparent">${t('batch_no')}</th>
                        <th style="padding: 4px 8px; border:none; background:transparent">${t('expiry_date')}</th>
                        <th style="padding: 4px 8px; border:none; background:transparent">${t('qty')}</th>
                        <th style="padding: 4px 8px; border:none; background:transparent">${t('value')} (SAR)</th>
                      </tr>
                    </thead>
                    <tbody>
                      ${prod.batches.map(i => {
                        let expBadge = '';
                        const days = (new Date(i.expiry_date) - new Date()) / (1000 * 60 * 60 * 24);
                        if (days < 0) expBadge = badge('expired');
                        else if (days <= 30) expBadge = badge('low');

                        let qtyBadge = '';
                        const batchQtyFmt = fmt.stock(i.quantity, prod.units, prod.base_unit_name);
                        if (i.quantity === 0) qtyBadge = '<span class="text-danger">0</span>';
                        else qtyBadge = `<span>${batchQtyFmt}</span>`;

                        return `
                          <tr style="border-bottom: 1px solid var(--border-light)">
                            <td style="padding: 6px 8px; border:none"><span style="font-family:monospace">${escHtml(i.batch_number)}</span></td>
                            <td style="padding: 6px 8px; border:none">${fmt.date(i.expiry_date)} ${expBadge}</td>
                            <td style="padding: 6px 8px; border:none">${qtyBadge}</td>
                            <td style="padding: 6px 8px; border:none">${fmt.currency(i.stock_value)}</td>
                          </tr>
                        `;
                      }).join('')}
                    </tbody>
                  </table>
                </div>
              </td>
            </tr>
          `);
          idx++;
      }
      tbody.innerHTML = rowsHtml.join('');
    }

    renderPagination(root.querySelector('#pagination'), { page: 1, pages: 1, total: state.total }, () => {});

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="5" class="text-danger">${t('failed_to_load_inventory')}</td></tr>`;
    toast(t('failed_to_load_inventory'), 'error');
  }
}

async function fetchProductsSearch(q) {
  if (q.length < 2) return [];
  try {
    return await api.get(`/api/products/search?q=${encodeURIComponent(q)}`);
  } catch (e) {
    return [];
  }
}

function showAdjustForm(root) {
  const { close } = openModal({
    title: t('adjust_stock'),
    body: `
      <form id="adjust-form" class="flex-col gap-4">
        <div class="form-group" style="position:relative">
          <label>${t('product')}</label>
          <input type="hidden" name="product_id" id="adj-product-id">
          <input class="input" type="text" id="adj-product-search" placeholder="${t('search_product')}..." autocomplete="off" required>
          <div id="adj-product-results" class="pos-search-result hidden" style="top:100%"></div>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label>${t('branch')}</label>
            <select class="select" name="branch_id" required>
              ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
            </select>
          </div>
          <div class="form-group">
            <label>${t('adjustment_type')}</label>
            <select class="select" name="type" required>
              <option value="addition">${t('add_stock')}</option>
              <option value="deduction">${t('remove_stock')}</option>
            </select>
          </div>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label id="adj-qty-label">${t('qty')}</label>
            <input class="input" type="number" id="adj-qty" name="quantity_input" min="1" required>
            <input type="hidden" id="adj-unit-factor" value="1">
            <div id="adj-qty-details" style="margin-top:4px; font-size:var(--text-xs); color:var(--text-secondary)"></div>
          </div>
          <div class="form-group">
            <label>${t('batch_no')}</label>
            <input class="input" type="text" name="batch_number" required>
          </div>
        </div>

        <div class="form-group">
          <label>${t('reason')}</label>
          <input class="input" type="text" name="reason" placeholder="${t('eg_physical_count')}" required>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="adjust-form">${t('submit_adjustment')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);

  // Autocomplete for products
  const searchInp = document.getElementById('adj-product-search');
  const resultsEl = document.getElementById('adj-product-results');
  let deb;
  searchInp.addEventListener('input', e => {
    clearTimeout(deb);
    deb = setTimeout(async () => {
      const q = e.target.value.trim();
      const res = await fetchProductsSearch(q);
      if (res.length === 0) { resultsEl.classList.add('hidden'); return; }
      resultsEl.innerHTML = res.slice(0,5).map((p, i) => `<div class="pos-search-item" data-idx="${i}" data-id="${p.id}">${escHtml(p.name)}</div>`).join('');
      resultsEl.classList.remove('hidden');
      resultsEl.querySelectorAll('.pos-search-item').forEach(item => {
        item.addEventListener('click', () => {
          const p = res[item.dataset.idx];
          document.getElementById('adj-product-id').value = p.id;
          searchInp.value = p.name;
          
          // Auto-select largest unit
          let largestUnit = { name: p.base_unit_name || t('base_unit'), conversion_factor: 1 };
          if (p.units) {
            p.units.forEach(u => {
              if (Number(u.conversion_factor) > Number(largestUnit.conversion_factor)) {
                largestUnit = { name: u.name, conversion_factor: u.conversion_factor };
              }
            });
          }
          
          document.getElementById('adj-qty-label').textContent = `${t('qty')} (${escHtml(largestUnit.name)})`;
          document.getElementById('adj-unit-factor').value = largestUnit.conversion_factor;
          
          const qtyInp = document.getElementById('adj-qty');
          const detailsEl = document.getElementById('adj-qty-details');
          
          const updateDetails = () => {
             const qty = Number(qtyInp.value) || 0;
             const baseQty = qty * Number(largestUnit.conversion_factor);
             detailsEl.textContent = qty > 0 && Number(largestUnit.conversion_factor) > 1 
                ? `${t('total')}: ${fmt.number(baseQty)} ${escHtml(p.base_unit_name)}`
                : '';
          };
          if (qtyInp._detailsHandler) {
             qtyInp.removeEventListener('input', qtyInp._detailsHandler);
          }
          qtyInp._detailsHandler = updateDetails;
          qtyInp.addEventListener('input', updateDetails);
          updateDetails();
          
          resultsEl.classList.add('hidden');
        });
      });
    }, 300);
  });
  document.addEventListener('click', e => { if(e.target !== searchInp) resultsEl.classList.add('hidden'); });

  const form = document.getElementById('adjust-form');
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const payload = {
      product_id: Number(form.querySelector('[name=product_id]').value),
      branch_id: Number(form.querySelector('[name=branch_id]').value),
      type: form.querySelector('[name=type]').value,
      quantity: Number(document.getElementById('adj-qty').value) * Number(document.getElementById('adj-unit-factor').value),
      batch_number: form.querySelector('[name=batch_number]').value,
      reason: form.querySelector('[name=reason]').value
    };

    if (!payload.product_id) {
      toast(t('please_select_product'), 'error');
      btn.disabled = false;
      return;
    }

    try {
      await api.post('/api/inventory/adjust', payload);
      toast(t('inventory_adjusted'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('failed_to_adjust'), 'error');
      btn.disabled = false;
    }
  });
}

function showTransferForm(root) {
  const { close } = openModal({
    title: t('transfer_stock'),
    body: `
      <form id="transfer-form" class="flex-col gap-4">
        <div class="form-group" style="position:relative">
          <label>${t('product')}</label>
          <input type="hidden" name="product_id" id="t-product-id">
          <input class="input" type="text" id="t-product-search" placeholder="${t('search_product')}..." autocomplete="off" required>
          <div id="t-product-results" class="pos-search-result hidden" style="top:100%"></div>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label>${t('from_branch')}</label>
            <select class="select" name="from_branch_id" required>
              ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
            </select>
          </div>
          <div class="form-group">
            <label>${t('to_branch')}</label>
            <select class="select" name="to_branch_id" required>
              ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
            </select>
          </div>
        </div>

        <div class="form-group">
          <label>${t('quantity')} (${t('base')})</label>
          <input class="input" type="number" name="quantity" min="1" required>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="form-cancel">${t('cancel')}</button>
      <button class="btn btn-primary" id="form-save" form="transfer-form">${t('transfer_stock_btn')}</button>
    `
  });

  document.getElementById('form-cancel').addEventListener('click', close);

  // Autocomplete
  const searchInp = document.getElementById('t-product-search');
  const resultsEl = document.getElementById('t-product-results');
  let deb;
  searchInp.addEventListener('input', e => {
    clearTimeout(deb);
    deb = setTimeout(async () => {
      const q = e.target.value.trim();
      const res = await fetchProductsSearch(q);
      if (res.length === 0) { resultsEl.classList.add('hidden'); return; }
      resultsEl.innerHTML = res.slice(0,5).map(p => `<div class="pos-search-item" data-id="${p.id}">${escHtml(p.name)}</div>`).join('');
      resultsEl.classList.remove('hidden');
      resultsEl.querySelectorAll('.pos-search-item').forEach(item => {
        item.addEventListener('click', () => {
          document.getElementById('t-product-id').value = item.dataset.id;
          searchInp.value = item.textContent;
          resultsEl.classList.add('hidden');
        });
      });
    }, 300);
  });
  document.addEventListener('click', e => { if(e.target !== searchInp) resultsEl.classList.add('hidden'); });

  const form = document.getElementById('transfer-form');
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const payload = {
      product_id: Number(form.querySelector('[name=product_id]').value),
      from_branch_id: Number(form.querySelector('[name=from_branch_id]').value),
      to_branch_id: Number(form.querySelector('[name=to_branch_id]').value),
      quantity: Number(form.querySelector('[name=quantity]').value),
    };

    if (!payload.product_id) {
      toast(t('please_select_product'), 'error');
      btn.disabled = false;
      return;
    }

    if (payload.from_branch_id === payload.to_branch_id) {
      toast(t('cannot_transfer_same_branch'), 'error');
      btn.disabled = false;
      return;
    }

    try {
      await api.post('/api/inventory/transfer', payload);
      toast(t('stock_transferred'), 'success');
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('transfer_failed'), 'error');
      btn.disabled = false;
    }
  });
}

