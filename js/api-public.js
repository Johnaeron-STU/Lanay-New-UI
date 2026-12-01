const IMG_DIR = 'img/';
const CATS = ['Unlimited', 'Ramen', 'Korean', 'Maki', 'Sushi', 'Platters', 'Meals', 'Starters', 'Sides', 'Bento', 'Filipino'];
const MENU = [];
const TB = [];
const SEATS = [];
const S = { n: 0, bill: [], calls: [], set: { vat: 1, sound: 1, backup: 1, qr: 1 }, orders: [], fb: [] };
const T = { sales: 0, cash: 0, waste: [], stock: [], staff: [], log: [], disc: [] };
const APP_BASE = new URL('../', document.currentScript.src);
const API_ENDPOINT = new URL('api.php', APP_BASE).href;
const appUrl = (path) => new URL(path, APP_BASE).href;

const API = {
  csrf: '',
  staff: null,
  table: +new URLSearchParams(location.search).get('table') || 0,
  async request(action, data, method) {
    const publicPage = location.pathname.toLowerCase().includes('/customer/');
    const options = { method: method || (data ? 'POST' : 'GET'), credentials: 'same-origin', headers: {} };
    if (data) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(data);
    }
    if (this.csrf && options.method !== 'GET') options.headers['X-CSRF-Token'] = this.csrf;
    const publicParam = publicPage && [
      'order', 'call', 'bill', 'feedback', 'customer-delivery', 'catering-inquiry',
      'customer-request-data', 'customer-request-reply',
    ].includes(action) ? '&public=1' : '';
    const response = await fetch(API_ENDPOINT + '?action=' + encodeURIComponent(action) + publicParam, options);
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error('The server returned an invalid response.');
    }
    if (!response.ok) throw new Error(result.error || 'The request could not be completed.');
    return result;
  },
  async initialize() {
    if (location.pathname.toLowerCase().includes('/customer/')) {
      this.staff = null;
      this.csrf = '';
      return this.load();
    }
    const session = await this.request('session');
    this.staff = session.staff;
    this.csrf = session.csrf || '';
    return this.staff ? this.load() : null;
  },
  async load() {
    const suffix = !this.staff && this.table ? '&table=' + encodeURIComponent(this.table) : '';
    const publicMode = location.pathname.toLowerCase().includes('/customer/') ? '&public=1' : '';
    const response = await fetch(API_ENDPOINT + '?action=bootstrap' + suffix + publicMode, { credentials: 'same-origin', cache: 'no-store' });
    const state = await response.json();
    if (!response.ok) throw new Error(state.error || 'Could not load restaurant data.');
    MENU.splice(0, MENU.length, ...(state.MENU || []));
    CATS.splice(0, CATS.length, ...(state.CATS || CATS));
    TB.splice(0, TB.length, ...(state.TB || []));
    SEATS.splice(0, SEATS.length, ...(state.SEATS || []));
    Object.assign(S, state.S || {});
    if (state.T) Object.assign(T, state.T);
    return state;
  },
  async login(email, password, expectedRole) {
    const result = await this.request('login', { email, password });
    this.staff = result.staff;
    this.csrf = result.csrf;
    if (result.staff.role !== expectedRole) {
      await this.request('logout', {});
      this.staff = null;
      this.csrf = '';
      throw new Error('This account does not have access to the selected station.');
    }
    await this.load();
    return result.staff;
  },
  async logout() {
    await this.request('logout', {});
    this.staff = null;
    this.csrf = '';
  },
  async action(name, payload) {
    return this.request(name, payload || {});
  },
  idempotencyKey() {
    return globalThis.crypto?.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
  },
};
