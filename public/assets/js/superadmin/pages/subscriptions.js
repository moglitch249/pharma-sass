/**
 * Super Admin Subscriptions
 */
import { api } from '../api.js?v=38';
import { fmt, escHtml, badge, showLoading, showEmptyState } from '../../ui.js?v=38';

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">Subscriptions</h1>
        <p class="page-subtitle">Monitor tenant billing and subscription statuses.</p>
      </div>
    </div>
    
    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Pharmacy</th>
              <th>Plan</th>
              <th>Status</th>
              <th>Billing Cycle</th>
              <th>Next Billing</th>
            </tr>
          </thead>
          <tbody id="table-body"></tbody>
        </table>
      </div>
    </div>
  `;

  load(root);
}

async function load(root) {
  const tbody = root.querySelector('#table-body');
  showLoading(tbody, 5);

  try {
    const res = await api.get('/super-admin/api/subscriptions');
    const data = res.data || res || [];
    if (data.length === 0) {
      showEmptyState(tbody, { title: 'No subscriptions', message: 'No active subscriptions found.', colspan: 5 });
      return;
    }

    tbody.innerHTML = data.map(s => `
      <tr>
        <td class="font-medium">${escHtml(s.pharmacy_name)}</td>
        <td><span class="badge badge-accent">${escHtml(s.plan_name)}</span></td>
        <td>${s.status === 'active' ? badge('active') : (s.status === 'past_due' ? badge('past_due') : badge('inactive'))}</td>
        <td class="text-secondary text-sm" style="text-transform:capitalize">${escHtml(s.billing_cycle)}</td>
        <td class="text-secondary text-sm">${fmt.date(s.end_date)}</td>
      </tr>
    `).join('');
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="5" class="text-danger">Failed to load subscriptions.</td></tr>`;
  }
}



