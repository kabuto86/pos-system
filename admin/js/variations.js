// Editor pilihan & variasi halaman penuh. Keadaan disimpan dalam DOM; Simpan
// menghantar SEMUA kumpulan & pilihan mengikut susunan di skrin. Kod dipapar
// berkunci untuk rekod sedia ada; rekod baharu dapat kod dari pelayan (dijana
// dari label) selepas disimpan.
document.addEventListener('DOMContentLoaded', () => {
  const T = KPAdmin.text();
  const data = KPAdmin.text('variationData');
  const resultsBox = document.getElementById('addToResults');
  setupProductSearch();
  if (!data) return;

  const groupsBox = document.getElementById('groups');
  const groupTpl = document.getElementById('groupTpl');
  const optionTpl = document.getElementById('optionTpl');
  const pageError = document.getElementById('pageError');
  const savedAlert = document.getElementById('savedAlert');
  const saveBtn = document.getElementById('saveBtn');
  const noGroups = document.getElementById('noGroups');
  const basePrice = Number(data.product.price);
  let uid = 0;
  let dirty = false;

  function lockIcon(code) {
    const frag = document.createDocumentFragment();
    const i = document.createElement('i');
    i.className = 'fa-solid fa-lock me-1';
    i.title = T.locked;
    frag.append(i, document.createTextNode(code));
    return frag;
  }

  function addOption(tbody, o) {
    const tr = optionTpl.content.firstElementChild.cloneNode(true);
    tr.dataset.id = o.id || '';
    tr.querySelector('[data-o="label"]').value = o.label || '';
    tr.querySelector('[data-o="price_delta"]').value = o.price_delta !== undefined ? KPAdmin.money(o.price_delta) : '0.00';
    tr.querySelector('[data-o="active"]').checked = o.active !== false;
    const code = tr.querySelector('[data-code]');
    if (o.code) code.append(lockIcon(o.code)); else code.textContent = T.newCode;
    if (o.active === false) tr.classList.add('kp-txn-void');
    tbody.append(tr);
    return tr;
  }

  function addGroup(g) {
    const sec = groupTpl.content.firstElementChild.cloneNode(true);
    const n = ++uid;
    sec.dataset.id = g.id || '';
    const name = sec.querySelector('[data-g="name"]');
    name.id = 'gname' + n;
    sec.querySelector('[data-name-label]').htmlFor = name.id;
    name.value = g.name || '';
    sec.querySelectorAll('[data-g="type"]').forEach((radio, i) => {
      radio.name = 'gtype' + n;
      radio.id = 'gtype' + n + '_' + i;
      radio.nextElementSibling.htmlFor = radio.id;
      radio.checked = radio.value === (g.type || 'single');
    });
    const req = sec.querySelector('[data-g="required"]');
    req.id = 'greq' + n;
    req.nextElementSibling.htmlFor = req.id;
    req.checked = !!g.required;
    const codeSpan = sec.querySelector('[data-group-code]');
    if (g.code) { codeSpan.className = 'kp-code'; codeSpan.append(lockIcon(g.code)); } else { codeSpan.textContent = T.newCode; }
    const tbody = sec.querySelector('[data-options]');
    (g.options || []).forEach((o) => addOption(tbody, o));
    groupsBox.append(sec);
    return sec;
  }

  data.groups.forEach(addGroup);
  refresh();

  // ---- julat harga di kaunter (paparan sahaja) ----
  function refresh() {
    noGroups.classList.toggle('d-none', groupsBox.children.length > 0);
    let min = basePrice, max = basePrice;
    groupsBox.querySelectorAll('[data-group]').forEach((sec) => {
      const multi = sec.querySelector('[data-g="type"][value="multi"]').checked;
      const required = sec.querySelector('[data-g="required"]').checked;
      const deltas = [...sec.querySelectorAll('[data-option]')]
        .filter((tr) => tr.querySelector('[data-o="active"]').checked)
        .map((tr) => Number(tr.querySelector('[data-o="price_delta"]').value) || 0);
      if (!deltas.length) return;
      if (multi) {
        min += deltas.filter((d) => d < 0).reduce((a, b) => a + b, 0);
        max += deltas.filter((d) => d > 0).reduce((a, b) => a + b, 0);
      } else {
        const lo = Math.min(...deltas), hi = Math.max(...deltas);
        min += required ? lo : Math.min(0, lo);
        max += required ? hi : Math.max(0, hi);
      }
    });
    document.getElementById('priceRange').textContent = KPAdmin.fmt(T.range, { min: KPAdmin.money(min), max: KPAdmin.money(max) });
  }

  function changed() {
    dirty = true;
    savedAlert.classList.add('d-none');
    refresh();
  }

  groupsBox.addEventListener('input', changed);
  groupsBox.addEventListener('change', (ev) => {
    if (ev.target.matches('[data-o="active"]')) ev.target.closest('tr').classList.toggle('kp-txn-void', !ev.target.checked);
    changed();
  });
  groupsBox.addEventListener('click', (ev) => {
    const btn = ev.target.closest('button');
    if (!btn) return;
    if (btn.matches('[data-add-option]')) {
      const tr = addOption(btn.closest('[data-group]').querySelector('[data-options]'), {});
      tr.querySelector('[data-o="label"]').focus();
      changed();
    } else if (btn.matches('[data-remove-option]')) {
      btn.closest('tr').remove();
      changed();
    } else if (btn.matches('[data-remove-group]')) {
      const sec = btn.closest('[data-group]');
      const name = sec.querySelector('[data-g="name"]').value;
      if (window.confirm(KPAdmin.fmt(T.removeGroup, { name }))) { sec.remove(); changed(); }
    }
  });
  document.getElementById('addGroup').addEventListener('click', () => {
    const sec = addGroup({ type: 'single', required: false, options: [{}] });
    sec.querySelector('[data-g="name"]').focus();
    changed();
  });

  // ---- seret untuk susun (kumpulan & pilihan) ----
  let dragged = null;
  groupsBox.addEventListener('dragstart', (ev) => {
    const handle = ev.target.closest('[data-group-handle], [data-option-handle]');
    if (!handle) return;
    dragged = handle.matches('[data-group-handle]') ? handle.closest('[data-group]') : handle.closest('tr');
    dragged.classList.add('kp-sortable-ghost');
    ev.dataTransfer.effectAllowed = 'move';
    ev.dataTransfer.setData('text/plain', '');
  });
  groupsBox.addEventListener('dragend', () => {
    if (dragged) { dragged.classList.remove('kp-sortable-ghost'); changed(); }
    dragged = null;
  });
  groupsBox.addEventListener('dragover', (ev) => {
    if (!dragged) return;
    const isGroup = dragged.matches('[data-group]');
    const over = ev.target.closest(isGroup ? '[data-group]' : 'tr[data-option]');
    if (!over || over === dragged || (!isGroup && over.parentNode !== dragged.parentNode)) return;
    ev.preventDefault();
    const rect = over.getBoundingClientRect();
    over.parentNode.insertBefore(dragged, ev.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
  });

  // ---- simpan ----
  function collect() {
    return [...groupsBox.querySelectorAll('[data-group]')].map((sec, gi) => {
      sec.querySelectorAll('[data-g="name"]').forEach((i) => { i.dataset.field = `groups.${gi}.name`; });
      sec.querySelector('[data-g-error="name"]').dataset.errorFor = `groups.${gi}.name`;
      sec.querySelector('[data-g-error="options"]').dataset.errorFor = `groups.${gi}.options`;
      const options = [...sec.querySelectorAll('[data-option]')].map((tr, oi) => {
        ['label', 'price_delta'].forEach((f) => {
          tr.querySelector(`[data-o="${f}"]`).dataset.field = `groups.${gi}.options.${oi}.${f}`;
          tr.querySelector(`[data-o-error="${f}"]`).dataset.errorFor = `groups.${gi}.options.${oi}.${f}`;
        });
        return {
          id: tr.dataset.id ? Number(tr.dataset.id) : null,
          label: tr.querySelector('[data-o="label"]').value,
          price_delta: tr.querySelector('[data-o="price_delta"]').value,
          active: tr.querySelector('[data-o="active"]').checked,
        };
      });
      return {
        id: sec.dataset.id ? Number(sec.dataset.id) : null,
        name: sec.querySelector('[data-g="name"]').value,
        type: sec.querySelector('[data-g="type"]:checked').value,
        required: sec.querySelector('[data-g="required"]').checked,
        options,
      };
    });
  }

  saveBtn.addEventListener('click', async () => {
    const groups = collect();
    KPAdmin.clearErrors(groupsBox);
    KP.hideAlert(pageError);
    saveBtn.disabled = true;
    const res = await KP.post('../api/admin/variations-save.php', { product_id: data.product.id, groups });
    saveBtn.disabled = false;
    if (!res.ok) {
      KP.showAlert(pageError, res.error);
      KPAdmin.showErrors(groupsBox, res.fields);
      return;
    }
    groupsBox.replaceChildren();
    res.data.groups.forEach(addGroup);
    dirty = false;
    refresh();
    savedAlert.classList.remove('d-none');
    // Kemas kini bilangan kumpulan pada senarai kiri
    const nav = document.getElementById('productNav');
    let link = nav.querySelector(`a[href$="product=${data.product.id}"]`);
    if (!link && res.data.groups.length) {
      link = document.createElement('a');
      link.href = 'variations.php?product=' + data.product.id;
      link.className = 'nav-link active d-flex justify-content-between align-items-center';
      link.setAttribute('aria-current', 'true');
      link.append(document.createTextNode(data.product.name), document.createElement('span'));
      link.lastChild.className = 'small fw-normal';
      nav.querySelectorAll('.active').forEach((a) => { a.classList.remove('active'); a.removeAttribute('aria-current'); });
      nav.append(link);
    }
    if (link) link.querySelector('span').textContent = KPAdmin.fmt(T.groupsCount, { count: res.data.groups.length });
  });

  window.addEventListener('beforeunload', (ev) => {
    if (dirty) { ev.preventDefault(); ev.returnValue = T.unsaved; }
  });

  // ---- tambah pilihan pada produk lain (carian katalog admin) ----
  function setupProductSearch() {
    const input = document.getElementById('addTo');
    let timer = null;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(async () => {
        const q = input.value.trim();
        resultsBox.replaceChildren();
        if (q.length < 2) return;
        const res = await KP.get('../api/admin/products.php?per_page=8&q=' + encodeURIComponent(q));
        if (!res.ok) return;
        if (!res.data.rows.length) {
          const p = document.createElement('div');
          p.className = 'small text-body-secondary px-2';
          p.textContent = T.noResults;
          resultsBox.append(p);
          return;
        }
        res.data.rows.forEach((row) => {
          const a = document.createElement('a');
          a.className = 'list-group-item list-group-item-action small';
          a.href = 'variations.php?product=' + row.id;
          a.textContent = row.name;
          resultsBox.append(a);
        });
      }, 250);
    });
  }
});
