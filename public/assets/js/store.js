/**
 * Client-side state store.
 * Minimal reactive store — no framework.
 */

const _state = {
  user: null,
  permissions: [],
  currentPharmacy: null,
  notifications: { count: 0 },
};

const _listeners = new Map();

export const store = {
  get(key) { return _state[key]; },

  set(key, value) {
    _state[key] = value;
    (_listeners.get(key) || []).forEach(fn => fn(value));
  },

  on(key, fn) {
    if (!_listeners.has(key)) _listeners.set(key, []);
    _listeners.get(key).push(fn);
  },

  can(permission) {
    return (_state.permissions || []).includes(permission);
  },

  isLoggedIn() {
    return !!_state.user;
  },
};
