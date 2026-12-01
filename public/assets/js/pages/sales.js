/**
 * Sales (Invoice history) page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, toast, openModal, renderPagination, showLoading, showEmptyState, badge, confirm } from '../ui.js?v=38';
import { t, getLang } from '../i18n.js?v=38';
import { store } from '../store.js?v=38';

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
        <h1 class="page-title">${t('sales_history')}</h1>
        <p class="page-subtitle">${t('view_past_transactions')}</p>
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
              <th>${t('branch')}</th>
              <th>${t('amount')}</th>
              <th>${t('status')}</th>
              <th>${t('time')}</th>
              <th style="width:40px"></th>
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
    const res = await api.get(`/api/sales?page=${state.page}${qParam}`);
    state.data = res.data || [];
    state.total = res.total || 0;
    const pages = Math.ceil(state.total / 50);

    if (state.data.length === 0) {
      showEmptyState(tbody, {
        title: 'No sales found',
        message: 'Sales processed through POS will appear here.',
        colspan: 6
      });
    } else {
      tbody.innerHTML = state.data.map((s, i) => `
        <tr>
          <td><span class="font-medium" style="font-family:monospace">${escHtml(s.invoice_number)}</span></td>
          <td>${escHtml(s.customer_name || 'Walk-in customer')}</td>
          <td class="font-medium">${fmt.currency(s.total)}</td>
          <td>${badge(s.status)}</td>
          <td class="text-xs text-secondary">${fmt.datetime(s.created_at)}</td>
          <td>
            <button class="btn btn-ghost btn-icon btn-sm view-btn" data-idx="${i}" aria-label="View">
              ${iconHtml('eye', 14)}
            </button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.view-btn').forEach(btn => {
        btn.addEventListener('click', () => showSaleDetails(root, state.data[btn.dataset.idx].id));
      });
    }

    renderPagination(root.querySelector('#pagination'), { page: state.page, pages, total: state.total }, p => {
      state.page = p;
      load(root);
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Failed to load sales.</td></tr>`;
    toast('Failed to load sales.', 'error');
  }
}

async function showSaleDetails(root, saleId) {
  try {
    const sale = await api.get(`/api/sales/${saleId}`);

    const canCancel = ['completed', 'partially_refunded'].includes(sale.status) && store.can('sales.cancel');
    const canRefund = ['completed', 'partially_refunded'].includes(sale.status) && store.can('sales.refund');

    let footer = `<div style="display:flex; flex-wrap:wrap; gap:8px; width:100%; justify-content:space-between; align-items:center;">`;
    
    // Left side (Close)
    footer += `<div style="display:flex; gap:8px;">`;
    footer += `<button class="btn btn-secondary" id="close-modal">${t('close')}</button>`;
    footer += `</div>`;

    // Right side (Actions)
    footer += `<div style="display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end">`;
    footer += `<button class="btn btn-primary" id="print-btn">${iconHtml('printer', 16)} Receipt</button>`;
    footer += `<button class="btn btn-secondary" id="a4-print-btn">${iconHtml('printer', 16)} A4 Invoice</button>`;
    if (canRefund) footer += `<button class="btn btn-secondary" id="refund-btn">Refund Items</button>`;
    if (canCancel) footer += `<button class="btn btn-danger" id="cancel-btn">Cancel Sale</button>`;
    footer += `</div>`;
    
    footer += `</div>`;

    const { close, backdrop } = openModal({
      title: `Sale ${sale.invoice_number}`,
      size: 'md',
      body: `
        <div class="flex-col gap-4">
          <div class="grid-2" style="background:var(--gray-50);padding:var(--sp-3);border-radius:var(--radius);border:1px solid var(--border)">
            <div>
              <div class="text-xs text-secondary mb-1">Customer</div>
              <div class="font-medium">${escHtml(sale.customer_name || 'Walk-in')}</div>
            </div>
            <div>
              <div class="text-xs text-secondary mb-1">Date</div>
              <div class="text-sm">${fmt.datetime(sale.created_at)}</div>
            </div>
            <div>
              <div class="text-xs text-secondary mb-1">Status</div>
              <div>${badge(sale.status)}</div>
            </div>
            <div>
              <div class="text-xs text-secondary mb-1">Branch</div>
              <div class="text-sm">${escHtml(sale.branch_name || 'Main')}</div>
            </div>
          </div>

          <div>
            <div class="font-medium mb-2">Items</div>
            <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
              <table style="margin:0">
                <thead style="background:var(--gray-50)">
                  <tr>
                    <th>Item</th>
                    <th style="text-align:right">Qty</th>
                    <th style="text-align:right">Price</th>
                    <th style="text-align:right">Total</th>
                  </tr>
                </thead>
                <tbody>
                  ${sale.items.map(i => `
                    <tr>
                      <td>
                        <div class="text-sm font-medium">${escHtml(i.product_name)}</div>
                        <div class="text-xs text-secondary">${escHtml(i.unit_name)} &middot; Batch: ${escHtml(i.batch_number || '-')}</div>
                      </td>
                      <td style="text-align:right">${i.quantity}</td>
                      <td style="text-align:right">${fmt.currency(i.unit_price)}</td>
                      <td style="text-align:right">${fmt.currency(i.subtotal)}</td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </div>

          <div style="margin-left:auto;width:240px;display:flex;flex-direction:column;gap:var(--sp-1);font-size:var(--text-sm)">
            <div class="flex justify-between text-secondary"><span>Subtotal</span><span>${fmt.currency(sale.subtotal)}</span></div>
            ${sale.discount_amount > 0 ? `<div class="flex justify-between text-success"><span>Discount</span><span>-${fmt.currency(sale.discount_amount)}</span></div>` : ''}
            ${sale.loyalty_points_redeemed > 0 ? `<div class="flex justify-between text-success"><span>Loyalty</span><span>-${fmt.currency(sale.loyalty_points_redeemed)} pts</span></div>` : ''}
            <div class="flex justify-between font-medium mt-2 pt-2" style="border-top:1px solid var(--border);font-size:var(--text-base)">
              <span>Total</span><span>${fmt.currency(sale.total)}</span>
            </div>
          </div>
        </div>
      `,
      footer,
    });

    backdrop.querySelector('#close-modal')?.addEventListener('click', close);
    backdrop.querySelector('#print-btn')?.addEventListener('click', () => printReceipt(sale));
      backdrop.querySelector('#a4-print-btn')?.addEventListener('click', () => printInvoice(sale));

    if (canCancel) {
      backdrop.querySelector('#cancel-btn')?.addEventListener('click', async () => {
        if (await confirm({ title: 'Cancel Sale', message: 'This will revert inventory and cancel payments. Proceed?', danger: true })) {
          try {
            await api.post(`/api/sales/${saleId}/cancel`);
            toast('Sale cancelled successfully.', 'success');
            close();
            load(root);
          } catch (e) {
            toast(e.message || 'Failed to cancel sale.', 'error');
          }
        }
      });
    }

    if (canRefund) {
      backdrop.querySelector('#refund-btn')?.addEventListener('click', () => {
        close();
        showRefundForm(root, sale);
      });
    }

  } catch (e) {
    toast('Failed to load sale details.', 'error');
  }
}

function showRefundForm(root, sale) {
  const { close, backdrop } = openModal({
    title: `Refund Sale ${sale.invoice_number}`,
    size: 'md',
    body: `
      <form id="refund-form">
        <p class="text-sm text-secondary mb-4">Select the quantities to refund to inventory.</p>
        <div style="border:1px solid var(--border);border-radius:var(--radius);overflow:hidden">
          <table style="margin:0">
            <thead style="background:var(--gray-50)">
              <tr>
                <th>Item</th>
                <th style="text-align:right">Max</th>
                <th style="text-align:right">Refund Qty</th>
              </tr>
            </thead>
            <tbody>
              ${sale.items.map((i, idx) => `
                <tr>
                  <td>
                    <div class="text-sm font-medium">${escHtml(i.product_name)}</div>
                  </td>
                  <td style="text-align:right" class="text-secondary">${i.quantity}</td>
                  <td style="text-align:right;width:100px">
                    <input type="number" class="input refund-qty" min="0" max="${i.quantity}" value="0" data-id="${i.id}" style="text-align:right;padding:0 var(--sp-2)">
                  </td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </form>
    `,
    footer: `
      <button class="btn btn-secondary" id="r-cancel">Cancel</button>
      <button class="btn btn-primary" id="r-submit">Process Refund</button>
    `
  });

  backdrop.querySelector('#r-cancel').addEventListener('click', close);
  backdrop.querySelector('#r-submit').addEventListener('click', async () => {
    const itemsToRefund = [];
    backdrop.querySelectorAll('.refund-qty').forEach(inp => {
      const qty = Number(inp.value);
      if (qty > 0) itemsToRefund.push({ sale_item_id: Number(inp.dataset.id), quantity: qty });
    });

    if (itemsToRefund.length === 0) {
      toast('Please enter a quantity greater than zero for at least one item.', 'error');
      return;
    }

    try {
      await api.post(`/api/sales/${sale.id}/refund`, { items: itemsToRefund });
      toast('Refund processed successfully.', 'success');
      close();
      load(root);
    } catch (e) {
      toast(e.message || 'Failed to process refund.', 'error');
    }
  });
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



function printInvoice(sale) {
  const w = window.open('', '_blank', 'width=800,height=900');
  if (!w) return;
  const items = (sale.items || []).map(i =>
    `<tr>
      <td style="padding:10px; border:1px solid #ccc;">${escHtml(i.product_name)}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:center;">${i.quantity}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:right;">${fmt.currency(i.unit_price)}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:right;">${fmt.currency(i.subtotal)}</td>
     </tr>`
  ).join('');

  w.document.write(`<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${t('invoice')} ${escHtml(sale.invoice_number || '')}</title>
    <style>
      body { font-family: Arial, sans-serif; font-size: 14px; max-width: 800px; margin: 0 auto; padding: 40px; color: #333; direction: ${getLang() === 'ar' ? 'rtl' : 'ltr'}; }
      .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0056b3; padding-bottom: 20px; margin-bottom: 30px; }
      .header h1 { margin: 0; color: #0056b3; font-size: 32px; }
      .invoice-details { margin-bottom: 40px; display: flex; justify-content: space-between; }
      table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
      th { background-color: #f8f9fa; padding: 12px; border: 1px solid #ccc; text-align: ${getLang() === 'ar' ? 'right' : 'left'}; }
      .total-section { width: 300px; margin-left: auto; margin-right: ${getLang() === 'ar' ? 'auto' : '0'}; border: 1px solid #ccc; padding: 20px; border-radius: 4px; }
      .total-row { display: flex; justify-content: space-between; margin-bottom: 10px; }
      .total-row.grand-total { font-size: 18px; font-weight: bold; border-top: 2px solid #eee; padding-top: 10px; margin-top: 10px; }
      @media print { body { padding: 0; max-width: 100%; width: 100%; } }
    </style></head><body>
    <div class="header">
      <div>
        <h1>PHARMA INC.</h1>
        <p>123 Medical Street, Health City<br>Phone: +1 234 567 890</p>
      </div>
      <div style="text-align:${getLang() === 'ar' ? 'left' : 'right'}">
        <h2 style="margin:0; color:#555; font-size: 28px;">${t('invoice')}</h2>
        <p>#${escHtml(sale.invoice_number || '')}</p>
      </div>
    </div>
    <div class="invoice-details">
      <div>
        <strong>${t('customer')}:</strong><br>
        ${sale.customer_name ? escHtml(sale.customer_name) : t('walk_in_customer')}
      </div>
      <div style="text-align:${getLang() === 'ar' ? 'left' : 'right'}">
        <strong>${t('date')}:</strong><br>
        ${fmt.datetime(sale.created_at)}
      </div>
    </div>
    <table>
      <thead>
        <tr>
          <th>${t('item')}</th>
          <th style="text-align:center">${t('quantity')}</th>
          <th style="text-align:right">${t('unit_price')}</th>
          <th style="text-align:right">${t('total')}</th>
        </tr>
      </thead>
      <tbody>${items}</tbody>
    </table>
    <div class="total-section">
      <div class="total-row"><span>${t('subtotal')}</span><span>${fmt.currency(sale.subtotal)}</span></div>
      ${sale.discount_amount > 0 ? `<div class="total-row"><span>${t('discount')}</span><span>-${fmt.currency(sale.discount_amount)}</span></div>` : ''}
      ${sale.loyalty_redeem > 0 ? `<div class="total-row"><span>${t('loyalty_points')}</span><span>-${fmt.currency(sale.loyalty_redeem)}</span></div>` : ''}
      <div class="total-row grand-total"><span>${t('total')}</span><span>${fmt.currency(sale.total)}</span></div>
    </div>
    <div style="margin-top: 50px; text-align: center; color: #777; border-top: 1px solid #eee; padding-top: 20px;">
      ${t('thank_you_visit')}
    </div>
    <script>window.onload = function() { window.print(); setTimeout(()=>window.close(), 500); };<\/script></body></html>`);
  w.document.close();
}

