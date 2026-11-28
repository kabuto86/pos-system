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

  render(container, r) {
    const L = r.labels;
    const wide = r.paper_width === 80;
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
    add(centerLines([r.outlet_name, ...String(r.shop_address || '').split('\n'), r.shop_phone ? L.tel + ' ' + r.shop_phone : '']));
    if (r.void) add(KPReceipt.el('div', 'kp-receipt-void', L.void));
    else add(KPReceipt.rule());

    if (wide) {
      add(KPReceipt.row(L.receipt + ' ' + r.receipt_no, r.date));
      add(KPReceipt.row(L.cashier + ' ' + (r.cashier_name || '-'), r.terminal_name || ''));
      add(KPReceipt.row(L.order, r.order_label));
    } else {
      add(KPReceipt.row(L.receipt, r.receipt_no));
      add(KPReceipt.row(L.date, r.date));
      add(KPReceipt.row(L.cashier, r.cashier_name || '-'));
      if (r.order_label) add(KPReceipt.row(L.order, r.order_label));
    }
    add(KPReceipt.rule());

    r.items.forEach((i) => {
      const name = i.qty + ' x ' + i.product_name + (wide ? ' @ ' + money(i.unit_price) : '');
      add(KPReceipt.row(name, money(i.line_total)));
      if (i.variant_label) add(KPReceipt.el('div', 'kp-receipt-sub', i.variant_label));
      if (Number(i.discount_amount) > 0) add(KPReceipt.row(i.promotion_name || L.promo_discount, '-' + money(i.discount_amount), 'kp-receipt-sub'));
    });
    add(KPReceipt.rule());

    add(KPReceipt.row(L.subtotal, money(r.subtotal)));
    if (Number(r.promo_discount) > 0) add(KPReceipt.row(L.promo_discount, '-' + money(r.promo_discount)));
    if (Number(r.manual_discount) > 0) add(KPReceipt.row(L.manual_discount, '-' + money(r.manual_discount)));
    if (Number(r.tax) > 0) add(KPReceipt.row(L.tax, money(r.tax)));
    if (Number(r.service_charge) > 0) add(KPReceipt.row(L.service_charge, money(r.service_charge)));
    if (Number(r.packaging_fee) > 0) add(KPReceipt.row(L.packaging_fee, money(r.packaging_fee)));
    add(KPReceipt.row(L.total, money(r.total), 'kp-receipt-total'));
    if (!r.void) {
      add(KPReceipt.row(r.payment_label || '-', money(r.needs_cash && r.cash_received ? r.cash_received : r.total)));
      if (r.needs_cash && r.change_amount !== null) add(KPReceipt.row(L.change, money(r.change_amount)));
    }
    add(KPReceipt.rule());

    if (r.void) {
      add(KPReceipt.el('div', '', L.void_by));
      if (r.void.reason) add(KPReceipt.el('div', '', L.void_reason));
      add(KPReceipt.el('div', 'kp-receipt-center mt-2', L.copy));
    } else {
      add(centerLines(String(r.footer || '').split('\n')));
    }

    container.replaceChildren(paper);
    return paper;
  },

  // Cetak satu resit sahaja: salin ke #printArea (d-none d-print-block)
  print(paper) {
    const area = document.getElementById('printArea');
    if (!area || !paper) return;
    area.replaceChildren(paper.cloneNode(true));
    window.print();
  },
};
