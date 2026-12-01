/**
 * Reports & Analytics page.
 */
import { api } from '../api.js?v=38';
import { fmt, iconHtml, escHtml, showLoading, showEmptyState } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

let state = {
  tab: 'sales', // sales, financial, inventory, customers
  from: (() => { const d = new Date(); d.setDate(1); return d.toISOString().split('T')[0]; })(),
  to: new Date().toISOString().split('T')[0],
  branchId: 0,
  branches: [],
};

export async function render(root) {
  try {
    const res = await api.get('/api/settings');
    state.branches = res.branches || [];
  } catch(e) {}

  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('reports')}</h1>
        <p class="page-subtitle">${t('view_business_reports')}</p>
      </div>
      <button class="btn btn-secondary" id="export-btn">
        ${iconHtml('download', 16)} ${t('export_csv')}
      </button>
    </div>

    <div class="toolbar" style="border-bottom:1px solid var(--border);padding-bottom:0;margin-bottom:var(--sp-5);gap:var(--sp-4)">
      <button class="nav-link tab-link active" data-tab="sales" style="width:auto;border-radius:0;border-bottom:2px solid var(--accent);padding-bottom:10px;font-weight:500;color:var(--text-primary)">
        ${t('sales')}
      </button>
      <button class="nav-link tab-link" data-tab="financial" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('financial_pl')}
      </button>
      <button class="nav-link tab-link" data-tab="inventory" style="width:auto;border-radius:0;border-bottom:2px solid transparent;padding-bottom:10px">
        ${t('inventory_value')}
      </button>
    </div>

    <div class="toolbar" id="report-filters">
      <input type="date" class="input" id="from-filter" value="${state.from}" style="width:140px">
      <span class="text-secondary text-sm">${t('to')}</span>
      <input type="date" class="input" id="to-filter" value="${state.to}" style="width:140px">
      ${state.branches.length > 1 ? `
        <select class="select" id="branch-filter" style="width:180px;margin-left:8px">
          <option value="0">${t('all_branches')}</option>
          ${state.branches.map(b => `<option value="${b.id}">${escHtml(b.name)}</option>`).join('')}
        </select>
      ` : ''}
      <button class="btn btn-secondary" id="run-report-btn" style="margin-left:var(--sp-2)">${t('generate')}</button>
    </div>

    <div id="report-content" style="margin-top:var(--sp-5)"></div>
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
      
      // Hide date filters for inventory report
      root.querySelector('#from-filter').style.display = state.tab === 'inventory' ? 'none' : '';
      root.querySelector('#to-filter').style.display = state.tab === 'inventory' ? 'none' : '';
      root.querySelector('.text-secondary.text-sm').style.display = state.tab === 'inventory' ? 'none' : '';
      
      load(root);
    });
  });

  root.querySelector('#run-report-btn').addEventListener('click', () => {
    state.from = root.querySelector('#from-filter').value;
    state.to = root.querySelector('#to-filter').value;
    const branchSelect = root.querySelector('#branch-filter');
    if (branchSelect) state.branchId = Number(branchSelect.value);
    load(root);
  });

  root.querySelector('#export-btn').addEventListener('click', async () => {
    try {
      const q = new URLSearchParams({ from: state.from, to: state.to, branch_id: state.branchId }).toString();
      const res = await api.get(`/api/reports/${state.tab}?${q}`);
      let csv = '';
      
      if (state.tab === 'sales') {
        csv = 'Period,Orders,Revenue,Discounts\n' + (res.series || []).map(s => `${s.period},${s.orders},${s.revenue},${s.discounts}`).join('\n');
      } else if (state.tab === 'inventory') {
        csv = 'Product,Barcode,Batch,Expiry,Quantity,Value\n' + (res.data || []).map(i => `"${i.product_name}",${i.barcode},${i.batch_number},${i.expiry_date},${i.quantity},${i.stock_value}`).join('\n');
      } else if (state.tab === 'customers') {
        csv = 'Name,Phone,Orders,Spending,Points\n' + (res.top_customers || []).map(c => `"${c.name}",${c.phone},${c.order_count},${c.period_spending},${c.loyalty_points}`).join('\n');
      } else if (state.tab === 'financial') {
        csv = 'Category,Total\nRevenue,' + res.revenue + '\nCOGS,' + res.cogs + '\nGross Profit,' + res.gross_profit + '\nTotal Expenses,' + res.expenses + '\nNet Profit,' + res.net_profit;
      }
      
      const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' }); // BOM for Excel UTF-8
      const link = document.createElement("a");
      const url = URL.createObjectURL(blob);
      link.setAttribute("href", url);
      link.setAttribute("download", `report_${state.tab}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      toast(t('export_csv') + ' ' + t('completed'), 'success');
    } catch(e) {
      toast(t('failed_to_queue_export'), 'error');
    }
  });

  load(root);
}

async function load(root) {
  const content = root.querySelector('#report-content');
  content.innerHTML = `<div style="padding:var(--sp-12);text-align:center"><div class="skeleton" style="height:200px;width:100%;border-radius:var(--radius)"></div></div>`;

  try {
    const q = new URLSearchParams({ from: state.from, to: state.to, branch_id: state.branchId }).toString();
    const data = await api.get(`/api/reports/${state.tab}?${q}`);

    if (state.tab === 'sales') renderSales(content, data);
    else if (state.tab === 'financial') renderFinancial(content, data);
    else if (state.tab === 'inventory') renderInventory(content, data);

  } catch (e) {
    content.innerHTML = `<div class="alert alert-danger">${t('failed_to_load_report')}</div>`;
    toast(t('failed_to_load_report_data'), 'error');
  }
}

function renderSales(content, data) {
  const summary = data.summary || { revenue: 0, orders: 0, discounts: 0 };
  const top = data.top_products || [];
  
  content.innerHTML = `
    <div class="grid-3" style="margin-bottom:var(--sp-6)">
      <div class="stat-card">
        <div class="stat-label">${t('total_revenue')}</div>
        <div class="stat-value">${fmt.currency(summary.revenue)}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">${t('orders')}</div>
        <div class="stat-value">${fmt.number(summary.orders)}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">${t('discounts_given')}</div>
        <div class="stat-value text-success">${fmt.currency(summary.discounts)}</div>
      </div>
    </div>
    
    <div class="card">
      <div class="card-header"><span class="card-title">${t('top_products')}</span></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>${t('product')}</th><th style="text-align:right">${t('units_sold')}</th><th style="text-align:right">${t('revenue')}</th></tr></thead>
          <tbody>
            ${top.length === 0 ? `<tr><td colspan="3" class="text-secondary text-sm text-center py-4">${t('no_sales_in_period')}</td></tr>` : ''}
            ${top.map(p => `<tr><td>${escHtml(p.product_name)}</td><td style="text-align:right">${fmt.number(p.units_sold)}</td><td style="text-align:right">${fmt.currency(p.revenue)}</td></tr>`).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

function renderFinancial(content, data) {
  content.innerHTML = `
    <div class="grid-3" style="margin-bottom:var(--sp-6)">
      <div class="stat-card">
        <div class="stat-label">${t('gross_revenue')}</div>
        <div class="stat-value">${fmt.currency(data.revenue)}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">${t('cost_of_goods_sold')}</div>
        <div class="stat-value text-danger">-${fmt.currency(data.cogs)}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">${t('gross_profit')}</div>
        <div class="stat-value text-success">${fmt.currency(data.gross_profit)}</div>
        <div class="stat-sub">${t('margin')}: ${data.gross_margin_pct}%</div>
      </div>
    </div>
    
    <div class="grid-2">
      <div class="card">
        <div class="card-header"><span class="card-title">${t('net_profit')}</span></div>
        <div class="card-body" style="text-align:center;padding:var(--sp-10) var(--sp-6)">
          <div style="font-size:36px;font-weight:600;color:${data.net_profit >= 0 ? 'var(--success)' : 'var(--danger)'}">
            ${fmt.currency(data.net_profit)}
          </div>
          <p class="text-secondary mt-2">${t('after_deducting_all_expenses')}</p>
        </div>
      </div>
      
      <div class="card">
        <div class="card-header"><span class="card-title">${t('expenses_breakdown')}</span></div>
        <div class="table-wrap">
          <table>
            <tbody>
              ${(data.expenses_by_cat || []).length === 0 ? `<tr><td colspan="2" class="text-secondary text-sm text-center py-4">${t('no_expenses_recorded')}</td></tr>` : ''}
              ${(data.expenses_by_cat || []).map(e => `<tr><td>${e.category}</td><td style="text-align:right">${fmt.currency(e.total)}</td></tr>`).join('')}
              <tr style="border-top:2px solid var(--border);font-weight:500">
                <td>${t('total_expenses')}</td><td style="text-align:right;color:var(--danger)">-${fmt.currency(data.expenses)}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function renderInventory(content, data) {
  content.innerHTML = `
    <div class="stat-card" style="margin-bottom:var(--sp-6);max-width:300px">
      <div class="stat-label">${t('total_inventory_value')}</div>
      <div class="stat-value">${fmt.currency(data.total_stock_value)}</div>
    </div>
    
    <div class="card">
      <div class="card-header"><span class="card-title">${t('stock_valuation_by_product')}</span></div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>${t('product')}</th>
              <th>${t('batch')}</th>
              <th>${t('branch')}</th>
              <th style="text-align:right">${t('qty')}</th>
              <th style="text-align:right">${t('cost_unit')}</th>
              <th style="text-align:right">${t('total_value')}</th>
            </tr>
          </thead>
          <tbody>
            ${(data.data || []).length === 0 ? `<tr><td colspan="6" class="text-secondary text-sm text-center py-4">${t('no_stock_data_available')}</td></tr>` : ''}
            ${(data.data || []).map(i => `
              <tr>
                <td>${i.product_name}</td>
                <td><span class="text-xs" style="font-family:monospace">${i.batch_number}</span></td>
                <td><span class="text-xs text-secondary">${i.branch_name}</span></td>
                <td style="text-align:right">${i.quantity}</td>
                <td style="text-align:right" class="text-secondary">${fmt.currency(i.purchase_price)}</td>
                <td style="text-align:right" class="font-medium">${fmt.currency(i.stock_value)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    </div>
  `;
}

