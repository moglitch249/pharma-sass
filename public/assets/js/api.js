/**
 * API client.
 * Wraps fetch with session auth, consistent error handling, and JSON parsing.
 */

const BASE = '';

async function request(method, path, body = null) {
  const lang = localStorage.getItem('lang') || 'en';
  const opts = {
    method,
    headers: {
      'Accept': 'application/json',
      'Accept-Language': lang,
    },
    credentials: 'same-origin',
  };

  if (body !== null) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body);
  }

  const res = await fetch(BASE + path, opts);
  const data = await res.json().catch(() => null);

  if (!res.ok) {
    const errMsg = data?.message || data?.error || `HTTP ${res.status}`;
    let errDetails = '';
    if (data?.errors) {
      errDetails = ' ' + Object.values(data.errors).join(' ');
    }
    
    const err = new Error(errMsg + errDetails);
    err.status = res.status;
    err.errors = data?.errors || {};
    err.data = data;
    throw err;
  }

  return data?.data ?? data;
}

export const api = {
  get:    (path)         => request('GET',    path),
  post:   (path, body)   => request('POST',   path, body),
  patch:  (path, body)   => request('PATCH',  path, body),
  put:    (path, body)   => request('PUT',    path, body),
  delete: (path)         => request('DELETE', path),
};
