<?php
// Skrin jualan mod runcit (Fasa 4, mockup cashier/retail.html). TROLI ialah
// kawasan utama — tiada jubin produk (keputusan Sufi 28 Nov 2026).
// Medan imbas sentiasa berfokus: pengimbas USB menaip digit + Enter.
// Huruf -> senarai hasil carian (nama / barcode / SKU), anak panah + Enter.
// Id ringkasan/diskaun/bayar sama dengan mod kaunter supaya pos.js dikongsi.
?>
  <div class="row g-0 flex-grow-1 overflow-hidden">

    <main class="col-md-7 col-lg-8 col-xl-9 d-flex flex-column h-100 px-3 px-lg-4 pt-3">
      <div class="alert alert-danger small py-2 d-none mb-3" role="alert" id="posError"><span data-alert-text></span></div>

      <div class="position-relative mb-3 flex-shrink-0">
        <div class="kp-search">
          <i class="fa-solid fa-barcode"></i>
          <input type="text" class="form-control" id="scanInput" placeholder="<?= e(t('scan.placeholder')) ?>" aria-label="<?= e(t('scan.label')) ?>"
                 autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" maxlength="64" autofocus
                 role="combobox" aria-expanded="false" aria-controls="searchResults" aria-autocomplete="list">
          <span class="kp-status kp-status-live text-nowrap d-none d-md-inline-flex" id="scanReady"><?= e(t('scan.ready')) ?></span>
          <span class="kp-kbd d-none d-sm-inline">F2</span>
        </div>
        <div class="dropdown-menu kp-search-results shadow" id="searchResults" role="listbox" aria-label="<?= e(t('scan.results')) ?>">
          <div class="d-flex justify-content-between px-2 pt-1 pb-2 small text-body-secondary">
            <span id="searchSummary"></span>
            <span class="d-none d-lg-inline"><span class="kp-kbd">↑ ↓</span> <?= e(t('scan.key_pick')) ?> · <span class="kp-kbd">Enter</span> <?= e(t('scan.key_add')) ?> · <span class="kp-kbd">Esc</span> <?= e(t('scan.key_close')) ?></span>
          </div>
          <div id="searchList"></div>
        </div>
      </div>

      <div class="kp-panel flex-grow-1 overflow-y-auto mb-3 position-relative z-0">
        <table class="table kp-table-clean align-middle mb-0">
          <thead class="sticky-top bg-white">
            <tr>
              <th>#</th>
              <th><?= e(t('scan.col_item')) ?></th>
              <th class="text-end d-none d-lg-table-cell"><?= e(t('scan.col_unit')) ?></th>
              <th class="text-center"><?= e(t('scan.col_qty')) ?></th>
              <th class="text-end"><?= e(t('scan.col_total')) ?></th>
              <th><span class="visually-hidden"><?= e(t('scan.remove_line')) ?></span></th>
            </tr>
          </thead>
          <tbody class="kp-num" id="cartBody">
            <tr id="cartEmpty">
              <td colspan="6" class="text-center text-body-secondary py-5">
                <i class="fa-solid fa-barcode fa-2x mb-3 d-block"></i><?= e(t('scan.cart_empty')) ?>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </main>

    <aside class="col-md-5 col-lg-4 col-xl-3 kp-ticket d-flex flex-column h-100">
      <div class="d-flex justify-content-between align-items-start px-4 pt-4 pb-3">
        <div>
          <h2 class="h4 fw-bold mb-0"><?= e(t('pos.new_sale')) ?></h2>
          <div class="small text-body-secondary" id="cartSummary"><?= e(t('pos.cart_empty_short')) ?></div>
        </div>
        <button class="btn btn-sm btn-ghost-light kp-btn-icon" type="button" id="clearCart" aria-label="<?= e(t('cart.clear')) ?>" title="<?= e(t('cart.clear')) ?>"><i class="fa-regular fa-trash-can"></i></button>
      </div>

      <!-- Imbasan terakhir: besar, supaya juruwang & pelanggan nampak barang betul masuk -->
      <div class="flex-grow-1 px-4" aria-live="polite">
        <div class="small text-body-secondary mb-1"><i class="fa-solid fa-barcode me-1"></i><?= e(t('scan.last')) ?></div>
        <div class="text-body-secondary" id="lastEmpty"><?= e(t('scan.last_empty')) ?></div>
        <div class="d-none" id="lastScan">
          <div class="h4 fw-bold mb-1" id="lastName"></div>
          <div class="small text-body-secondary kp-num mb-1" id="lastDetail"></div>
          <div class="kp-total" id="lastPrice"></div>
        </div>
      </div>

      <div class="kp-ticket-foot px-4 pt-3 pb-4">
        <dl class="row g-0 small mb-3 kp-num">
          <dt class="col-7 fw-normal text-body-secondary"><?= e(t('cart.subtotal')) ?></dt>
          <dd class="col-5 text-end mb-1" id="sumSubtotal">0.00</dd>
          <dt class="col-7 fw-normal kp-ticket-promo d-none" data-row="promo"><?= e(t('cart.promo_discount')) ?></dt>
          <dd class="col-5 text-end mb-1 kp-ticket-promo d-none" data-row="promo" id="sumPromo">0.00</dd>
          <dt class="col-7 fw-normal text-body-secondary d-none" data-row="manual"><?= e(t('cart.manual_discount')) ?></dt>
          <dd class="col-5 text-end mb-1 d-none" data-row="manual" id="sumManual">0.00</dd>
          <dt class="col-7 fw-normal text-body-secondary" id="sumTaxLabel"><?= e(t('cart.tax', ['rate' => '0'])) ?></dt>
          <dd class="col-5 text-end mb-1" id="sumTax">0.00</dd>
        </dl>

        <label for="manualDiscount" class="small text-body-secondary mb-1"><?= e(t('cart.manual_discount')) ?></label>
        <div class="kp-discount mb-1">
          <input type="radio" class="btn-check" name="discType" id="discRm" value="amount" checked>
          <label class="btn" for="discRm">RM</label>
          <input type="radio" class="btn-check" name="discType" id="discPct" value="percent">
          <label class="btn" for="discPct">%</label>
          <input type="text" id="manualDiscount" inputmode="decimal" autocomplete="off" placeholder="0.00">
        </div>
        <div class="small text-warning mb-2 d-none" id="discountError"></div>

        <div class="d-flex justify-content-between align-items-end mb-3 mt-2">
          <span class="text-body-secondary"><?= e(t('pos.total_rm')) ?></span>
          <span class="kp-total" id="sumTotal">0.00</span>
        </div>
        <button class="btn btn-kunyit btn-lg kp-pay w-100" type="button" id="payButton" disabled><?= e(t('pos.pay_amount', ['amount' => '0.00'])) ?></button>
      </div>
    </aside>
  </div>
