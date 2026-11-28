// Skrin jualan kaunter. Pelayar menyimpan troli sebagai product_id + option_ids +
// qty + nota SAHAJA. Setiap perubahan dihantar ke api/cashier/cart.php dan
// angka yang dipapar datang dari pelayan (PELAN.md 7.4). Harga di modal variasi
// cuma anggaran paparan; pelayan mengira semula semasa bayar.
document.addEventListener('DOMContentLoaded', () => {
  const T = JSON.parse(document.getElementById('posText').textContent);
  const fmt = (s, p) => String(s).replace(/\{(\w+)\}/g, (m, k) => (p && k in p ? p[k] : m));
  const money = (v) => Number(v || 0).toFixed(2);
  const $ = (id) => document.getElementById(id);
  const el = KPReceipt.el;

  const state = {
    categories: [], products: [], byId: {}, category: 'all',
    lines: [],       // [{ product_id, option_ids, qty, note, key? }]
    cart: null,      // jawapan terakhir CalculateCartJob
    seq: 0, methods: [], method: null,
  };

  const errorBox = $('posError');
  const toastEl = $('posToast');
  const toast = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 2500 });
  function notify(message) {
    toastEl.querySelector('.toast-body').textContent = message;
    toast.show();
  }

  // ===== KATALOG =====
  async function loadProducts() {
    const res = await KP.get('../api/cashier/products.php');
    if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
    state.categories = res.data.categories;
    state.products = res.data.products;
    state.byId = {};
    state.products.forEach((p) => { state.byId[p.id] = p; });
    renderCategories();
    renderProducts();
  }

  function renderCategories() {
    const nav = $('categoryNav');
    const counts = {};
    state.products.forEach((p) => { counts[p.category_id] = (counts[p.category_id] || 0) + 1; });
    const tabs = [{ id: 'all', name: T.all, count: state.products.length }]
      .concat(state.categories.filter((c) => counts[c.id]).map((c) => ({ id: c.id, name: c.name, count: counts[c.id] })));
    nav.replaceChildren(...tabs.map((c) => {
      const b = el('button', 'kp-cat' + (String(state.category) === String(c.id) ? ' active' : ''), c.name);
      b.type = 'button';
      b.append(el('span', 'kp-count', c.count));
      b.addEventListener('click', () => { state.category = c.id; renderCategories(); renderProducts(); });
      return b;
    }));
  }

  function qtyInCart(productId, exceptIndex) {
    return state.lines.reduce((sum, l, i) => (l.product_id === productId && i !== exceptIndex ? sum + Number(l.qty) : sum), 0);
  }

  function productMedia(p, cls) {
    const media = el('span', cls);
    if (p.image_url) {
      const img = document.createElement('img');
      img.src = p.image_url; img.alt = '';
      media.append(img);
    } else if (p.icon) {
      media.textContent = p.icon;           // emoji produk: data vendor (PELAN.md 11)
    } else {
      media.append(el('i', 'fa-solid fa-utensils'));
    }
    return media;
  }

  function renderProducts() {
    const grid = $('productGrid');
    const list = state.products.filter((p) => state.category === 'all' || p.category_id === state.category);
    grid.replaceChildren(...list.map((p) => {
      const col = el('div', 'col');
      const tile = el('button', 'kp-tile');
      tile.type = 'button';
      tile.dataset.productId = p.id;
      const stock = Number(p.stock);
      if (stock <= 0) {
        tile.disabled = true;
        tile.append(el('span', 'kp-tile-flag kp-flag-out', T.sold_out));
      } else if (Number(p.min_stock) > 0 && stock <= Number(p.min_stock)) {
        tile.append(el('span', 'kp-tile-flag kp-flag-low', fmt(T.stock_left, { qty: Number(stock) })));
      } else if (p.variations.length) {
        tile.append(el('span', 'kp-tile-flag kp-flag-var', T.has_options));
      }
      const body = el('span', 'kp-tile-body');
      body.append(el('span', 'kp-tile-name d-block', p.name), el('span', 'kp-tile-price d-block', 'RM ' + money(p.price)));
      tile.append(productMedia(p, 'kp-tile-media'), body);
      tile.addEventListener('click', () => pickProduct(p));
      col.append(tile);
      return col;
    }));
  }

  function pickProduct(p) {
    if (p.variations.length) { openVariant(p); return; }
    addLine(p, [], 1, '');
  }

  function addLine(p, optionIds, qty, note) {
    if (qtyInCart(p.id) + qty > Number(p.stock)) { notify(fmt(T.stock_short, { product: p.name })); return; }
    const sig = optionIds.slice().sort((a, b) => a - b).join(',') + '|' + note;
    const same = state.lines.find((l) => l.product_id === p.id && l.option_ids.slice().sort((a, b) => a - b).join(',') + '|' + (l.note || '') === sig);
    if (same) same.qty = Number(same.qty) + qty;
    else state.lines.push({ product_id: p.id, option_ids: optionIds, qty, note });
    notify(fmt(T.added, { product: p.name }));
    recalc();
  }

  // ===== MODAL VARIASI =====
  const variantModal = bootstrap.Modal.getOrCreateInstance($('variantModal'));
  let variant = null; // { product, qty }

  function openVariant(p) {
    variant = { product: p, qty: 1 };
    $('variantTitle').textContent = p.name;
    $('variantBase').textContent = fmt(T.base_price, { price: money(p.price) });
    $('variantThumb').replaceChildren(...productMedia(p, 'd-contents').childNodes);
    $('variantNote').value = '';
    $('variantQty').textContent = '1';
    const wrap = $('variantGroups');
    wrap.replaceChildren(...p.variations.map((g) => {
      const fs = el('fieldset', 'mb-4');
      const head = el('div', 'd-flex justify-content-between align-items-baseline mb-2');
      head.append(el('legend', 'h6 fw-bold mb-0 w-auto', g.name),
        el('span', 'kp-group-rule' + (g.required ? ' kp-group-rule-req' : ''),
          g.type === 'multi' ? T.rule_multi : (g.required ? T.rule_required : T.rule_one)));
      const list = el('div', 'd-flex flex-column gap-2');
      g.options.forEach((o, i) => {
        const id = 'opt' + o.id;
        const input = el('input', 'btn-check');
        input.type = g.type === 'multi' ? 'checkbox' : 'radio';
        input.name = 'group' + g.id;
        input.id = id;
        input.value = o.id;
        input.dataset.delta = o.price_delta;
        if (g.type === 'single' && g.required && i === 0) input.checked = true;
        const label = el('label', 'kp-option' + (g.type === 'multi' ? ' kp-option-multi' : ''));
        label.htmlFor = id;
        const mark = el('span', 'kp-option-mark');
        mark.append(el('i', 'fa-solid fa-check'));
        const delta = Number(o.price_delta);
        label.append(mark, document.createTextNode(o.label), el('span', 'kp-option-delta', (delta < 0 ? '−' : '+') + money(Math.abs(delta))));
        list.append(input, label);
      });
      fs.append(head, list);
      fs.dataset.required = g.required ? '1' : '0';
      fs.dataset.group = g.id;
      return fs;
    }));
    updateVariantPrice();
    variantModal.show();
  }

  function variantSelection() {
    return Array.from($('variantGroups').querySelectorAll('input:checked')).map((i) => Number(i.value));
  }

  function variantValid() {
    return Array.from($('variantGroups').querySelectorAll('fieldset')).every((fs) =>
      fs.dataset.required !== '1' || fs.querySelector('input:checked'));
  }

  function updateVariantPrice() {
    if (!variant) return;
    let unit = Number(variant.product.price);
    $('variantGroups').querySelectorAll('input:checked').forEach((i) => { unit += Number(i.dataset.delta); });
    unit = Math.max(0, unit); // calcUnitPrice()
    const btn = $('variantAdd');
    btn.disabled = !variantValid();
    btn.textContent = btn.disabled ? T.choose_required : fmt(T.add_to_cart, { amount: money(unit * variant.qty) });
  }

  $('variantGroups').addEventListener('change', updateVariantPrice);
  $('variantMinus').addEventListener('click', () => { if (variant && variant.qty > 1) { variant.qty--; $('variantQty').textContent = variant.qty; updateVariantPrice(); } });
  $('variantPlus').addEventListener('click', () => { if (variant) { variant.qty++; $('variantQty').textContent = variant.qty; updateVariantPrice(); } });
  $('variantAdd').addEventListener('click', () => {
    if (!variant || !variantValid()) return;
    const { product, qty } = variant;
    const options = variantSelection();
    const note = $('variantNote').value.trim();
    variantModal.hide();
    addLine(product, options, qty, note);
  });

  // ===== TROLI (angka dari pelayan) =====
  function discountPayload() {
    return { type: document.querySelector('input[name="discType"]:checked').value, value: $('manualDiscount').value.trim() };
  }

  async function recalc() {
    const seq = ++state.seq;
    if (!state.lines.length) { state.cart = null; renderCart(); return; }
    const res = await KP.post('../api/cashier/cart.php', { items: state.lines, discount: discountPayload() });
    if (seq !== state.seq) return; // jawapan lama, abaikan
    const dErr = $('discountError');
    dErr.classList.add('d-none');
    if (!res.ok) {
      if (res.fields && res.fields.discount) {
        dErr.textContent = res.fields.discount;
        dErr.classList.remove('d-none');
      } else {
        notify(res.error);
      }
      state.cart = null;
      $('payButton').disabled = true;
      return;
    }
    state.cart = res.data;
    // Pelayan menggabung baris sama kunci; ikut bentuk pelayan
    state.lines = res.data.lines.map((l) => ({ product_id: l.product_id, option_ids: l.option_ids, qty: l.qty, note: l.note || '' }));
    renderCart();
  }

  function stepper(index, qty) {
    const s = el('div', 'kp-stepper');
    const minus = el('button'); minus.type = 'button'; minus.setAttribute('aria-label', T.decrease); minus.append(el('i', 'fa-solid fa-minus'));
    const plus = el('button'); plus.type = 'button'; plus.setAttribute('aria-label', T.increase); plus.append(el('i', 'fa-solid fa-plus'));
    minus.addEventListener('click', () => changeQty(index, -1));
    plus.addEventListener('click', () => changeQty(index, 1));
    s.append(minus, el('span', '', qty), plus);
    return s;
  }

  function changeQty(index, delta) {
    const line = state.lines[index];
    if (!line) return;
    const next = Number(line.qty) + delta;
    const p = state.byId[line.product_id];
    if (delta > 0 && p && qtyInCart(line.product_id, index) + next > Number(p.stock)) { notify(fmt(T.stock_short, { product: p.name })); return; }
    if (next <= 0) state.lines.splice(index, 1);
    else line.qty = next;
    recalc();
  }

  function renderCart() {
    const box = $('cartLines');
    const c = state.cart;
    const lines = c ? c.lines : [];
    $('cartEmpty').classList.toggle('d-none', lines.length > 0);
    box.querySelectorAll('.kp-ticket-line').forEach((n) => n.remove());
    lines.forEach((l, i) => {
      const row = el('div', 'kp-ticket-line py-3');
      const top = el('div', 'd-flex justify-content-between gap-2');
      top.append(el('span', 'fw-semibold', l.product_name), el('span', 'fw-semibold kp-num', money(l.line_total)));
      row.append(top);
      if (l.variant_label) row.append(el('div', 'kp-ticket-variant', l.variant_label));
      if (l.note) row.append(el('div', 'kp-ticket-variant fst-italic', l.note));
      if (Number(l.discount_amount) > 0) {
        const promo = el('div', 'kp-ticket-promo');
        promo.append(el('i', 'fa-solid fa-tag me-1'), document.createTextNode((l.promotion_name || '') + ', −' + money(l.discount_amount)));
        row.append(promo);
      }
      const foot = el('div', 'd-flex justify-content-between align-items-center mt-2');
      foot.append(stepper(i, Number(l.qty)), el('small', 'text-body-secondary kp-num', fmt(T.per_unit, { price: money(l.unit_price) })));
      row.append(foot);
      box.append(row);
    });

    const show = (name, on) => document.querySelectorAll('[data-row="' + name + '"]').forEach((n) => n.classList.toggle('d-none', !on));
    $('sumSubtotal').textContent = money(c && c.subtotal);
    $('sumPromo').textContent = '−' + money(c && c.promo_discount);
    $('sumManual').textContent = '−' + money(c && c.manual_discount);
    show('promo', c && Number(c.promo_discount) > 0);
    show('manual', c && Number(c.manual_discount) > 0);
    $('sumTax').textContent = money(c && c.tax);
    if (c) $('sumTaxLabel').textContent = $('sumTaxLabel').textContent.replace(/[\d.]+%/, (Number(c.tax_rate) * 100).toFixed(2).replace(/\.?0+$/, '') + '%');
    $('sumTotal').textContent = money(c && c.total);
    $('cartSummary').textContent = c ? fmt(T.cart_summary, { count: Number(c.item_count) }) : $('cartSummary').dataset.empty;
    $('payButton').textContent = fmt(T.pay, { amount: money(c && c.total) });
    $('payButton').disabled = !c || !lines.length;
  }
  $('cartSummary').dataset.empty = $('cartSummary').textContent;

  let discountTimer = null;
  $('manualDiscount').addEventListener('input', () => { clearTimeout(discountTimer); discountTimer = setTimeout(recalc, 300); });
  document.querySelectorAll('input[name="discType"]').forEach((r) => r.addEventListener('change', recalc));
  $('clearCart').addEventListener('click', () => { state.lines = []; $('manualDiscount').value = ''; recalc(); });

  // ===== BAYARAN =====
  const payModal = bootstrap.Modal.getOrCreateInstance($('paymentModal'));
  const payError = $('paymentError');

  async function loadMethods() {
    const res = await KP.get('../api/cashier/payment-methods.php');
    if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
    state.methods = res.data;
    $('methodList').replaceChildren(...state.methods.map((m, i) => {
      const col = el('div', 'col-4');
      const input = el('input', 'btn-check');
      input.type = 'radio'; input.name = 'pay'; input.id = 'pay' + m.id; input.value = m.id;
      if (i === 0) input.checked = true;
      const label = el('label', 'btn kp-method');
      label.htmlFor = input.id;
      label.append(el('i', 'fa-solid ' + (m.icon || 'fa-money-bill')), document.createTextNode(m.label));
      input.addEventListener('change', selectMethod);
      col.append(input, label);
      return col;
    }));
  }

  // suggestCashAmounts() dari js/data.js (kekal di JS — hal paparan, PELAN.md 16)
  function suggestCash(total) {
    const rounded = Math.ceil(total * 20 - 1e-9) / 20;
    const amounts = [rounded];
    [1, 5, 10, 20, 50, 100].forEach((note) => {
      const v = Math.ceil(total / note) * note;
      if (v > 0 && !amounts.some((a) => Math.abs(a - v) < 0.001)) amounts.push(v);
    });
    return amounts.filter((v) => v >= total).sort((a, b) => a - b).slice(0, 4);
  }

  function selectMethod() {
    const id = Number(document.querySelector('input[name="pay"]:checked').value);
    state.method = state.methods.find((m) => Number(m.id) === id);
    const cash = state.method && Number(state.method.needs_cash) === 1;
    $('cashSection').classList.toggle('d-none', !cash);
    const note = $('methodNote');
    note.classList.toggle('d-none', cash || !state.method.note);
    note.querySelector('span').textContent = state.method.note || '';
    updateChange();
  }

  function updateChange() {
    const total = Number(state.cart ? state.cart.total : 0);
    const cash = Number(String($('cashIn').value).replace(',', '.')) || 0;
    const diff = Math.round(cash * 100) - Math.round(total * 100);
    $('changeAmount').textContent = 'RM ' + money(Math.max(0, diff) / 100);
    $('changeAmount').classList.toggle('text-danger', diff < 0);
  }
  $('cashIn').addEventListener('input', updateChange);

  $('payButton').addEventListener('click', () => {
    if (!state.cart) return;
    KP.hideAlert(payError);
    const total = Number(state.cart.total);
    $('payDue').textContent = 'RM ' + money(total);
    $('cashIn').value = money(total);
    $('cashSuggest').replaceChildren(...suggestCash(total).map((v, i) => {
      const b = el('button', 'btn btn-light btn-sm kp-pill kp-num', i === 0 && Math.abs(v - total) > 0.001 ? fmt(T.rounded, { amount: money(v) }) : (Number.isInteger(v) ? String(v) : money(v)));
      b.type = 'button';
      b.addEventListener('click', () => { $('cashIn').value = money(v); updateChange(); });
      return b;
    }));
    selectMethod();
    payModal.show();
  });
  $('paymentModal').addEventListener('shown.bs.modal', () => { if (!$('cashSection').classList.contains('d-none')) $('cashIn').select(); });

  $('paymentForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (!state.cart || !state.method) return;
    KP.hideAlert(payError);
    const cash = Number(state.method.needs_cash) === 1 ? $('cashIn').value.trim().replace(',', '.') : null;
    if (cash !== null && Math.round(Number(cash) * 100) < Math.round(Number(state.cart.total) * 100)) {
      KP.showAlert(payError, T.cash_short);
      return;
    }
    const btn = $('confirmPay');
    btn.disabled = true;
    const res = await KP.post('../api/cashier/checkout.php', {
      items: state.lines, discount: discountPayload(),
      payment_method_id: state.method.id, cash_received: cash,
    });
    btn.disabled = false;
    if (!res.ok) {
      KP.showAlert(payError, (res.fields && Object.values(res.fields)[0]) || res.error);
      if (res.status === 409) loadProducts(); // stok berubah: muat semula katalog
      return;
    }
    payModal.hide();
    state.lines = [];
    $('manualDiscount').value = '';
    state.cart = null;
    renderCart();
    loadProducts();
    showDone(res.data);
  });

  // ===== SELESAI =====
  const doneModal = bootstrap.Modal.getOrCreateInstance($('doneModal'));
  let donePaper = null;
  async function showDone(sale) {
    $('doneReceiptNo').textContent = sale.receipt_no;
    const hasChange = sale.change_amount !== null && sale.change_amount !== undefined;
    $('doneChangeBox').classList.toggle('d-none', !hasChange);
    $('doneChange').textContent = 'RM ' + money(sale.change_amount);
    $('doneReceipt').replaceChildren();
    doneModal.show();
    const res = await KP.get('../api/cashier/receipt.php?id=' + encodeURIComponent(sale.id));
    if (res.ok) donePaper = KPReceipt.render($('doneReceipt'), res.data);
  }
  $('printReceipt').addEventListener('click', () => KPReceipt.print(donePaper));

  loadProducts();
  loadMethods();
});
