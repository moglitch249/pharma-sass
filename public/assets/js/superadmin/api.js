/**
 * API Client for Super Admin.
 */
import { toast } from '../ui.js?v=38';

export const api = {
  async req(method, url, body = null) {
    const opts = {
      method,
      headers: {
        'Accept': 'application/json'
      }
    };
    
    if (body) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    
    const res = await fetch(url, opts);
    
    if (res.status === 401) {
      if (!window.location.hash.startsWith('#/login')) {
        window.location.hash = '#/login';
      }
      let msg = 'Unauthorized';
      try {
        const d = await res.clone().json();
        if (d.error) msg = d.error;
        if (d.message) msg = d.message;
      } catch (e) {}
      throw new Error(msg);
    }
    
    if (res.status === 403) {
      toast('Super Admin privileges required.', 'error');
      throw new Error('Forbidden');
    }
    
    let data;
    try { data = await res.json(); } catch(e) { data = {}; }
    
    if (!res.ok) {
      const errMsg = data.message || data.error || 'Request failed';
      let errDetails = '';
      if (data.errors) {
        errDetails = ' ' + Object.values(data.errors).join(' ');
      }
      throw new Error(errMsg + errDetails);
    }
    
    return data.data !== undefined ? data.data : data;
  },
  
  get(url) { return this.req('GET', url); },
  post(url, body) { return this.req('POST', url, body); },
  patch(url, body) { return this.req('PATCH', url, body); },
  delete(url) { return this.req('DELETE', url); }
};
