/**
 * Products management page.
 */
import { api } from '../api.js?v=38';
import { fmt, badge, iconHtml, escHtml, toast, renderPagination, showLoading, showEmptyState, openModal } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  page: 1,
  q: '',
  category: '',
  data: [],
  total: 0,
};

let barcodeBuffer = '';
let lastKeyTime = Date.now();
const handleScan = (e) => {
  if (e.target.tagName === 'TEXTAREA') return;
  const now = Date.now();
  if (e.key === 'Enter') {
    if (barcodeBuffer.length >= 3 && now - lastKeyTime < 100) {
      e.preventDefault();
      const bInput = document.getElementById('p-barcode');
      if (bInput) {
        bInput.value = barcodeBuffer;
        if (e.target.tagName === 'INPUT' && e.target.id !== 'p-barcode') {
          e.target.value = e.target.value.slice(0, -barcodeBuffer.length);
        }
      }
    }
    barcodeBuffer = '';
    return;
  }
  if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
    if (now - lastKeyTime > 50) {
      barcodeBuffer = '';
    }
    barcodeBuffer += e.key;
    lastKeyTime = now;
  }
};

document.addEventListener('keydown', handleScan);

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('products')}</h1>
        <p class="page-subtitle">${t('manage_catalog')}</p>
      </div>
      <button class="btn btn-primary" id="add-product-btn">
        ${iconHtml('plus', 16)} ${t('add_product')}
      </button>
    </div>

    <div class="toolbar">
      <div class="input-group toolbar-search">
        <span class="input-group-icon">${iconHtml('search', 16)}</span>
        <input type="text" class="input" id="search-input" placeholder="${t('search_product')}" value="${escHtml(state.q)}">
      </div>
    </div>

    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('product_name')}</th>
              <th>${t('category')}</th>
              <th>${t('barcode')}</th>
              <th>${t('price')}</th>
              <th>${t('status')}</th>
              <th style="width:50px"></th>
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

  root.querySelector('#add-product-btn').addEventListener('click', () => showProductForm(root));

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    const res = await api.get(`/api/products?page=${state.page}&q=${encodeURIComponent(state.q)}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: t('no_products_found'),
        message: state.q ? t('try_adjusting_search') : t('add_product_to_start'),
        colspan: 6
      });
    } else {
      tbody.innerHTML = state.data.map((p, i) => `
        <tr>
          <td>
            <div class="font-medium">${escHtml(p.name)}</div>
            ${p.scientific_name ? `<div class="text-xs text-secondary">${escHtml(p.scientific_name)}</div>` : ''}
          </td>
          <td>${escHtml(p.category_name || '-')}</td>
          <td><span class="text-xs" style="font-family:monospace">${escHtml(p.barcode || '-')}</span></td>
          <td>${fmt.currency(p.units?.[0]?.price || 0)}</td>
          <td>${p.is_active ? badge('active', t('active')) : badge('inactive', t('inactive'))}</td>
          <td>
            <button class="btn btn-ghost btn-icon btn-sm edit-btn" data-idx="${i}" aria-label="${t('edit')}">
              ${iconHtml('edit-2', 14)}
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', () => showProductForm(root, state.data[btn.dataset.idx]));
      });
    }

    renderPagination(root.querySelector('#pagination'), { page: state.page, pages, total: state.total }, p => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">${t('failed_to_load_products')}</td></tr>`;
    toast(t('failed_to_load_products'), 'error');
  }
}

function showProductForm(root, product = null) {
  const isEdit = !!product;

  const { close } = openModal({
    title: isEdit ? t('edit_product') : t('add_product'),
    size: 'lg',
    body: `
      <form id="product-form" class="flex-col gap-4">
        <div class="grid-2">
          <div class="form-group">
            <label>${t('product_name')}</label>
            <input class="input" type="text" name="name" required value="${escHtml(product?.name || '')}">
          </div>
          <div class="form-group">
            <label>${t('scientific_name')}</label>
            <input class="input" type="text" name="scientific_name" value="${escHtml(product?.scientific_name || '')}">
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label>${t('barcode')}</label>
            <input class="input" type="text" name="barcode" value="${escHtml(product?.barcode || '')}">
          </div>
          <div class="form-group">
            <label>${t('category')}</label>
            <input class="input" type="text" name="category" value="${escHtml(product?.category_name || '')}">
          </div>
        </div>
        <div class="grid-3">
          <div class="form-group">
            <label>${t('base_unit')}</label>
            <input class="input" type="text" name="base_unit_name" required placeholder="${t('eg_tablet')}" value="${escHtml(product?.base_unit_name || '')}">
          </div>
          <div class="form-group">
            <label>${t('reorder_level')}</label>
            <input class="input" type="number" name="reorder_level" min="0" value="${product?.reorder_level || 0}">
          </div>
          <div class="form-group flex-col justify-between" style="padding-top:24px">
            <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
              <input type="checkbox" name="is_prescription" ${product?.is_prescription ? 'checked' : ''}>
              ${t('prescription_req')}
            </label>
            <label style="display:flex;align-items:center;gap:8px;font-weight:normal;cursor:pointer">
              <input type="checkbox" name="is_active" ${!isEdit || product?.is_active ? 'checked' : ''}>
              ${t('active_status')}
            </label>
          </div>
        </div>

        <div style="margin-top:var(--sp-4)">
          <div style="font-weight:500;margin-bottom:var(--sp-2)">${t('pricing_units')}</div>
          <div id="units-container" class="flex-col gap-2">
            <!-- Units added here -->
          </div>
          <button type="button" class="btn btn-ghost btn-sm mt-2" id="add-unit-btn">
            ${iconHtml('plus', 14)} ${t('add_selling_unit')}
          </button>
        </div>
      </form>
    `,
    footer: `
      <div style="display:flex; justify-content:space-between; width:100%">
        <div>
          ${isEdit ? `<button class="btn btn-ghost text-danger" id="form-delete" type="button">${t('delete')}</button>` : ''}
        </div>
        <div style="display:flex; gap:var(--sp-2)">
          <button class="btn btn-secondary" id="form-cancel" type="button">${t('cancel')}</button>
          <button class="btn btn-primary" id="form-save" form="product-form">${t('save')}</button>
        </div>
      </div>
    `
  });

  const form = document.getElementById('product-form');
  const unitsContainer = document.getElementById('units-container');
  let units = product?.units ? JSON.parse(JSON.stringify(product.units)) : [{ name: '', conversion_factor: 1, price: 0 }];

  const renderUnits = () => {
    unitsContainer.innerHTML = units.map((u, i) => `
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr 36px;gap:var(--sp-2);align-items:center">
        <input class="input" type="text" placeholder="${t('unit_name_eg_box')}" data-field="name" data-idx="${i}" value="${escHtml(u.name)}" required>
        <div class="input-group">
          <span class="input-group-icon" style="font-size:12px;color:var(--text-secondary)">×</span>
          <input class="input" type="number" min="1" step="any" placeholder="${t('factor_to_base')}" data-field="conversion_factor" data-idx="${i}" value="${u.conversion_factor}" required style="padding-left:28px">
        </div>
        <div class="input-group">
          <span class="input-group-icon" style="font-size:12px;color:var(--text-secondary)">SAR</span>
          <input class="input" type="number" min="0" step="0.01" placeholder="${t('price')}" data-field="price" data-idx="${i}" value="${u.price}" required style="padding-left:36px">
        </div>
        ${i > 0 ? `<button type="button" class="btn btn-ghost btn-icon btn-sm remove-unit-btn" data-idx="${i}">${iconHtml('trash-2', 14)}</button>` : '<div></div>'}
      </div>
    `).join('');

    unitsContainer.querySelectorAll('input').forEach(input => {
      input.addEventListener('input', e => {
        units[e.target.dataset.idx][e.target.dataset.field] = e.target.type === 'number' ? Number(e.target.value) : e.target.value;
      });
    });

    unitsContainer.querySelectorAll('.remove-unit-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        units.splice(Number(btn.dataset.idx), 1);
        renderUnits();
      });
    });
  };

  renderUnits();
  document.getElementById('add-unit-btn').addEventListener('click', () => {
    units.push({ name: '', conversion_factor: 1, price: 0 });
    renderUnits();
  });

  document.getElementById('form-cancel').addEventListener('click', close);
  
  if (isEdit) {
    document.getElementById('form-delete')?.addEventListener('click', async () => {
      if (!confirm(t('confirm_delete_product'))) return;
      
      const btn = document.getElementById('form-delete');
      btn.disabled = true;
      btn.textContent = t('deleting');
      
      try {
        await api.delete(`/api/products/${product.id}`);
        toast(t('product_deleted'), 'success');
        close();
        load(root);
      } catch (err) {
        toast(err.message || t('failed_to_delete_product'), 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = t('delete');
      }
    });
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = document.getElementById('form-save');
    btn.disabled = true;

    const fd = new FormData(form);
    const payload = {
      name: fd.get('name'),
      scientific_name: fd.get('scientific_name'),
      barcode: fd.get('barcode'),
      category: fd.get('category'),
      base_unit_name: fd.get('base_unit_name'),
      reorder_level: Number(fd.get('reorder_level')),
      is_prescription: fd.get('is_prescription') === 'on',
      is_active: fd.get('is_active') === 'on',
      units: units.filter(u => u.name.trim() !== '')
    };

    try {
      if (isEdit) {
        await api.patch(`/api/products/${product.id}`, payload);
        toast(t('product_updated'), 'success');
      } else {
        await api.post('/api/products', payload);
        toast(t('product_created'), 'success');
      }
      close();
      load(root);
    } catch (err) {
      toast(err.message || t('validation_failed'), 'error');
      btn.disabled = false;
    }
  });
}

