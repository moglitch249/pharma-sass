/**
 * Super Admin Audit Logs
 */
import { api } from '../api.js?v=38';
import { fmt, escHtml, showLoading, showEmptyState } from '../../ui.js?v=38';

export async function render(root) {
  root.innerHTML = `
    <div class="page-header">
      <div>
        <h1 class="page-title">Audit Logs</h1>
        <p class="page-subtitle">System-wide monitoring of critical actions.</p>
      </div>
    </div>
    
    <div class="card">
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Timestamp</th>
              <th>Tenant</th>
              <th>User ID</th>
              <th>Action</th>
              <th>Entity</th>
              <th>Details</th>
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
  showLoading(tbody, 6);

  try {
    const res = await api.get('/super-admin/api/audit');
    const data = res.data || res || [];
    if (data.length === 0) {
      showEmptyState(tbody, { title: 'No logs', message: 'No audit records found.', colspan: 6 });
      return;
    }

    tbody.innerHTML = data.map(log => `
      <tr>
        <td class="text-xs text-secondary">${fmt.datetime(log.created_at)}</td>
        <td><span class="badge badge-neutral">${escHtml(log.pharmacy_name || 'System')}</span></td>
        <td class="text-xs">User #${log.user_id}</td>
        <td class="font-medium">${escHtml(log.action)}</td>
        <td class="text-xs">${escHtml(log.resource || '-')} #${log.resource_id || ''}</td>
        <td class="text-xs text-secondary" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${escHtml(log.details || '')}">
          ${escHtml(log.details || '-')}
        </td>
      </tr>
    `).join('');
  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-danger">Failed to load audit logs.</td></tr>`;
  }
}



