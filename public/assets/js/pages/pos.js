/**
 * POS page — Point of Sale terminal.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, confirm } from '../ui.js?v=38';
import { t, getLang } from '../i18n.js?v=38';

let cart = [];
let customer = null;
let loyaltyRedeem = 0;
let searchDebounce = null;
let branchId = null;

export async function render(root) {
  // Load branches first
  let branches = [];
  try {
    const data = await api.get('/api/settings');
    branches = data.branches || [];
    branchId = branches[0]?.id || null;
  } catch (e) {/* continue */}

  root.innerHTML = `
    <div class="pos-layout">

      <!-- LEFT: product search + cart -->
      <div class="pos-left">

        <!-- Search bar -->
        <div class="card" style="flex-shrink:0; position:relative; z-index:10;">
          <div style="padding:var(--sp-3) var(--sp-4);display:flex;align-items:center;gap:var(--sp-3)">
            ${branches.length > 1 ? `
              <select class="select" id="pos-branch" style="width:160px">
                ${branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
              </select>
            ` : `<input type="hidden" id="pos-branch" value="${branchId}">`}
            <div style="position:relative;flex:1">
              <div class="input-group">
                <span class="input-group-icon">${iconHtml('search', 16)}</span>
                <input class="input" id="pos-search" type="search"
                  placeholder="${t('search_product')}"
                  autocomplete="off" style="padding-left:36px;padding-right:40px;">
                <button type="button" id="camera-scan-btn" class="btn btn-ghost btn-icon btn-sm" 
                        style="position:absolute;right:4px;top:4px;" aria-label="Scan Barcode with Camera">
                  ${iconHtml('camera', 16)}
                </button>
              </div>
              <div id="pos-results" class="pos-search-result hidden"></div>
            </div>
          </div>
        </div>

        <!-- Cart -->
        <div class="card" style="flex:1;display:flex;flex-direction:column;min-height:0">
          <div class="card-header">
            <span class="card-title">${t('cart')}</span>
            <span id="cart-count" class="badge badge-neutral" style="margin-left:auto">0 ${t('items')}</span>
          </div>
          <div class="pos-cart" id="cart-items">
            <div class="empty-state" style="padding:var(--sp-10)">
              <div class="empty-state-icon">${iconHtml('shopping-cart', 28)}</div>
              <div class="empty-state-title">${t('cart_is_empty')}</div>
              <p>${t('cart_empty_sub')}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- RIGHT: customer + totals + checkout -->
      <div class="pos-right">

        <!-- Customer lookup -->
        <div class="card" style="flex-shrink:0">
          <div class="card-header"><span class="card-title">${t('customer')}</span></div>
          <div style="padding:var(--sp-3) var(--sp-4)">
            <div style="position:relative">
              <div class="input-group">
                <span class="input-group-icon">${iconHtml('user', 16)}</span>
                <input class="input" id="customer-search" type="search"
                  placeholder="${t('search_customer')}"
                  autocomplete="off" style="padding-left:36px">
              </div>
              <div id="customer-results" class="pos-search-result hidden"></div>
            </div>
            <div id="selected-customer" class="hidden" style="margin-top:var(--sp-3)"></div>
          </div>
        </div>

        <!-- Payment section -->
        <div class="card" style="flex-shrink:0">
          <div class="card-header"><span class="card-title">${t('payment_method')}</span></div>
          <div style="padding:var(--sp-4)">
            <div class="form-group">
              <label>${t('payment_method')}</label>
              <select class="select" id="pay-method">
                <option value="cash">${t('cash')}</option>
                <option value="card">${t('card')}</option>
                <option value="insurance">${t('insurance')}</option>
                <option value="split">${t('split')}</option>
              </select>
            </div>
            <div id="loyalty-row" class="hidden" style="margin-top:var(--sp-3)">
              <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--sp-1)">
                <label style="margin:0">${t('loyalty_points')}</label>
                <span id="loyalty-available" class="text-xs text-secondary"></span>
              </div>
              <input class="input" type="number" id="loyalty-input" min="0" placeholder="${t('points_to_redeem')}">
            </div>
          </div>
        </div>

        <!-- Totals -->
        <div class="pos-totals" id="pos-totals" style="flex-shrink:0">
          <div class="pos-total-row"><span>${t('subtotal')}</span><span id="t-subtotal">SAR 0.00</span></div>
          <div class="pos-total-row"><span>${t('discount')}</span><span id="t-discount" style="color:var(--success)">-</span></div>
          <div class="pos-total-row"><span>${t('loyalty_credit')}</span><span id="t-loyalty" style="color:var(--success)">-</span></div>
          <div class="pos-total-row final"><span>${t('total')}</span><span id="t-total">SAR 0.00</span></div>
        </div>

        <button class="btn btn-primary btn-lg w-full" id="checkout-btn" disabled>
          ${iconHtml('check', 18)} ${t('checkout')}
        </button>

        <button class="btn btn-ghost btn-sm w-full" id="clear-btn">
          ${t('clear_cart')}
        </button>
      </div>
    </div>
  `;

  initPOS(root);
}

function initPOS(root) {
  // Branch select
  const branchSel = root.querySelector('#pos-branch');
  if (branchSel && branchSel.tagName === 'SELECT') {
    branchSel.addEventListener('change', () => { branchId = Number(branchSel.value); });
  }

  // Product search
  const searchInput = root.querySelector('#pos-search');
  const results = root.querySelector('#pos-results');

  searchInput.addEventListener('input', () => {
    clearTimeout(searchDebounce);
    const q = searchInput.value.trim();
    if (q.length < 1) { results.classList.add('hidden'); return; }
    searchDebounce = setTimeout(() => searchProducts(q, results, searchInput), 220);
  });

  searchInput.addEventListener('keydown', e => {
    if (e.key === 'Escape') { results.classList.add('hidden'); searchInput.value = ''; }
  });

  document.addEventListener('click', e => {
    if (!results.contains(e.target) && e.target !== searchInput) {
      results.classList.add('hidden');
    }
  });

  // Customer search
  const custSearch = root.querySelector('#customer-search');
  const custResults = root.querySelector('#customer-results');
  let custDebounce;

  custSearch.addEventListener('input', () => {
    clearTimeout(custDebounce);
    const q = custSearch.value.trim();
    if (q.length < 2) { custResults.classList.add('hidden'); return; }
    custDebounce = setTimeout(() => searchCustomers(q, custResults, custSearch, root), 250);
  });

  // Clear cart
  root.querySelector('#clear-btn').addEventListener('click', () => {
    cart = [];
    customer = null;
    loyaltyRedeem = 0;
    root.querySelector('#customer-search').value = '';
    root.querySelector('#selected-customer').className = 'hidden';
    root.querySelector('#selected-customer').innerHTML = '';
    updateCart(root);
  });

  // Checkout
  root.querySelector('#checkout-btn').addEventListener('click', () => checkout(root));

  // -------------------------------------------------------------
  // Barcode Scanner Logic (USB / Keyboard Wedge)
  // -------------------------------------------------------------
  let barcodeBuffer = '';
  let lastKeyTime = Date.now();

  const handleScan = (e) => {
    if (e.target.tagName === 'TEXTAREA') return;
    const now = Date.now();
    
    if (e.key === 'Enter') {
      if (barcodeBuffer.length >= 3) {
        e.preventDefault();
        
        // Remove barcode from current input if focused
        if (e.target.tagName === 'INPUT' && e.target.id !== 'pos-search') {
          e.target.value = e.target.value.slice(0, -barcodeBuffer.length);
        }
        
        handleBarcodeScan(barcodeBuffer, results, searchInput);
      }
      barcodeBuffer = '';
      return;
    }
    
    if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      if (now - lastKeyTime > 150) {
        barcodeBuffer = '';
      }
      barcodeBuffer += e.key;
      lastKeyTime = now;
    }
  };
  
  document.addEventListener('keydown', handleScan);

  // -------------------------------------------------------------
  // Camera Barcode Scanner (html5-qrcode)
  // -------------------------------------------------------------
  root.querySelector('#camera-scan-btn')?.addEventListener('click', async () => {
    if (typeof Html5Qrcode === 'undefined') {
      try {
        toast(t('loading_camera_scanner'), 'info', 2000);
        await new Promise((resolve, reject) => {
          const script = document.createElement('script');
          script.src = 'https://unpkg.com/html5-qrcode';
          script.onload = resolve;
          script.onerror = reject;
          document.head.appendChild(script);
        });
      } catch (e) {
        toast(t('failed_to_load_camera'), 'error');
        return;
      }
    }

    let html5QrCode = null;
    const { close } = openModal({
      title: t('scan_barcode'),
      body: '<div id="qr-reader" style="width:100%;max-width:500px;margin:0 auto"></div>',
      onClose: () => {
        if (html5QrCode) html5QrCode.stop().catch(() => {});
        document.removeEventListener('keydown', handleScan);
      }
    });

    setTimeout(() => {
      html5QrCode = new Html5Qrcode("qr-reader");
      Html5Qrcode.getCameras().then(devices => {
        if (devices && devices.length) {
          let cameraId = devices[devices.length - 1].id; // usually back camera
          html5QrCode.start(
            cameraId,
            { fps: 10, qrbox: { width: 250, height: 150 } },
            (decodedText) => {
              html5QrCode.stop();
              close();
              handleBarcodeScan(decodedText, results, searchInput);
            },
            () => { /* ignore */ }
          ).catch(err => {
            close();
            toast('Camera error: ' + (err.message || 'Access Denied'), 'error');
          });
        } else {
          close();
          toast('No camera found', 'error');
        }
      }).catch(err => {
        close();
        toast(t('camera_access_denied'), 'error');
      });
    }, 200);
  });
}

function parseGS1(barcode) {
  // Saudi SFDA GS1 standard typically includes 01 (GTIN), 17 (Expiry), 10 (Batch), 21 (Serial)
  // The scanner might send ASCII 29 (\x1D) as separator, or just a continuous string.
  // We'll use a basic regex to extract AIs.
  let gtin = null;
  let batch = null;
  let expiry = null;
  
  let str = barcode.replace(/\x1D/g, '{GS}'); // normalize separator if present
  
  // Find GTIN (01) + 14 digits
  const gtinMatch = str.match(/01(\d{14})/);
  if (gtinMatch) gtin = gtinMatch[1];
  
  // Find Expiry (17) + 6 digits
  const expMatch = str.match(/17(\d{6})/);
  if (expMatch) expiry = expMatch[1];
  
  // Find Batch (10) + variable length up to separator or end (or next AI like 21)
  // This is tricky without separators. If we assume '10' is followed by batch, and then maybe '21'
  const batchMatch = str.match(/10([A-Za-z0-9\-\_]+)/);
  if (batchMatch) {
    let b = batchMatch[1];
    // if it contains '21', we might have captured the serial AI too.
    // We'll try to truncate at {GS} if present.
    if (b.includes('{GS}')) {
      b = b.split('{GS}')[0];
    } else {
      // Very naive heuristic: if '21' appears and the rest is long, split.
      // In a real robust system, the hardware scanner must send the FNC1 separator.
      const serialIdx = b.indexOf('21');
      if (serialIdx > 2) { // arbitrary, assuming batch is at least 2 chars
         b = b.substring(0, serialIdx);
      }
    }
    batch = b;
  }
  
  return { gtin, batch, expiry };
}

async function handleBarcodeScan(barcode, resultsEl, inputEl) {
  try {
    toast(`${t('scanning')} ${barcode}...`, 'info', 1000);
    
    // Parse GS1
    const gs1 = parseGS1(barcode);
    const searchQuery = gs1.gtin ? gs1.gtin : barcode;
    
    const products = await api.get(`/api/products/search?q=${encodeURIComponent(searchQuery)}&branch_id=${branchId || 0}`);
    
    // Find exact match by barcode or GTIN
    const match = products.find(p => p.barcode === searchQuery || (p.barcode && searchQuery.endsWith(p.barcode)) || (p.units && p.units.some(u => u.barcode === searchQuery || (u.barcode && searchQuery.endsWith(u.barcode)))));
    
    if (match) {
      if (Number(match.stock_base_units) <= 0) {
        toast(`${t('product')} ${match.name} ${t('is_out_of_stock')}`, 'warning');
      } else {
        // If GS1 extracted a batch, attempt to auto-select it.
        // The batch logic will be handled inside addToCart
        if (gs1.batch) {
            match.scanned_batch = gs1.batch;
        }
        addToCart(match);
        toast(`${t('added')} ${match.name} ${t('to_cart')}`, 'success', 1500);
        inputEl.value = '';
        resultsEl.classList.add('hidden');
      }
    } else {
      toast(`${t('barcode')} ${barcode} ${t('not_found')}.`, 'error');
    }
  } catch (e) {
    toast(t('error_scanning_barcode'), 'error');
  }
}

async function searchProducts(q, resultsEl, inputEl) {
  try {
    resultsEl.innerHTML = `<div style="padding:var(--sp-3) var(--sp-4);color:var(--text-secondary);font-size:var(--text-sm)">${t('searching')}</div>`;
    resultsEl.classList.remove('hidden');

    const products = await api.get(`/api/products/search?q=${encodeURIComponent(q)}&branch_id=${branchId || 0}`);

    if (!products.length) {
      resultsEl.innerHTML = `<div style="padding:var(--sp-3) var(--sp-4);color:var(--text-secondary);font-size:var(--text-sm)">${t('no_products_found')}</div>`;
      return;
    }

    resultsEl.innerHTML = products.map(p => {
      const units = p.units || [];
      const mainUnit = units[0];
      const stock = Number(p.stock_base_units);
      const outOfStock = stock === 0;
      return `
        <div class="pos-search-item ${outOfStock ? 'disabled' : ''}" data-id="${p.id}" style="${outOfStock ? 'opacity:.45;pointer-events:none' : ''}">
          <div>
            <div style="font-size:var(--text-sm);font-weight:500">${escHtml(p.name)}</div>
            <div style="font-size:var(--text-xs);color:var(--text-secondary)">
              ${escHtml(p.scientific_name || '')}
              ${p.is_prescription ? '<span class="badge badge-warning" style="margin-left:4px">Rx</span>' : ''}
            </div>
          </div>
          <div style="text-align:right">
            <div style="font-size:var(--text-sm);font-weight:500">${mainUnit ? fmt.currency(mainUnit.price) : ''}</div>
            <div style="font-size:var(--text-xs);color:${outOfStock ? 'var(--danger)' : 'var(--text-secondary)'}">
              ${fmt.stock(stock, p.units, p.base_unit_name)}
            </div>
          </div>
        </div>
      `;
    }).join('');

    resultsEl.querySelectorAll('.pos-search-item:not([style*="pointer-events:none"])').forEach((item, i) => {
      item.addEventListener('click', () => {
        addToCart(products[i]);
        resultsEl.classList.add('hidden');
        inputEl.value = '';
      });
    });
  } catch (e) {
    resultsEl.innerHTML = `<div style="padding:var(--sp-3) var(--sp-4);color:var(--danger);font-size:var(--text-sm)">${t('search_failed')}: ${escHtml(e.message || t('unknown_error'))}</div>`;
  }
}

async function searchCustomers(q, resultsEl, inputEl, root) {
  try {
    resultsEl.classList.remove('hidden');
    resultsEl.innerHTML = `<div style="padding:var(--sp-3) var(--sp-4);color:var(--text-secondary);font-size:var(--text-sm)">${t('searching')}</div>`;

    const res = await api.get(`/api/customers?q=${encodeURIComponent(q)}`);
    const customers = res.data || res;

    if (!customers.length) {
      resultsEl.innerHTML = `<div style="padding:var(--sp-3) var(--sp-4);color:var(--text-secondary);font-size:var(--text-sm)">${t('no_customers_found')}</div>`;
      return;
    }

    resultsEl.innerHTML = customers.slice(0, 8).map(c => `
      <div class="pos-search-item" data-cid="${c.id}">
        <div>
          <div style="font-size:var(--text-sm);font-weight:500">${escHtml(c.name)}</div>
          <div style="font-size:var(--text-xs);color:var(--text-secondary)">${escHtml(c.phone)}</div>
        </div>
        <div style="text-align:right">
          ${c.current_tier ? `<span class="badge badge-accent">${escHtml(c.current_tier)}</span>` : ''}
          ${c.loyalty_points > 0 ? `<div style="font-size:var(--text-xs);color:var(--text-secondary);margin-top:2px">${fmt.number(c.loyalty_points)} pts</div>` : ''}
        </div>
      </div>
    `).join('');

    resultsEl.querySelectorAll('.pos-search-item').forEach((item, i) => {
      item.addEventListener('click', () => {
        selectCustomer(customers[i], root);
        resultsEl.classList.add('hidden');
        inputEl.value = customers[i].name;
      });
    });
  } catch (e) { /* ignore */ }
}

function selectCustomer(c, root) {
  customer = c;

  const el = root.querySelector('#selected-customer');
  el.className = '';
  el.innerHTML = `
    <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:var(--radius);padding:var(--sp-3)">
      <div style="display:flex;justify-content:space-between;align-items:center">
        <div>
          <div style="font-size:var(--text-sm);font-weight:500">${escHtml(c.name)}</div>
          <div style="font-size:var(--text-xs);color:var(--text-secondary)">${escHtml(c.phone)}</div>
        </div>
        <button class="btn btn-ghost btn-sm btn-icon" id="remove-customer" aria-label="Remove customer">
          ${iconHtml('x', 14)}
        </button>
      </div>
      ${c.current_tier ? `<div style="margin-top:var(--sp-2)"><span class="badge badge-accent">${escHtml(c.current_tier)}</span> <span style="font-size:var(--text-xs);color:var(--text-secondary)">${c.current_discount_pct}% ${t('discount')}</span></div>` : ''}
      ${c.loyalty_points > 0 ? `<div style="font-size:var(--text-xs);color:var(--text-secondary);margin-top:var(--sp-1)">${fmt.number(c.loyalty_points)} ${t('loyalty_points_available')}</div>` : ''}
    </div>
  `;

  el.querySelector('#remove-customer')?.addEventListener('click', () => {
    customer = null;
    el.className = 'hidden';
    el.innerHTML = '';
    root.querySelector('#customer-search').value = '';
    root.querySelector('#loyalty-row').className = 'hidden';
    updateCart(root);
  });

  // Show loyalty row
  if (c.loyalty_points > 0) {
    const loyaltyRow = root.querySelector('#loyalty-row');
    loyaltyRow.className = '';
    root.querySelector('#loyalty-available').textContent = `${fmt.number(c.loyalty_points)} ${t('pts_available')}`;
    root.querySelector('#loyalty-input').max = c.loyalty_points;
    root.querySelector('#loyalty-input').addEventListener('input', e => {
      loyaltyRedeem = Math.min(Number(e.target.value) || 0, c.loyalty_points);
      updateCart(root);
    });
  }

  updateCart(root);
}

function addToCart(product) {
  // If we already have the item in the cart, ideally we group by product + currently selected unit.
  // But since the cashier might change the unit, we just add it or increment if the first unit matches.
  const firstUnitId = product.units?.[0]?.id || null;
  
  // Find matching batch id
  let matchedBatchId = null;
  let batchLocked = false;
  
  if (product.scanned_batch && product.batches) {
    const foundBatch = product.batches.find(b => b.batch_number === product.scanned_batch);
    if (foundBatch) {
      matchedBatchId = foundBatch.id;
      batchLocked = true;
    } else {
      toast(`${t('scanned_batch')} ${product.scanned_batch} ${t('not_found_in_stock')}`, 'warning');
    }
  }

  const existing = cart.find(i => i.product_id === product.id && i.unit_id === firstUnitId && i.batch_id === matchedBatchId);

  if (existing) {
    existing.quantity++;
  } else {
    let availableUnits = [];
    if (product.units && product.units.length > 0) {
      availableUnits = [...product.units];
      const hasBaseUnit = availableUnits.some(u => Number(u.conversion_factor) === 1);
      if (!hasBaseUnit) {
        // Find smallest unit to derive price
        const baseUnitRef = availableUnits.reduce((min, curr) => Number(curr.conversion_factor) < Number(min.conversion_factor) ? curr : min, availableUnits[0]);
        const basePrice = Number(baseUnitRef.price) / Number(baseUnitRef.conversion_factor);
        availableUnits.unshift({
          id: null,
          name: product.base_unit_name || t('base_unit'),
          price: basePrice,
          conversion_factor: 1
        });
      }
    } else {
      availableUnits = [{ id: null, name: product.base_unit_name || t('base_unit'), price: 0, conversion_factor: 1 }];
    }
    
    const unit = availableUnits[0];

    cart.push({
      product_id:   product.id,
      product_name: product.name,
      unit_id:      unit.id || null,
      unit_name:    unit.name,
      unit_price:   Number(unit.price || 0),
      conversion_factor: Number(unit.conversion_factor || 1),
      quantity:     1,
      discount_amount: 0,
      batch_id:     matchedBatchId,
      batch_locked: batchLocked,
      available_batches: product.batches || [],
      available_units: availableUnits
    });
  }

  const root = document.getElementById('page-root');
  updateCart(root);
}

function updateCart(root) {
  const cartEl = root.querySelector('#cart-items');
  const countEl = root.querySelector('#cart-count');
  const checkoutBtn = root.querySelector('#checkout-btn');

  if (cart.length === 0) {
    cartEl.innerHTML = `
      <div class="empty-state" style="padding:var(--sp-10)">
        <div class="empty-state-icon">${iconHtml('shopping-cart', 28)}</div>
        <div class="empty-state-title">Cart is empty</div>
        <p>Search for a product to add it.</p>
      </div>
    `;
    countEl.textContent = '0 items';
    checkoutBtn.disabled = true;
    updateTotals(root, 0, 0, 0);
    return;
  }

  countEl.textContent = `${cart.length} item${cart.length !== 1 ? 's' : ''}`;
  checkoutBtn.disabled = false;

  cartEl.innerHTML = cart.map((item, idx) => `
    <div class="pos-cart-item">
      <div class="pos-cart-item-info">
        <div class="pos-cart-item-name">${escHtml(item.product_name)}</div>
        <div class="pos-cart-item-sub">
          ${item.available_units && item.available_units.length > 1 ? `
            <select class="input" style="padding: 2px 6px; font-size: 12px; height: auto; display: inline-block; width: auto; margin-top: 4px;" data-action="change-unit" data-idx="${idx}">
              ${item.available_units.map((u, uIdx) => `
                <option value="${uIdx}" ${u.id === item.unit_id && u.name === item.unit_name ? 'selected' : ''}>
                  ${escHtml(u.name)} &middot; ${fmt.currency(u.price)}
                </option>
              `).join('')}
            </select>
          ` : `
            ${escHtml(item.unit_name)} &middot; ${fmt.currency(item.unit_price)} each
          `}
          
          ${item.available_batches && item.available_batches.length > 0 ? `
            <select class="input" style="padding: 2px 6px; font-size: 12px; height: auto; display: inline-block; width: auto; margin-top: 4px; margin-left: 4px;" data-action="change-batch" data-idx="${idx}" ${item.batch_locked ? 'disabled' : ''}>
              <option value="">${t('auto_select_batch')}</option>
              ${item.available_batches.map(b => `
                <option value="${b.id}" ${b.id === item.batch_id ? 'selected' : ''}>
                  B: ${escHtml(b.batch_number)} (Exp: ${fmt.date(b.expiry_date)})
                </option>
              `).join('')}
            </select>
          ` : ''}
        </div>
      </div>
      <div class="qty-control">
        <button class="qty-btn" data-action="dec" data-idx="${idx}">-</button>
        <span class="qty-value">${item.quantity}</span>
        <button class="qty-btn" data-action="inc" data-idx="${idx}">+</button>
      </div>
      <div style="width:80px;text-align:right;font-size:var(--text-sm);font-weight:500">
        ${fmt.currency(item.unit_price * item.quantity)}
      </div>
      <button class="btn btn-ghost btn-icon btn-sm" data-action="remove" data-idx="${idx}" aria-label="Remove">
        ${iconHtml('trash-2', 14)}
      </button>
    </div>
  `).join('');

  cartEl.querySelectorAll('button[data-action]').forEach(btn => {
    btn.addEventListener('click', () => {
      const idx = Number(btn.dataset.idx);
      if (btn.dataset.action === 'inc') cart[idx].quantity++;
      else if (btn.dataset.action === 'dec') {
        if (cart[idx].quantity <= 1) cart.splice(idx, 1);
        else cart[idx].quantity--;
      } else if (btn.dataset.action === 'remove') {
        cart.splice(idx, 1);
      }
      updateCart(root);
    });
  });

  cartEl.querySelectorAll('select[data-action="change-unit"]').forEach(select => {
    select.addEventListener('change', (e) => {
      const idx = Number(select.dataset.idx);
      const unit = cart[idx].available_units[select.value];
      cart[idx].unit_id = unit.id || null;
      cart[idx].unit_name = unit.name;
      cart[idx].unit_price = Number(unit.price || 0);
      cart[idx].conversion_factor = Number(unit.conversion_factor || 1);
      
      // Merge with an existing item of the same unit if it exists, otherwise just update
      const existingIdx = cart.findIndex((i, iIdx) => iIdx !== idx && i.product_id === cart[idx].product_id && i.unit_id === cart[idx].unit_id && i.batch_id === cart[idx].batch_id);
      if (existingIdx !== -1) {
        cart[existingIdx].quantity += cart[idx].quantity;
        cart.splice(idx, 1);
      }
      
      updateCart(root);
    });
  });

  cartEl.querySelectorAll('select[data-action="change-batch"]').forEach(select => {
    select.addEventListener('change', (e) => {
      const idx = Number(select.dataset.idx);
      cart[idx].batch_id = select.value ? Number(select.value) : null;
      
      // Merge with an existing item of the same unit and batch if it exists
      const existingIdx = cart.findIndex((i, iIdx) => iIdx !== idx && i.product_id === cart[idx].product_id && i.unit_id === cart[idx].unit_id && i.batch_id === cart[idx].batch_id);
      if (existingIdx !== -1) {
        cart[existingIdx].quantity += cart[idx].quantity;
        cart.splice(idx, 1);
      }
      
      updateCart(root);
    });
  });

  // Compute totals
  const subtotal = cart.reduce((sum, i) => sum + i.unit_price * i.quantity, 0);
  const discountPct = customer?.current_discount_pct || 0;
  const discount = subtotal * (discountPct / 100);
  updateTotals(root, subtotal, discount, loyaltyRedeem);
}

function updateTotals(root, subtotal, discount, loyalty) {
  const total = Math.max(0, subtotal - discount - loyalty);
  root.querySelector('#t-subtotal').textContent = fmt.currency(subtotal);
  root.querySelector('#t-discount').textContent = discount > 0 ? `-${fmt.currency(discount)}` : '-';
  root.querySelector('#t-loyalty').textContent  = loyalty > 0  ? `-${fmt.currency(loyalty)}` : '-';
  root.querySelector('#t-total').textContent    = fmt.currency(total);
}

async function checkout(root) {
  if (cart.length === 0) return;

  const method    = root.querySelector('#pay-method').value;
  const subtotal  = cart.reduce((s, i) => s + i.unit_price * i.quantity, 0);
  const discount  = subtotal * ((customer?.current_discount_pct || 0) / 100);
  const total     = Math.max(0, subtotal - discount - loyaltyRedeem);

  // Build payments array
  let payments = [{ method, amount: total }];

  const payload = {
    branch_id:      Number(branchId),
    customer_id:    customer?.id || null,
    loyalty_redeem: loyaltyRedeem,
    items: cart.map(i => ({
      product_id:     i.product_id,
      unit_id:        i.unit_id,
      quantity:       i.quantity,
      unit_price:     i.unit_price,
      discount_amount: i.discount_amount,
      // batch_id resolved by FEFO server-side — leave null here
      batch_id: i.batch_id,
    })),
    payments,
  };

  const btn = root.querySelector('#checkout-btn');
  btn.disabled = true;
  btn.innerHTML = `${iconHtml('loader', 16)} ${t('processing')}...`;

  try {
    const sale = await api.post('/api/sales', payload);
    toast(`${t('sale')} ${sale.invoice_number || ''} ${t('completed')}.`, 'success');
    printReceipt(sale);
    // Clear
    cart = [];
    customer = null;
    loyaltyRedeem = 0;
    root.querySelector('#customer-search').value = '';
    root.querySelector('#selected-customer').className = 'hidden';
    root.querySelector('#selected-customer').innerHTML = '';
    root.querySelector('#loyalty-row').className = 'hidden';
    updateCart(root);
  } catch (e) {
    toast(e.message || t('sale_failed'), 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = `${iconHtml('check', 18)} ${t('complete_sale')}`;
  }
}

function printReceipt(sale) {
  // Thermal 80mm receipt style (approx 300px width)
  const w = window.open('', '_blank', 'width=340,height=600');
  if (!w) return;
  const items = (sale.items || []).map(i =>
    `<tr>
      <td style="padding:4px 0">${escHtml(i.product_name)}<br><small style="color:#555">${i.quantity} × ${fmt.currency(i.unit_price)}</small></td>
      <td style="text-align:right;padding:4px 0">${fmt.currency(i.subtotal)}</td>
     </tr>`
  ).join('');

  w.document.write(`<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${t('receipt')} ${escHtml(sale.invoice_number || '')}</title>
    <style>
      body { font-family: 'Courier New', Courier, monospace; font-size: 13px; max-width: 100%; margin: 0 auto; padding: 16px; color: #000; direction: ${getLang() === 'ar' ? 'rtl' : 'ltr'}; }
      table { width: 100%; border-collapse: collapse; margin: 8px 0; }
      td { vertical-align: top; }
      hr { border: none; border-top: 1px dashed #000; margin: 12px 0; }
      .text-center { text-align: center; }
      .text-right { text-align: ${getLang() === 'ar' ? 'left' : 'right'}; }
      .bold { font-weight: bold; }
      .total-row { font-size: 15px; font-weight: bold; border-top: 1px dashed #000; padding-top: 8px; }
      @media print { body { padding: 0; max-width: 100%; width: 100%; } @page { margin: 0.5cm; } }
    </style></head><body>
    <div class="text-center">
      <h2 style="margin:0;font-size:20px;letter-spacing:1px">PHARMA</h2>
      <div style="margin-top:4px;font-size:12px;color:#333">${t('receipt')} #${escHtml(sale.invoice_number || '')}</div>
      <div style="font-size:12px;color:#333">${fmt.datetime(sale.created_at)}</div>
    </div>
    <hr>
    <table>
      <thead><tr><th style="text-align:${getLang() === 'ar' ? 'right' : 'left'};border-bottom:1px solid #000;padding-bottom:4px">${t('item')}</th><th style="text-align:${getLang() === 'ar' ? 'left' : 'right'};border-bottom:1px solid #000;padding-bottom:4px">${t('total')}</th></tr></thead>
      <tbody>${items}</tbody>
    </table>
    <table>
      <tr><td>${t('subtotal')}</td><td class="text-right">${fmt.currency(sale.subtotal)}</td></tr>
      ${sale.discount_amount > 0 ? `<tr><td>${t('discount')}</td><td class="text-right">-${fmt.currency(sale.discount_amount)}</td></tr>` : ''}
      ${sale.loyalty_redeem > 0 ? `<tr><td>${t('loyalty_points')}</td><td class="text-right">-${fmt.currency(sale.loyalty_redeem)}</td></tr>` : ''}
      <tr><td colspan="2"><div class="total-row" style="display:flex;justify-content:space-between"><span>${t('total')}</span><span>${fmt.currency(sale.total)}</span></div></td></tr>
    </table>
    <hr>
    <div class="text-center">
      <div>${t('thank_you_visit')}</div>
    </div>
    <script>window.onload = function() { window.print(); setTimeout(()=>window.close(), 500); };<\/script></body></html>`);
  w.document.close();
}

