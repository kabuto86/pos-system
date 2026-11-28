// Medan imbas & carian pantas mod runcit (Fasa 4, PELAN.md 10).
//
// Pengimbas USB berkelakuan seperti papan kekunci: digit + Enter. Tiada driver.
//   Enter            -> cari barcode tepat (api/cashier/barcode.php)
//                       jumpa -> onPick; tiada + digit sahaja -> onNotFound (toast)
//                       tiada + ada huruf -> carian, pilih hasil pertama
//   menaip           -> senarai hasil (nama / barcode / SKU) selepas 200ms
//   ↑ ↓ / Enter / Esc -> pilih / tambah / tutup
//   F2               -> fokus ke medan imbas dari mana-mana
// Medan dikosongkan SEBAIK Enter ditekan, sebelum jawapan pelayan, supaya
// imbasan seterusnya yang datang laju tidak bercampur dengan yang sebelumnya.
window.KPScan = {
  init(o) {
    const $ = (id) => document.getElementById(id);
    const { T, el, fmt, money } = o;
    const input = $('scanInput');
    const menu = $('searchResults');
    const list = $('searchList');
    const summary = $('searchSummary');
    let timer = null;
    let seq = 0;
    let results = [];
    let active = -1;
    let navigated = false;
    let shownFor = null;

    const selectable = (p) => Number(p.stock) > 0;
    const focus = () => { if (document.activeElement !== input) input.focus(); };

    function close() {
      menu.classList.remove('show');
      input.setAttribute('aria-expanded', 'false');
      results = []; active = -1; navigated = false; shownFor = null;
    }

    // Teks dengan bahagian sepadan ditanda <mark> (tanpa innerHTML)
    function highlight(text, query) {
      const span = el('span', 'd-block fw-semibold');
      const i = text.toLocaleLowerCase().indexOf(query.toLocaleLowerCase());
      if (i < 0 || !query) { span.textContent = text; return span; }
      span.append(document.createTextNode(text.slice(0, i)), el('mark', '', text.slice(i, i + query.length)), document.createTextNode(text.slice(i + query.length)));
      return span;
    }

    function setActive(i) {
      active = i;
      list.querySelectorAll('.dropdown-item').forEach((b, n) => {
        b.classList.toggle('active', n === i);
        b.setAttribute('aria-selected', n === i ? 'true' : 'false');
        if (n === i) b.scrollIntoView({ block: 'nearest' });
      });
    }

    function render(data) {
      results = data.products;
      shownFor = data.query;
      summary.textContent = results.length === 0
        ? fmt(T.no_results, { query: data.query })
        : fmt(data.more ? T.results_more : T.results_count, { count: results.length, query: data.query });
      list.replaceChildren(...results.map((p, i) => {
        const b = el('button', 'dropdown-item d-flex align-items-center gap-3');
        b.type = 'button';
        b.setAttribute('role', 'option');
        b.dataset.productId = p.id;
        b.disabled = !selectable(p);
        const info = el('span', 'flex-grow-1 min-w-0');
        info.append(highlight(p.name, data.query), el('span', 'kp-code', (p.barcode || T.no_barcode) + (p.sku ? ' · ' + p.sku : '')));
        const right = el('span', 'text-end');
        right.append(el('span', 'd-block fw-bold kp-num', 'RM ' + money(p.price)));
        const stock = Number(p.stock);
        if (stock <= 0) right.append(el('span', 'kp-tag kp-tag-void', T.sold_out));
        else if (Number(p.min_stock) > 0 && stock <= Number(p.min_stock)) right.append(el('span', 'kp-tag kp-tag-low', fmt(T.stock_left, { qty: stock })));
        else right.append(el('span', 'small text-body-secondary', fmt(T.stock, { qty: stock })));
        b.append(o.media(p, 'kp-thumb'), info, right);
        b.addEventListener('mousedown', (ev) => ev.preventDefault()); // fokus kekal di medan
        b.addEventListener('click', () => pick(i));
        return b;
      }));
      menu.classList.add('show');
      input.setAttribute('aria-expanded', 'true');
      navigated = false;
      setActive(results.findIndex(selectable));
    }

    async function search(q) {
      const mine = ++seq;
      const res = await KP.get('../api/cashier/search.php?q=' + encodeURIComponent(q));
      if (mine !== seq) return null;            // jawapan lama, abaikan
      if (!res.ok) { close(); return null; }
      render(res.data);
      return res.data;
    }

    function pick(i) {
      const p = results[i];
      if (!p || !selectable(p)) return;
      input.value = '';
      close();
      focus();
      o.onPick(p, null);
    }

    async function submit() {
      const q = input.value.trim();
      clearTimeout(timer);
      if (!q) return;
      // Senarai sudah dipapar untuk teks ini dan juruwang memilih / menaip nama
      if (shownFor === q && results.length && (navigated || /\D/.test(q))) { pick(active); return; }
      seq++;                                    // batalkan carian yang belum pulang
      input.value = '';
      close();
      const res = await KP.get('../api/cashier/barcode.php?code=' + encodeURIComponent(q));
      if (res.ok) { o.onPick(res.data.product, q); return; }
      if (res.status !== 404) { o.onError(res.error); return; }
      if (/\D/.test(q)) {                       // nama / SKU ditaip, bukan imbasan
        if (input.value === '') input.value = q;
        const data = await search(q);
        if (data && input.value.trim() === q) {
          const first = data.products.findIndex(selectable);
          if (first >= 0) pick(first);
        }
        return;
      }
      o.onNotFound(q);
    }

    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (!q) { seq++; close(); return; }
      timer = setTimeout(() => search(q), 200);
    });

    input.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter') { ev.preventDefault(); submit(); return; }
      if (ev.key === 'Escape') { ev.preventDefault(); seq++; clearTimeout(timer); input.value = ''; close(); return; }
      if ((ev.key === 'ArrowDown' || ev.key === 'ArrowUp') && results.length) {
        ev.preventDefault();
        const step = ev.key === 'ArrowDown' ? 1 : -1;
        let i = active;
        for (let n = 0; n < results.length; n++) {
          i = (i + step + results.length) % results.length;
          if (selectable(results[i])) break;
        }
        navigated = true;
        setActive(i);
      }
    });

    // Klik di luar medan & senarai menutup senarai
    document.addEventListener('mousedown', (ev) => {
      if (!menu.contains(ev.target) && ev.target !== input) close();
    });

    document.addEventListener('keydown', (ev) => {
      if (ev.key === 'F2') { ev.preventDefault(); if (!document.body.classList.contains('modal-open')) { input.focus(); input.select(); } }
    });

    focus();
    return { focus, close };
  },
};
