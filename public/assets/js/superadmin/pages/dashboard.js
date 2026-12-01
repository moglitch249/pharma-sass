/**
 * Super Admin Dashboard
 */
import { api } from '../api.js?v=38';
import { fmt, escHtml } from '../../ui.js?v=38';

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">Platform Metrics</h1>
        <p class="page-subtitle">Overview of SaaS health, revenue, and active tenants.</p>
      </div>
    </div>
    
    <div id="metrics-content">
      <div class="stat-grid">
        ${[...Array(4)].map(() => `
          <div class="stat-card">
            <div class="skeleton" style="height:12px;width:50%;margin-bottom:8px"></div>
            <div class="skeleton" style="height:28px;width:70%"></div>
          </div>
        `).join('')}
      </div>
    </div>
  `;

  try {
    const res = await api.get('/super-admin/api/dashboard');
    const d = res.stats ? res : (res.data || res);
    
    const stats = [
      { label: 'Active Pharmacies', value: fmt.number(d?.stats?.active_pharmacies || 0), sub: 'Currently subscribed' },
      { label: 'Monthly Recurring Revenue', value: fmt.currency(d?.stats?.mrr || 0), sub: 'Active subscriptions' },
      { label: 'New Signups (30d)', value: fmt.number(d?.stats?.new_this_month || 0), sub: 'Past 30 days' },
      { label: 'Failed Payments', value: fmt.number(d?.stats?.failed_payments || 0), sub: 'Requires action', danger: (d?.stats?.failed_payments || 0) > 0 }
    ];

    root.querySelector('#metrics-content').innerHTML = `
      <div class="stat-grid">
        ${stats.map(s => `
          <div class="stat-card">
            <div class="stat-label">${escHtml(s.label)}</div>
            <div class="stat-value ${s.danger ? 'text-danger' : ''}">${escHtml(s.value)}</div>
            <div class="stat-sub">${escHtml(s.sub)}</div>
          </div>
        `).join('')}
      </div>
      
      <div class="card" style="margin-top:var(--sp-6)">
        <div class="card-header">
          <span class="card-title">Signups Trend (Last 30 Days)</span>
        </div>
        <div class="card-body">
          <div class="chart-container" style="height: 300px;">
            <canvas id="signupsChart"></canvas>
          </div>
        </div>
      </div>
      
      ${(d?.expiring_subscriptions || []).length > 0 ? `
        <div class="card" style="margin-top:var(--sp-6)">
          <div class="card-header">
            <span class="card-title text-danger">Expiring Subscriptions (Next 7 Days)</span>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Pharmacy</th><th>Plan</th><th>Ends At</th></tr></thead>
              <tbody>
                ${d.expiring_subscriptions.map(s => `
                  <tr>
                    <td class="font-medium">${escHtml(s.pharmacy_name)}</td>
                    <td><span class="badge badge-warning">${escHtml(s.plan_name)}</span></td>
                    <td class="text-danger">${fmt.date(s.ends_at)}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
      ` : ''}
    `;

    // Render Signups Chart
    const trend = d.signups_trend || [];
    if (window.signupsChartInstance) {
      window.signupsChartInstance.destroy();
    }
    const ctx = root.querySelector('#signupsChart');
    if (ctx && window.Chart) {
      const labels = trend.map(t => fmt.date(t.date));
      const counts = trend.map(t => parseInt(t.count));
      const isDark = document.documentElement.dataset.theme === 'dark';
      
      window.signupsChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
          labels: labels,
          datasets: [{
            label: 'New Pharmacies',
            data: counts,
            backgroundColor: 'hsl(221, 90%, 56%)',
            borderRadius: 4
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false }
          },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true }
          }
        }
      });
    }

  } catch (e) {
    root.querySelector('#metrics-content').innerHTML = `<div class="alert alert-danger">Failed to load metrics.</div>`;
  }
}



