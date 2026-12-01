/**
 * Dashboard page.
 */
import { api } from '../api.js?v=38';
import { fmt, badge, iconHtml, escHtml, toast } from '../ui.js?v=38';
import { t } from '../i18n.js?v=38';

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">${t('dashboard')}</h1>
        <p class="page-subtitle">${t('todays_performance')}</p>
      </div>
    </div>

    <div class="stat-grid" id="stat-grid">
      ${[...Array(6)].map(() => `
        <div class="stat-card">
          <div class="skeleton" style="height:12px;width:50%;margin-bottom:8px"></div>
          <div class="skeleton" style="height:28px;width:70%"></div>
        </div>
      `).join('')}
    </div>
    
    <!-- Charts Grid -->
    <div style="display:grid;grid-template-columns:minmax(0, 2fr) minmax(0, 1fr);gap:var(--sp-4);margin-top:var(--sp-4)">
      
      <!-- Area Chart: Revenue vs Expenses -->
      <div class="card">
        <div class="card-header" style="border-bottom:none;padding-bottom:0">
          <div>
            <span class="card-title">${t('revenue_expenses')}</span>
            <div style="font-size:12px;color:var(--text-secondary);margin-top:4px">${t('revenue_expenses_sub')}</div>
          </div>
        </div>
        <div class="card-body" style="padding:var(--sp-4)">
          <div class="chart-container" style="height: 320px;position:relative;width:100%">
            <canvas id="revenueChart"></canvas>
          </div>
        </div>
      </div>
      
      <!-- Doughnut Chart: Top Categories -->
      <div class="card">
        <div class="card-header" style="border-bottom:none;padding-bottom:0">
          <span class="card-title">${t('top_categories')}</span>
          <div style="font-size:12px;color:var(--text-secondary);margin-top:4px">${t('last_30_days')}</div>
        </div>
        <div class="card-body" style="padding:var(--sp-4);position:relative;display:flex;align-items:center;justify-content:center">
          <div class="chart-container" style="height: 280px;position:relative;width:100%">
            <canvas id="categoryChart"></canvas>
          </div>
          <!-- Center Text inside Doughnut -->
          <div id="doughnut-center" style="position:absolute;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none;">
             <span style="font-size:24px;font-weight:700;color:var(--text-primary)" id="doughnut-total"></span>
             <span style="font-size:12px;color:var(--text-secondary)">${t('categories')}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Two-column grid -->
    <div style="display:grid;grid-template-columns:1fr 380px;gap:var(--sp-4);margin-top:var(--sp-4)">

      <!-- Recent sales -->
      <div class="card">
        <div class="card-header">
          <span class="card-title">${t('recent_sales')}</span>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${t('invoice')}</th>
                <th>${t('customer')}</th>
                <th>${t('amount')}</th>
                <th>${t('status')}</th>
                <th>${t('time')}</th>
              </tr>
            </thead>
            <tbody id="recent-sales-body">
              ${loadingRows(5, 5)}
            </tbody>
          </table>
        </div>
      </div>

      <!-- Right column -->
      <div style="display:flex;flex-direction:column;gap:var(--sp-4)">

        <!-- Top products -->
        <div class="card">
          <div class="card-header"><span class="card-title">${t('top_products_today')}</span></div>
          <div id="top-products" style="padding:var(--sp-3) 0">
            ${[...Array(4)].map(() => `<div style="padding:10px var(--sp-5);display:flex;gap:var(--sp-3);align-items:center"><div class="skeleton" style="height:12px;flex:1"></div><div class="skeleton" style="height:12px;width:60px"></div></div>`).join('')}
          </div>
        </div>

        <!-- Alerts -->
        <div class="card">
          <div class="card-header"><span class="card-title">${t('alerts')}</span></div>
          <div id="alerts-panel" style="padding:var(--sp-3) 0">
            <div class="skeleton" style="height:14px;width:80%;margin:8px var(--sp-5)"></div>
          </div>
        </div>
      </div>
    </div>
  `;

  loadDashboard(root);
}

async function loadDashboard(root) {
  try {
    const data = await api.get('/api/reports/dashboard');

    // Stats
    const t_day = data.today || {};
    const stats = [
      { label: t('revenue_today'),    value: fmt.currency(t_day.revenue),      sub: `${t_day.orders || 0} ${t('orders')}` },
      { label: t('gross_profit'),     value: fmt.currency(t_day.gross_profit),  sub: `${t('margin')} ${t_day.revenue ? fmt.pct((t_day.gross_profit / t_day.revenue) * 100) : '0%'}` },
      { label: t('net_profit'),       value: fmt.currency(t_day.net_profit),    sub: `${t('after')} ${fmt.currency(t_day.expenses)} ${t('expenses')}` },
      { label: t('discounts_given'),  value: fmt.currency(t_day.discounts),     sub: t('today') },
      { label: t('low_stock_items'),  value: fmt.number(data.low_stock?.length || 0), sub: t('need_attention') },
      { label: t('expiring_batches'), value: fmt.number(data.expiring?.length || 0), sub: t('within_30_days') },
    ];

    root.querySelector('#stat-grid').innerHTML = stats.map(s => `
      <div class="stat-card">
        <div class="stat-label">${escHtml(s.label)}</div>
        <div class="stat-value">${escHtml(s.value)}</div>
        <div class="stat-sub">${escHtml(s.sub)}</div>
      </div>
    `).join('');

    // Recent sales
    const salesBody = root.querySelector('#recent-sales-body');
    const recent = data.recent_sales || [];
    if (recent.length === 0) {
      salesBody.innerHTML = `<tr><td colspan="5"><div class="empty-state" style="padding:var(--sp-8) var(--sp-6)">
        <div class="empty-state-title">${t('no_sales_today')}</div>
        <p>${t('sales_appear_here')}</p>
      </div></td></tr>`;
    } else {
      salesBody.innerHTML = recent.map(s => `
        <tr>
          <td><span style="font-size:var(--text-xs);font-family:monospace;color:var(--text-secondary)">${escHtml(s.invoice_number)}</span></td>
          <td>${escHtml(s.customer_name || t('walk_in'))}</td>
          <td><strong>${fmt.currency(s.total)}</strong></td>
          <td>${badge(s.status)}</td>
          <td style="color:var(--text-secondary);font-size:var(--text-xs)">${fmt.datetime(s.created_at)}</td>
        </tr>
      `).join('');
    }

    // Top products
    const topProd = root.querySelector('#top-products');
    const products = data.top_products || [];
    if (products.length === 0) {
      topProd.innerHTML = `<p class="text-sm text-secondary" style="padding:var(--sp-4) var(--sp-5)">${t('no_sales_recorded_today')}</p>`;
    } else {
      topProd.innerHTML = products.map((p, i) => `
        <div style="display:flex;align-items:center;padding:var(--sp-2) var(--sp-5);gap:var(--sp-3)">
          <span style="font-size:var(--text-xs);color:var(--text-tertiary);width:16px">${i + 1}</span>
          <span class="text-sm truncate" style="flex:1">${escHtml(p.product_name)}</span>
          <span style="font-size:var(--text-xs);color:var(--text-secondary)">${fmt.currency(p.revenue)}</span>
        </div>
      `).join('');
    }

    // Alerts
    const alertsPanel = root.querySelector('#alerts-panel');
    const lowStock  = data.low_stock  || [];
    const expiring  = data.expiring   || [];

    if (lowStock.length === 0 && expiring.length === 0) {
      alertsPanel.innerHTML = `<div class="empty-state" style="padding:var(--sp-6)">
        <div class="empty-state-title" style="font-size:var(--text-sm)">${t('all_clear')}</div>
        <p>${t('no_alerts')}</p>
      </div>`;
    } else {
      const items = [
        ...lowStock.slice(0, 4).map(p =>
          `<div style="display:flex;align-items:center;gap:var(--sp-2);padding:var(--sp-2) var(--sp-5)">
            ${iconHtml('alert-triangle', 14)}<span class="text-sm">${escHtml(p.name)}</span>
            <span class="badge badge-warning" style="margin-left:auto">${p.total_stock} ${t('left')}</span>
          </div>`
        ),
        ...expiring.slice(0, 4).map(b =>
          `<div style="display:flex;align-items:center;gap:var(--sp-2);padding:var(--sp-2) var(--sp-5)">
            ${iconHtml('clock', 14)}<span class="text-sm truncate">${escHtml(b.name)}</span>
            <span class="badge badge-warning" style="margin-left:auto">${fmt.date(b.expiry_date)}</span>
          </div>`
        ),
      ];
      alertsPanel.innerHTML = items.join('');
    }

    // Render Revenue & Expenses Area Chart
    const trend = data.trend || [];
    const expTrend = data.expenses_trend || [];
    
    // Ensure both trends have aligned dates (fallback if missing)
    const labels = trend.map(t => fmt.date(t.date));
    const revenues = trend.map(t => parseFloat(t.revenue));
    const expenses = expTrend.map(t => parseFloat(t.expenses || 0));

    if (window.revenueChartInstance) {
      window.revenueChartInstance.destroy();
    }
    const ctx = root.querySelector('#revenueChart');
    if (ctx && window.Chart) {
      const isDark = document.documentElement.dataset.theme === 'dark';
      const gridColor = isDark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.05)';
      const textColor = isDark ? 'rgba(255,255,255,0.5)' : 'rgba(0,0,0,0.5)';
      
      const canvasCtx = ctx.getContext('2d');
      
      // Revenue Gradient (Pinkish/Red)
      const gradientRev = canvasCtx.createLinearGradient(0, 0, 0, 320);
      gradientRev.addColorStop(0, 'rgba(235, 87, 87, 0.4)');
      gradientRev.addColorStop(1, 'rgba(235, 87, 87, 0.01)');
      
      // Expenses Gradient (Orange)
      const gradientExp = canvasCtx.createLinearGradient(0, 0, 0, 320);
      gradientExp.addColorStop(0, 'rgba(242, 153, 74, 0.4)');
      gradientExp.addColorStop(1, 'rgba(242, 153, 74, 0.01)');
      
      window.revenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
          labels: labels,
          datasets: [
            {
              label: t('revenue'),
              data: revenues,
              borderColor: '#EB5757',
              backgroundColor: gradientRev,
              borderWidth: 2,
              tension: 0.4,
              fill: true,
              pointBackgroundColor: '#fff',
              pointBorderColor: '#EB5757',
              pointBorderWidth: 2,
              pointRadius: 4,
              pointHoverRadius: 6
            },
            {
              label: t('expenses'),
              data: expenses,
              borderColor: '#F2994A',
              backgroundColor: gradientExp,
              borderWidth: 2,
              tension: 0.4,
              fill: true,
              pointBackgroundColor: '#fff',
              pointBorderColor: '#F2994A',
              pointBorderWidth: 2,
              pointRadius: 4,
              pointHoverRadius: 6
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: {
            mode: 'index',
            intersect: false,
          },
          plugins: {
            legend: { 
              display: true, 
              position: 'bottom',
              labels: {
                usePointStyle: true,
                boxWidth: 8,
                boxHeight: 8,
                color: textColor,
                font: { size: 12, family: 'inherit' },
                padding: 20
              }
            },
            tooltip: {
              backgroundColor: isDark ? 'rgba(0,0,0,0.8)' : 'rgba(255,255,255,0.95)',
              titleColor: isDark ? '#fff' : '#000',
              bodyColor: isDark ? '#aaa' : '#555',
              borderColor: gridColor,
              borderWidth: 1,
              padding: 12,
              boxPadding: 6,
              usePointStyle: true
            }
          },
          scales: {
            x: {
              grid: { display: false },
              ticks: { color: textColor, font: { size: 11 } }
            },
            y: {
              beginAtZero: true,
              border: { display: false },
              grid: { color: gridColor, drawTicks: false },
              ticks: { color: textColor, font: { size: 11 }, padding: 10 }
            }
          }
        }
      });
    }

    // Render Top Categories Doughnut Chart
    if (window.categoryChartInstance) {
      window.categoryChartInstance.destroy();
    }
    const ctxCat = root.querySelector('#categoryChart');
    if (ctxCat && window.Chart) {
      const topCats = data.top_categories || [];
      const catLabels = topCats.map(c => c.category || t('uncategorized'));
      const catData = topCats.map(c => parseFloat(c.revenue));
      
      const totalCatRev = catData.reduce((sum, val) => sum + val, 0);
      const centerEl = root.querySelector('#doughnut-total');
      if (centerEl) {
         centerEl.textContent = topCats.length;
      }
      
      const isDark = document.documentElement.dataset.theme === 'dark';
      const tooltipBg = isDark ? 'rgba(0,0,0,0.8)' : 'rgba(255,255,255,0.95)';
      const textColor = isDark ? '#fff' : '#000';
      const borderColor = getComputedStyle(document.body).getPropertyValue('--surface').trim() || (isDark ? '#1e293b' : '#ffffff');
      
      window.categoryChartInstance = new Chart(ctxCat, {
        type: 'doughnut',
        data: {
          labels: catLabels.length ? catLabels : [t('none')],
          datasets: [{
            data: catData.length ? catData : [1],
            backgroundColor: catData.length ? [
              '#ECA586', // Light Orange/Peach
              '#CE4C5E', // Reddish
              '#A24483', // Purple
              '#F5C270', // Yellow
              '#6184D8'  // Blue
            ] : ['#e2e8f0'],
            borderWidth: 3,
            borderColor: borderColor,
            hoverOffset: 4
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '75%',
          plugins: {
            legend: {
              display: false // Hide legend to match screenshot aesthetics
            },
            tooltip: {
              backgroundColor: tooltipBg,
              titleColor: textColor,
              bodyColor: textColor,
              borderColor: isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
              borderWidth: 1,
              callbacks: {
                label: function(context) {
                  if (!catData.length) return ' ' + t('no_data');
                  let value = context.parsed;
                  return ' ' + fmt.currency(value);
                }
              }
            }
          }
        }
      });
    }

  } catch (e) {
    toast('Failed to load dashboard data.', 'error');
    console.error(e);
  }
}

function loadingRows(rows, cols) {
  return [...Array(rows)].map(() =>
    `<tr>${[...Array(cols)].map(() =>
      `<td><div class="skeleton" style="height:12px;width:${50 + Math.random() * 40}%"></div></td>`
    ).join('')}</tr>`
  ).join('');
}

