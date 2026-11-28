// Import CSV: pilih fail -> pratonton pelayan (tiada apa disimpan) -> Import
// menghantar fail SAMA bersama checksum pratonton -> Siap.
document.addEventListener('DOMContentLoaded', () => {
  const T = KPAdmin.text();
  const $ = (id) => document.getElementById(id);
  const pageError = $('pageError');
  const fileInput = $('csvFile');
  const dropzone = $('dropzone');
  const fileError = dropzone.querySelector('[data-error-for="file"]');
  const importBtn = $('importBtn');
  const SHOWN = 10;
  let file = null;
  let plan = null;

  function step(active) {
    document.querySelectorAll('[data-step]').forEach((s) => {
      const n = Number(s.dataset.step);
      s.classList.toggle('kp-step-done', n < active);
      s.classList.toggle('kp-step-active', n === active);
      const num = s.querySelector('.kp-step-num');
      num.replaceChildren();
      if (n < active) { const i = document.createElement('i'); i.className = 'fa-solid fa-check'; num.append(i); } else { num.textContent = n; }
    });
  }
  step(2);

  const dup = () => document.querySelector('input[name="dup"]:checked').value;
  const n = (v) => Number(v).toLocaleString('en-US');
  const cell = (tr, text, cls) => { const td = document.createElement('td'); if (cls) td.className = cls; td.textContent = text; tr.append(td); return td; };

  async function send(mode) {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('mode', mode);
    fd.append('dup', dup());
    fd.append('outlet_id', $('stockOutlet').value);
    if (mode === 'import' && plan) fd.append('checksum', plan.checksum);
    return KPAdmin.upload('../api/admin/products-import.php', fd);
  }

  async function preview() {
    KP.hideAlert(pageError);
    fileError.classList.add('d-none');
    const res = await send('preview');
    if (!res.ok) {
      if (res.fields && res.fields.file) {
        fileError.textContent = res.fields.file;
        fileError.classList.remove('d-none');
        showUpload();
      } else {
        KP.showAlert(pageError, res.error);
      }
      return;
    }
    plan = res.data;
    render();
  }

  function showUpload() {
    $('uploadStep').classList.remove('d-none');
    $('reviewStep').classList.add('d-none');
    step(2);
  }

  function changeText(c) {
    const label = { name: T.fieldName, price: T.fieldPrice, cost: T.fieldCost }[c.field];
    const frag = document.createDocumentFragment();
    frag.append(document.createTextNode(label + ' '));
    if (c.field !== 'name') {
      const old = document.createElement('span');
      old.className = 'text-body-secondary text-decoration-line-through';
      old.textContent = c.from === null ? T.empty : KPAdmin.money(c.from);
      frag.append(old, document.createTextNode(' '));
    }
    frag.append(document.createTextNode('→ '));
    const strong = document.createElement('strong');
    strong.textContent = c.field === 'name' ? c.to : KPAdmin.money(c.to);
    frag.append(strong);
    return frag;
  }

  function renderUpdates(all) {
    const body = $('updatesRows');
    body.replaceChildren();
    (all ? plan.updates : plan.updates.slice(0, SHOWN)).forEach((u) => {
      const tr = document.createElement('tr');
      const td = cell(tr, u.name);
      const code = document.createElement('div');
      code.className = 'kp-code';
      code.textContent = u.barcode || u.sku || '';
      td.append(code);
      const changes = document.createElement('td');
      changes.className = 'kp-num';
      u.changes.forEach((c, i) => {
        if (i) changes.append(document.createTextNode(' · '));
        changes.append(changeText(c));
      });
      tr.append(changes);
      body.append(tr);
    });
    const more = $('showAllUpdates');
    more.classList.toggle('d-none', all || plan.updates.length <= SHOWN);
    more.querySelector('span').textContent = KPAdmin.fmt(T.showAll, { count: n(plan.updates.length) });
  }

  function render() {
    $('uploadStep').classList.add('d-none');
    $('reviewStep').classList.remove('d-none');
    step(3);
    const c = plan.counts;
    $('fileName').textContent = plan.file.name;
    $('fileMeta').textContent = KPAdmin.fmt(T.meta, { rows: n(plan.file.rows), size: Math.max(1, Math.round(plan.file.size / 1024)) + ' KB' });
    $('countNew').textContent = n(c.new);
    const skipping = plan.dup === 'skip';
    $('countExistingLabel').textContent = skipping ? T.countSkip : T.countUpdate;
    $('countUpdate').textContent = n(skipping ? c.skipped : c.update);
    $('countErrors').textContent = n(c.errors);

    const updatesPanel = $('updatesPanel');
    updatesPanel.classList.toggle('d-none', !plan.updates.length);
    $('updatesTitle').textContent = KPAdmin.fmt(T.updatesTitle, { count: n(plan.updates.length) });
    renderUpdates(false);

    const errorsPanel = $('errorsPanel');
    errorsPanel.classList.toggle('d-none', !plan.errors.length);
    $('errorsTitle').textContent = KPAdmin.fmt(T.errorsTitle, { count: n(plan.errors.length) });
    const eBody = $('errorsRows');
    eBody.replaceChildren();
    plan.errors.slice(0, SHOWN).forEach((er) => {
      const tr = document.createElement('tr');
      cell(tr, er.line, 'kp-num fw-bold');
      cell(tr, er.name || T.empty, er.name ? '' : 'text-body-secondary');
      cell(tr, er.problem, 'text-danger');
      eBody.append(tr);
    });
    const more = $('errorsMore');
    more.classList.toggle('d-none', plan.errors.length <= SHOWN);
    more.textContent = KPAdmin.fmt(T.errorsMore, { count: n(plan.errors.length - SHOWN) });

    const cats = $('newCats');
    cats.replaceChildren();
    plan.new_categories.forEach((cat) => {
      const chip = document.createElement('span');
      chip.className = 'kp-chip';
      const count = document.createElement('span');
      count.className = 'text-body-secondary';
      count.textContent = n(cat.count);
      chip.append(document.createTextNode(cat.name + ' '), count);
      cats.append(chip);
    });
    $('newCatsPanel').classList.toggle('d-none', !plan.new_categories.length);

    const left = [];
    if (c.errors) left.push(KPAdmin.fmt(T.leftOut, { count: n(c.errors) }));
    if (c.unchanged) left.push(KPAdmin.fmt(T.unchanged, { count: n(c.unchanged) }));
    $('leftOut').textContent = left.join(' ');
    const total = c.new + c.update;
    importBtn.disabled = total === 0;
    importBtn.querySelector('span').textContent = total ? KPAdmin.fmt(T.importN, { count: n(total) }) : T.nothing;
  }

  function pick(f) {
    if (!f) return;
    file = f;
    plan = null;
    preview();
  }

  fileInput.addEventListener('change', () => { pick(fileInput.files[0]); fileInput.value = ''; });
  ['dragenter', 'dragover'].forEach((t) => dropzone.addEventListener(t, (ev) => { ev.preventDefault(); dropzone.classList.add('kp-dropzone-over'); }));
  ['dragleave', 'drop'].forEach((t) => dropzone.addEventListener(t, (ev) => { ev.preventDefault(); dropzone.classList.remove('kp-dropzone-over'); }));
  dropzone.addEventListener('drop', (ev) => pick(ev.dataTransfer.files[0]));
  $('changeFile').addEventListener('click', () => { showUpload(); fileInput.click(); });
  document.querySelectorAll('input[name="dup"]').forEach((r) => r.addEventListener('change', () => { if (file) preview(); }));
  $('showAllUpdates').addEventListener('click', () => renderUpdates(true));

  $('downloadErrors').addEventListener('click', () => {
    const q = (v) => '"' + String(v).replace(/"/g, '""') + '"';
    const lines = [T.errorsCsv].concat(plan.errors.map((er) => [er.line, er.name, er.problem].map(q).join(',')));
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'ralat-import.csv';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  });

  importBtn.addEventListener('click', async () => {
    importBtn.disabled = true;
    KP.hideAlert(pageError);
    const res = await send('import');
    if (!res.ok) {
      KP.showAlert(pageError, res.error);
      if (res.status === 409) await preview(); else importBtn.disabled = false;
      return;
    }
    const r = res.data.result;
    $('reviewStep').classList.add('d-none');
    $('doneStep').classList.remove('d-none');
    $('doneText').textContent = KPAdmin.fmt(T.done, { created: n(r.created), updated: n(r.updated), categories: n(r.categories_created) });
    step(4);
  });
});
