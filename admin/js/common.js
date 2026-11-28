// Pembantu kecil halaman admin katalog: ralat medan Bootstrap (is-invalid +
// .invalid-feedback), teks terjemahan dari <script type="application/json">,
// dan muat naik multipart dengan token CSRF.
const KPAdmin = {
  text(id) {
    const el = document.getElementById(id || 'pageText');
    return el ? JSON.parse(el.textContent) : {};
  },

  fmt(s, p) {
    return String(s).replace(/\{(\w+)\}/g, (m, k) => (p && k in p ? p[k] : m));
  },

  // Buang semua tanda ralat dalam satu bekas
  clearErrors(root) {
    root.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    root.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; el.classList.add('d-none'); });
  },

  // fields: { nama_medan: mesej } -> [data-field="nama_medan"] + [data-error-for="nama_medan"]
  showErrors(root, fields) {
    let first = null;
    Object.entries(fields || {}).forEach(([name, message]) => {
      const input = root.querySelector(`[data-field="${CSS.escape(name)}"]`);
      const box = root.querySelector(`[data-error-for="${CSS.escape(name)}"]`);
      if (input) { input.classList.add('is-invalid'); first = first || input; }
      if (box) { box.textContent = message; box.classList.remove('d-none'); }
    });
    if (first) first.focus();
    return first;
  },

  async upload(url, formData) {
    let res;
    try {
      res = await fetch(url, {
        method: 'POST', credentials: 'same-origin', body: formData,
        headers: { 'X-CSRF-Token': KP.csrf() },
      });
    } catch (e) {
      return { ok: false, status: 0, error: document.body.dataset.networkError || 'Network error' };
    }
    let body = {};
    try { body = await res.json(); } catch (e) { body = { ok: false, error: res.statusText }; }
    body.status = res.status;
    return body;
  },

  money(v) {
    return Number(v || 0).toFixed(2);
  },
};
