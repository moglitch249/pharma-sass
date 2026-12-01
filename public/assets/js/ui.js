/**
 * UI utilities: icons, toast, modal, format helpers.
 */

// ----------------------------------------------------------------
// Icons — Pure inline SVG, no external library needed
// ----------------------------------------------------------------
const ICONS = {
  // Navigation & Layout
  'layout-dashboard': '<rect width="7" height="9" x="3" y="3" rx="1"></rect><rect width="7" height="5" x="14" y="3" rx="1"></rect><rect width="7" height="9" x="14" y="12" rx="1"></rect><rect width="7" height="5" x="3" y="16" rx="1"></rect>',
  'menu': '<line x1="4" x2="20" y1="12" y2="12"></line><line x1="4" x2="20" y1="6" y2="6"></line><line x1="4" x2="20" y1="18" y2="18"></line>',
  'settings': '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle>',
  'log-out': '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" x2="9" y1="12" y2="12"></line>',
  'rotate-ccw': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path>',
  'book': '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"></path>',

  // Commerce & POS
  'shopping-cart': '<circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path>',
  'receipt': '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"></path><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><path d="M12 17.5v-11"></path>',
  'credit-card': '<rect width="20" height="14" x="2" y="5" rx="2"></rect><line x1="2" x2="22" y1="10" y2="10"></line>',

  // Users & People
  'user': '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
  'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
  'user-cog': '<circle cx="18" cy="15" r="3"></circle><circle cx="9" cy="7" r="4"></circle><path d="M10 15H6a4 4 0 0 0-4 4v2"></path><path d="m21.7 16.4-.9-.3"></path><path d="m15.2 13.9-.9-.3"></path><path d="m16.6 18.7.3-.9"></path><path d="m19.1 12.2.3-.9"></path><path d="m19.6 18.7-.4-1"></path><path d="m16.8 12.3-.4-1"></path><path d="m14.3 16.6 1-.4"></path><path d="m20.7 13.8 1-.4"></path>',

  // Inventory & Products
  'package': '<path d="m7.5 4.27 9 5.15"></path><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path><path d="m3.3 7 8.7 5 8.7-5"></path><path d="M12 22V12"></path>',
  'boxes': '<path d="M2.97 12.92A2 2 0 0 0 2 14.63v3.24a2 2 0 0 0 .97 1.71l3 1.8a2 2 0 0 0 2.06 0L12 19v-5.5l-5-3-4.03 2.42Z"></path><path d="m7 16.5-4.74-2.85"></path><path d="m7 16.5 5-3"></path><path d="M7 16.5v5.17"></path><path d="M12 13.5V19l3.97 2.38a2 2 0 0 0 2.06 0l3-1.8a2 2 0 0 0 .97-1.71v-3.24a2 2 0 0 0-.97-1.71L17 10.5l-5 3Z"></path><path d="m17 16.5-5-3"></path><path d="m17 16.5 4.74-2.85"></path><path d="M17 16.5v5.17"></path><path d="M7.97 4.42A2 2 0 0 0 7 6.13v4.37l5 3 5-3V6.13a2 2 0 0 0-.97-1.71l-3-1.8a2 2 0 0 0-2.06 0l-3 1.8Z"></path><path d="M12 8 7.26 5.15"></path><path d="m12 8 4.74-2.85"></path><path d="M12 13.5V8"></path>',
  'truck': '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 13.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle>',

  // Actions
  'plus': '<line x1="12" x2="12" y1="5" y2="19"></line><line x1="5" x2="19" y1="12" y2="12"></line>',
  'x': '<path d="M18 6 6 18"></path><path d="m6 6 12 12"></path>',
  'check': '<path d="M20 6 9 17l-5-5"></path>',
  'edit-2': '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"></path>',
  'trash-2': '<path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path><line x1="10" x2="10" y1="11" y2="17"></line><line x1="14" x2="14" y1="11" y2="17"></line>',
  'download': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" x2="12" y1="15" y2="3"></line>',
  'search': '<circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path>',
  'eye': '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle>',
  'camera': '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"></path><circle cx="12" cy="13" r="3"></circle>',
  'printer': '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
  'loader': '<line x1="12" x2="12" y1="2" y2="6"></line><line x1="12" x2="12" y1="18" y2="22"></line><line x1="4.93" x2="7.76" y1="4.93" y2="7.76"></line><line x1="16.24" x2="19.07" y1="16.24" y2="19.07"></line><line x1="2" x2="6" y1="12" y2="12"></line><line x1="18" x2="22" y1="12" y2="12"></line><line x1="4.93" x2="7.76" y1="19.07" y2="16.24"></line><line x1="16.24" x2="19.07" y1="7.76" y2="4.93"></line>',

  // Alerts & Info
  'alert-circle': '<circle cx="12" cy="12" r="10"></circle><line x1="12" x2="12" y1="8" y2="12"></line><line x1="12" x2="12.01" y1="16" y2="16"></line>',
  'alert-triangle': '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path>',
  'check-circle': '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><path d="m9 11 3 3L22 4"></path>',
  'info': '<circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path>',

  // Charts & Data
  'bar-chart-2': '<line x1="18" x2="18" y1="20" y2="10"></line><line x1="12" x2="12" y1="20" y2="4"></line><line x1="6" x2="6" y1="20" y2="14"></line>',
  'activity': '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>',

  // Navigation arrows
  'chevron-left': '<path d="m15 18-6-6 6-6"></path>',
  'chevron-right': '<path d="m9 18 6-6-6-6"></path>',
  'arrow-right-left': '<path d="m16 3 4 4-4 4"></path><path d="M20 7H4"></path><path d="m8 21-4-4 4-4"></path><path d="M4 17h16"></path>',

  // Misc
  'inbox': '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"></polyline><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path>',
  'bell': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"></path>',
  'moon': '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>',
  'sun': '<circle cx="12" cy="12" r="4"></circle><path d="M12 2v2"></path><path d="M12 20v2"></path><path d="m4.93 4.93 1.41 1.41"></path><path d="m17.66 17.66 1.41 1.41"></path><path d="M2 12h2"></path><path d="M20 12h2"></path><path d="m6.34 17.66-1.41 1.41"></path><path d="m19.07 4.93-1.41 1.41"></path>',
  'clock': '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
  'file-text': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><path d="M10 9H8"></path><path d="M16 13H8"></path><path d="M16 17H8"></path>',
  'sliders': '<line x1="4" x2="4" y1="21" y2="14"></line><line x1="4" x2="4" y1="10" y2="3"></line><line x1="12" x2="12" y1="21" y2="12"></line><line x1="12" x2="12" y1="8" y2="3"></line><line x1="20" x2="20" y1="21" y2="16"></line><line x1="20" x2="20" y1="12" y2="3"></line><line x1="2" x2="6" y1="14" y2="14"></line><line x1="10" x2="14" y1="8" y2="8"></line><line x1="18" x2="22" y1="16" y2="16"></line>',

  // Super Admin
  'server': '<rect width="20" height="8" x="2" y="2" rx="2" ry="2"></rect><rect width="20" height="8" x="2" y="14" rx="2" ry="2"></rect><line x1="6" x2="6.01" y1="6" y2="6"></line><line x1="6" x2="6.01" y1="18" y2="18"></line>',
  'layers': '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
  'shield': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
  'toggle-left': '<rect width="20" height="12" x="2" y="6" rx="6" ry="6"></rect><circle cx="8" cy="12" r="2"></circle>',
  'toggle-right': '<rect width="20" height="12" x="2" y="6" rx="6" ry="6"></rect><circle cx="16" cy="12" r="2"></circle>',
  'calendar': '<path d="M8 2v4"></path><path d="M16 2v4"></path><rect width="18" height="18" x="3" y="4" rx="2"></rect><path d="M3 10h18"></path>',
  'filter': '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>',
};

// Render icon as HTML string (for innerHTML use). No external deps needed.
export function iconHtml(name, size = 16) {
  const content = ICONS[name] || '<rect x="3" y="3" width="18" height="18" rx="2"></rect>';
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${content}</svg>`;
}

// Create a DOM element for an icon.
export function icon(name, size = 16) {
  const tmp = document.createElement('div');
  tmp.innerHTML = iconHtml(name, size);
  return tmp.firstChild;
}

// ----------------------------------------------------------------
// Toast notifications
// ----------------------------------------------------------------
let toastId = 0;

export function toast(message, type = 'info', duration = 3500) {
  const container = document.getElementById('toast-container');
  if (!container) return;

  const id = ++toastId;
  const el = document.createElement('div');
  el.className = `toast toast-${type}`;
  el.id = `toast-${id}`;
  el.setAttribute('role', 'alert');

  const iconName = { success: 'check-circle', error: 'alert-circle', warning: 'alert-triangle', info: 'info' }[type] || 'info';
  el.innerHTML = `${iconHtml(iconName, 16)}<span>${escHtml(message)}</span>`;

  container.appendChild(el);
  requestAnimationFrame(() => el.classList.add('show'));

  setTimeout(() => {
    el.classList.remove('show');
    el.addEventListener('transitionend', () => el.remove(), { once: true });
  }, duration);
}

// ----------------------------------------------------------------
// Modal helper
// ----------------------------------------------------------------
export function openModal({ title, body, footer = '', size = 'md', onClose }) {
  const backdrop = document.createElement('div');
  backdrop.className = 'modal-backdrop';
  backdrop.setAttribute('role', 'dialog');
  backdrop.setAttribute('aria-modal', 'true');
  backdrop.setAttribute('aria-label', title);

  const maxW = size === 'lg' ? '740px' : size === 'sm' ? '360px' : '560px';

  backdrop.innerHTML = `
    <div class="modal" style="max-width:${maxW}" id="active-modal">
      <div class="modal-header">
        <h2 class="modal-title">${escHtml(title)}</h2>
        <button class="btn btn-ghost btn-icon btn-sm" id="modal-close-btn" aria-label="Close">
          ${iconHtml('x', 16)}
        </button>
      </div>
      <div class="modal-body">${body}</div>
      ${footer ? `<div class="modal-footer">${footer}</div>` : ''}
    </div>
  `;

  document.body.appendChild(backdrop);
  requestAnimationFrame(() => backdrop.classList.add('visible'));

  const close = () => {
    backdrop.classList.remove('visible');
    backdrop.addEventListener('transitionend', () => {
      backdrop.remove();
      onClose?.();
    }, { once: true });
  };

  backdrop.querySelector('#modal-close-btn').addEventListener('click', close);
  backdrop.addEventListener('click', e => { if (e.target === backdrop) close(); });

  document.addEventListener('keydown', function esc(e) {
    if (e.key === 'Escape') { close(); document.removeEventListener('keydown', esc); }
  });

  return { backdrop, close };
}

// ----------------------------------------------------------------
// Confirm dialog
// ----------------------------------------------------------------
export function confirm({ title, message, confirmLabel = 'Confirm', danger = false }) {
  return new Promise(resolve => {
    const { close } = openModal({
      title,
      body: `<p class="text-sm text-secondary">${escHtml(message)}</p>`,
      footer: `
        <button class="btn btn-secondary" id="confirm-cancel">Cancel</button>
        <button class="btn ${danger ? 'btn-danger' : 'btn-primary'}" id="confirm-ok">${escHtml(confirmLabel)}</button>
      `,
      onClose: () => resolve(false),
    });

    document.getElementById('confirm-cancel').addEventListener('click', () => { close(); resolve(false); });
    document.getElementById('confirm-ok').addEventListener('click', () => { close(); resolve(true); });
  });
}

// ----------------------------------------------------------------
// Format helpers
// ----------------------------------------------------------------
const currencyFmt = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'SAR', maximumFractionDigits: 2 });
const numFmt = new Intl.NumberFormat('en-US');
const dateFmt = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
const dateTimeFmt = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export const fmt = {
  currency: v => currencyFmt.format(Number(v) || 0),
  number:   v => numFmt.format(Number(v) || 0),
  date:     v => v ? dateFmt.format(new Date(v)) : '',
  datetime: v => v ? dateTimeFmt.format(new Date(v)) : '',
  time:     v => v ? new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' }).format(new Date(v)) : '',
  pct:      v => `${Number(v).toFixed(1)}%`,
  stock:    (stock, units, baseUnitName) => {
    const s = Number(stock) || 0;
    if (s <= 0) return 'Out of stock';
    let largest = null;
    if (units && units.length > 0) {
      largest = units.reduce((prev, curr) => (Number(curr.conversion_factor) > Number(prev.conversion_factor) ? curr : prev), units[0]);
    }
    if (largest && Number(largest.conversion_factor) > 1) {
      const f = Number(largest.conversion_factor);
      const full = Math.floor(s / f);
      const loose = s % f;
      const parts = [];
      if (full > 0) parts.push(`${numFmt.format(full)} ${escHtml(largest.name)}`);
      if (loose > 0) parts.push(`${numFmt.format(loose)} ${escHtml(baseUnitName)}`);
      return parts.length ? parts.join(' + ') : `0 ${escHtml(baseUnitName)}`;
    }
    return `${numFmt.format(s)} ${escHtml(baseUnitName)}`;
  }
};

// ----------------------------------------------------------------
// Badge helper
// ----------------------------------------------------------------
const STATUS_BADGE = {
  active:           'badge-success',
  completed:        'badge-success',
  paid:             'badge-success',
  received:         'badge-success',
  inactive:         'badge-neutral',
  pending:          'badge-warning',
  partially_paid:   'badge-warning',
  past_due:         'badge-warning',
  low:              'badge-warning',
  cancelled:        'badge-danger',
  expired:          'badge-danger',
  fully_refunded:   'badge-neutral',
  partially_refunded:'badge-warning',
  unpaid:           'badge-danger',
  suspended:        'badge-danger',
  trialing:         'badge-accent',
};

export function badge(status) {
  const cls = STATUS_BADGE[status] || 'badge-neutral';
  const label = status?.replace(/_/g, ' ') || 'unknown';
  return `<span class="badge ${cls}">${escHtml(label)}</span>`;
}

// ----------------------------------------------------------------
// DOM helpers
// ----------------------------------------------------------------
export function el(tag, attrs = {}, ...children) {
  const element = document.createElement(tag);
  Object.entries(attrs).forEach(([k, v]) => {
    if (k === 'class') element.className = v;
    else if (k.startsWith('on')) element.addEventListener(k.slice(2).toLowerCase(), v);
    else element.setAttribute(k, v);
  });
  children.forEach(c => {
    if (typeof c === 'string') element.appendChild(document.createTextNode(c));
    else if (c instanceof Node) element.appendChild(c);
  });
  return element;
}

export function qs(selector, context = document) { return context.querySelector(selector); }
export function qsa(selector, context = document) { return [...context.querySelectorAll(selector)]; }

export function escHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

// ----------------------------------------------------------------
// Pagination helper
// ----------------------------------------------------------------
export function renderPagination(container, { page, pages, total }, onPageChange) {
  if (pages <= 1) { container.innerHTML = ''; return; }

  const start = Math.max(1, page - 2);
  const end   = Math.min(pages, page + 2);
  let btns = `<span class="text-secondary text-sm">${fmt.number(total)} results</span><div style="margin-left:auto;display:flex;gap:4px">`;
  btns += `<button class="pagination-btn" data-p="${page - 1}" ${page === 1 ? 'disabled' : ''}>${iconHtml('chevron-left', 14)}</button>`;
  for (let i = start; i <= end; i++) {
    btns += `<button class="pagination-btn ${i === page ? 'active' : ''}" data-p="${i}">${i}</button>`;
  }
  btns += `<button class="pagination-btn" data-p="${page + 1}" ${page === pages ? 'disabled' : ''}>${iconHtml('chevron-right', 14)}</button>`;
  btns += '</div>';

  container.innerHTML = btns;
  container.querySelectorAll('[data-p]').forEach(btn => {
    btn.addEventListener('click', () => onPageChange(Number(btn.dataset.p)));
  });
}

// ----------------------------------------------------------------
// Loading state helpers
// ----------------------------------------------------------------
export function showLoading(container, rows = 5) {
  container.innerHTML = Array.from({ length: rows }, () =>
    `<tr>${Array.from({ length: 4 }, () => `<td><div class="skeleton" style="height:14px;width:${60 + Math.random() * 30}%"></div></td>`).join('')}</tr>`
  ).join('');
}

export function showEmptyState(container, { title, message, colspan = 6 }) {
  container.innerHTML = `
    <tr><td colspan="${colspan}">
      <div class="empty-state">
        <div class="empty-state-icon">${iconHtml('inbox', 32)}</div>
        <div class="empty-state-title">${escHtml(title)}</div>
        <p>${escHtml(message)}</p>
      </div>
    </td></tr>
  `;
}



