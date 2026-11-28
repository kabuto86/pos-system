// Lukis resit (data dari api/cashier/receipt.php) seperti mockup receipt/index.html.
// Semua teks melalui textContent — nama produk ialah data vendor, bukan HTML.
// Label resit sudah dalam bahasa vendor (PELAN.md 7.11).
const KPReceipt = {
  el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  },

  row(left, right, extra) {
    const r = KPReceipt.el('div', 'kp-receipt-row' + (extra ? ' ' + extra : ''));
    r.append(KPReceipt.el('span', '', left), KPReceipt.el('span', '', right));
    return r;
  },

  rule() {
    return KPReceipt.el('hr', 'kp-receipt-rule');
  },

  // Pratonton skrin — susun atur sama seperti print/receipt.php (mockup receipt/thermal.html).
  // Skrin kekal papar emoji; kertas sebenar dicetak oleh print.js (tanpa emoji).
  render(container, r) {
    const L = r.labels;
    const refund = r.type === 'refund';
    const paper = KPReceipt.el('div', 'kp-receipt kp-receipt-' + r.paper_width + ' kp-receipt-paper mx-auto');
    const add = (...nodes) => paper.append(...nodes);
    const money = (v) => Number(v).toFixed(2);
    const centerLines = (lines) => {
      const c = KPReceipt.el('div', 'kp-receipt-center');
      lines.filter(Boolean).forEach((line, i) => {
        if (i) c.append(document.createElement('br'));
        c.append(document.createTextNode(line));
      });
      return c;
    };

    add(KPReceipt.el('div', 'kp-receipt-shop', r.shop_name));
    add(centerLines([r.outlet_name, ...(r.address_lines || []), r.shop_phone ? L.tel + ' ' + r.shop_phone : '']));
    if (r.mark) add(KPReceipt.el('div', 'kp-receipt-mark', r.mark === 'void' ? L.void : L.refund));
    else add(KPReceipt.rule());

    add(KPReceipt.row(L.receipt, r.receipt_no));
    if (refund && r.ref_receipt_no) add(KPReceipt.row(L.original, r.ref_receipt_no));
    add(KPReceipt.row(L.date, r.date));
    add(KPReceipt.row(L.cashier, r.cashier_name || '-'));
    if (r.terminal_name) add(KPReceipt.row(L.terminal, r.terminal_name));
    if (r.order_type !== 'counter') add(KPReceipt.row(L.order, r.order_label));
    add(KPReceipt.rule());

    r.items.forEach((i) => {
      add(KPReceipt.row(i.product_name + ' x' + i.qty + (i.tax_mark ? ' *' : ''), (refund ? '-' : '') + money(i.line_total)));
      if (i.variant_label) add(KPReceipt.el('div', 'kp-receipt-sub', i.variant_label));
      if (i.note) add(KPReceipt.el('div', 'kp-receipt-sub', i.note));
      if (Number(i.discount_amount) > 0) add(KPReceipt.row(i.promotion_name || L.promo_discount, '-' + money(i.discount_amount), 'kp-receipt-sub'));
    });
    add(KPReceipt.rule());

    add(KPReceipt.row(L.subtotal, money(r.subtotal)));
    if (Number(r.discount) > 0) add(KPReceipt.row(L.discount, '-' + money(r.discount)));
    if (Number(r.tax_rate) > 0) add(KPReceipt.row(L.tax, money(r.tax)));
    if (Number(r.service_charge) > 0 || r.order_type === 'dine_in') add(KPReceipt.row(L.service_charge, money(r.service_charge)));
    if (Number(r.packaging_fee) > 0) add(KPReceipt.row(L.packaging_fee, money(r.packaging_fee)));
    add(KPReceipt.row(L.total, money(r.total), 'kp-receipt-total'));
    if (!r.void) {
      const cash = r.needs_cash && r.cash_received !== null && !refund;
      add(KPReceipt.row(r.payment_label || L.cash, money(cash ? r.cash_received : r.total)));
      if (cash && r.change_amount !== null) add(KPReceipt.row(L.change, money(r.change_amount)));
    }
    add(KPReceipt.rule());

    if (r.void) {
      add(KPReceipt.el('div', '', L.void_by));
      if (r.void.reason) add(KPReceipt.el('div', '', L.void_reason));
      add(KPReceipt.el('div', 'kp-receipt-note mt-2', L.not_sale));
    } else {
      add(centerLines([r.tax_marked ? L.tax_note : '', ...(r.footer_lines || [])]));
    }

    container.replaceChildren(paper);
    return paper;
  },
};
