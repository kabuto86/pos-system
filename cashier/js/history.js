// Sejarah transaksi syif semasa + pratonton resit. Data dari api/cashier/.
document.addEventListener('DOMContentLoaded', () => {
  const T = JSON.parse(document.getElementById('historyText').textContent);
  const fmt = (s, p) => String(s).replace(/\{(\w+)\}/g, (m, k) => (p && k in p ? p[k] : m));
  const money = (v) => Number(v || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const $ = (id) => document.getElementById(id);
  const el = KPReceipt.el;
  const errorBox = $('historyError');
  let offset = 0;
  let activeId = null;
  let timer = null;

  function query() {
    const status = document.querySelector('input[name="txnFilter"]:checked').value;
    return 'status=' + encodeURIComponent(status) + '&q=' + encodeURIComponent($('historySearch').value.trim());
  }

  async function load(append) {
    if (!append) offset = 0;
    const res = await KP.get('../api/cashier/transactions.php?' + query() + '&offset=' + offset);
    if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
    KP.hideAlert(errorBox);
    const d = res.data;
    $('historySummary').textContent = fmt(T.summary, { count: d.summary.count, total: money(d.summary.total) });
    const body = $('historyRows');
    if (!append) body.replaceChildren();
    d.rows.forEach((r) => body.append(row(r)));
    if (!body.children.length) {
      const tr = el('tr');
      const td = el('td', 'text-center text-body-secondary py-5', T.empty);
      td.colSpan = 6;
      tr.append(td);
      body.append(tr);
    }
    offset += d.rows.length;
    $('historyMore').classList.toggle('d-none', !d.has_more);
  }

  function row(r) {
    const tr = el('tr', 'kp-txn-row' + (r.status === 'void' ? ' kp-txn-void' : '') + (r.id === activeId ? ' kp-txn-active' : ''));
    tr.dataset.id = r.id;
    tr.tabIndex = 0;
    const cell = (cls, text) => el('td', cls, text);
    const tag = el('span', 'kp-tag ' + (r.status === 'void' ? 'kp-tag-void' : 'kp-tag-paid'), r.status === 'void' ? T.void : T.paid);
    const tagCell = cell('text-end');
    tagCell.append(tag);
    tr.append(
      cell('fw-bold', r.receipt_no),
      cell('', r.time),
      cell('d-none d-md-table-cell', fmt(T.items, { order: r.order_label, count: r.item_count })),
      cell('d-none d-sm-table-cell', r.payment_label || '-'),
      cell('text-end fw-bold kp-txn-total', money(r.total)),
      tagCell
    );
    tr.addEventListener('click', () => preview(r.id));
    tr.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') preview(r.id); });
    return tr;
  }

  async function preview(id) {
    activeId = id;
    document.querySelectorAll('.kp-txn-row').forEach((tr) => tr.classList.toggle('kp-txn-active', Number(tr.dataset.id) === id));
    const res = await KP.get('../api/cashier/receipt.php?id=' + encodeURIComponent(id));
    if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
    $('previewTitle').textContent = res.data.receipt_no;
    $('previewSub').textContent = fmt(T.preview, { width: res.data.paper_width });
    KPReceipt.render($('previewBody'), res.data);
    $('reprint').disabled = false;
  }

  // Cetak semula melalui print/receipt.php: pelayan menanda SALINAN jika resit sudah pernah dicetak
  $('reprint').addEventListener('click', async () => {
    if (activeId === null) return;
    if (!(await KPPrint.receipt(activeId))) KP.showAlert(errorBox, T.print_failed);
  });
  $('historyMore').addEventListener('click', () => load(true));
  document.querySelectorAll('input[name="txnFilter"]').forEach((r) => r.addEventListener('change', () => load(false)));
  $('historySearch').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => load(false), 300); });
  load(false);
});
