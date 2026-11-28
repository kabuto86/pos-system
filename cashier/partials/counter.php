<?php
// Skrin jualan mod kedai makan / kaunter biasa: jubin produk + tiket troli.
// Dimuat oleh cashier/index.php apabila business_type bukan retail.
?>
  <div class="row g-0 flex-grow-1 overflow-hidden">

    <!-- PANEL PRODUK -->
    <main class="col-md-7 col-lg-8 col-xl-9 d-flex flex-column h-100 px-3 px-lg-4 pt-3">
      <div class="alert alert-danger small py-2 d-none mb-3" role="alert" id="posError"><span data-alert-text></span></div>

      <nav class="d-flex flex-nowrap kp-scroll-x mb-3 flex-shrink-0" aria-label="<?= e(t('pos.categories')) ?>" id="categoryNav"></nav>

      <div class="flex-grow-1 overflow-y-auto overflow-x-hidden pb-3">
        <div class="row row-cols-2 row-cols-lg-3 row-cols-xl-4 row-cols-xxl-5 g-3" id="productGrid">
          <div class="col-12 text-center text-body-secondary py-5" id="productLoading"><span class="spinner-border spinner-border-sm me-2"></span><?= e(t('pos.loading')) ?></div>
        </div>
      </div>
    </main>

    <!-- TIKET TROLI -->
    <aside class="col-md-5 col-lg-4 col-xl-3 kp-ticket d-flex flex-column h-100">
      <div class="d-flex justify-content-between align-items-start px-4 pt-4 pb-3">
        <div>
          <h2 class="h4 fw-bold mb-0"><?= e(t('pos.new_order')) ?></h2>
          <div class="small text-body-secondary" id="cartSummary"><?= e(t('pos.cart_empty_short')) ?></div>
        </div>
        <button class="btn btn-sm btn-ghost-light kp-btn-icon" type="button" id="clearCart" aria-label="<?= e(t('cart.clear')) ?>" title="<?= e(t('cart.clear')) ?>"><i class="fa-regular fa-trash-can"></i></button>
      </div>

      <div class="flex-grow-1 overflow-y-auto px-4" id="cartLines">
        <div class="text-center text-body-secondary py-5" id="cartEmpty">
          <i class="fa-solid fa-basket-shopping fa-2x mb-3 d-block"></i><?= e(t('pos.cart_empty')) ?>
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
