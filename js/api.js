// Pembantu fetch untuk semua skrin: JSON + token CSRF dari <meta name="csrf-token">.
// Setiap jawapan: { ok, data, error, fields, status }.
const KP = {
  csrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
  },

  async request(url, options) {
    let res;
    try {
      res = await fetch(url, Object.assign({ credentials: 'same-origin' }, options));
    } catch (e) {
      return { ok: false, status: 0, error: document.body.dataset.networkError || 'Network error' };
    }
    let body = {};
    try { body = await res.json(); } catch (e) { body = { ok: false, error: res.statusText }; }
    body.status = res.status;
    return body;
  },

  get(url) {
    return KP.request(url, { method: 'GET' });
  },

  post(url, data) {
    return KP.request(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': KP.csrf() },
      body: JSON.stringify(data || {}),
    });
  },

  // Papar mesej dalam elemen .alert yang sedia ada (tanpa inline CSS)
  showAlert(el, message) {
    if (!el) return;
    el.querySelector('[data-alert-text]').textContent = message;
    el.classList.remove('d-none');
  },

  hideAlert(el) {
    if (el) el.classList.add('d-none');
  },

  bindLogout() {
    document.querySelectorAll('[data-logout]').forEach((btn) => {
      btn.addEventListener('click', async (ev) => {
        ev.preventDefault();
        const res = await KP.post(btn.dataset.logout);
        window.location.href = (res.data && res.data.redirect) || btn.dataset.fallback || '../auth/login.php';
      });
    });
  },
};

document.addEventListener('DOMContentLoaded', () => KP.bindLogout());
