<?php
// Skrin jualan kaunter (mockup cashier/index.html). Sesi PIN + syif terbuka.
// Katalog, troli & bayaran melalui api/cashier/ — semua angka dikira pelayan.
// Tiada butang Variasi di bar atas: variasi diurus di admin (Fasa 6).
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['cashier'], 'login.php');
$shift = (new Shift\CurrentShiftJob(Auth::vendorId()))->handle((int) Auth::terminalId())['shift'];
if ($shift === null) {
    View::redirect('shift.php');
}

// Teks untuk JS (semua melalui t(); tiada teks keras dalam pos.js)
$text = [
    'all'            => t('pos.all'),
    'has_options'    => t('pos.has_options'),
    'sold_out'       => t('stock.out'),
    'stock_left'     => t('stock.low'),
    'per_unit'       => t('pos.per_unit'),
    'cart_summary'   => t('pos.cart_summary'),
    'added'          => t('pos.added'),
    'stock_short'    => t('stock.insufficient_short'),
    'pay'            => t('pos.pay_amount'),
    'add_to_cart'    => t('pos.add_to_cart'),
    'choose_required'=> t('pos.choose_required'),
    'rule_required'  => t('pos.rule_required'),
    'rule_one'       => t('pos.rule_one'),
    'rule_multi'     => t('pos.rule_multi'),
    'base_price'     => t('pos.base_price'),
    'rounded'        => t('pos.rounded'),
    'cash_short'     => t('payment.cash_short'),
    'decrease'       => t('pos.decrease'),
    'increase'       => t('pos.increase'),
];

View::head(t('pos.title'), '..', ['css/receipt.css']);
?>
<div class="d-flex flex-column vh-100 d-print-none">
<?php Partial::cashierTopbar($user, $shift); ?>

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
</div>

<!-- MODAL BAYARAN -->
<div class="modal fade kp-modal d-print-none" id="paymentModal" tabindex="-1" aria-labelledby="paymentTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content p-2" id="paymentForm" novalidate>
      <div class="modal-header border-0">
        <div>
          <h2 class="h5 fw-bold mb-0" id="paymentTitle"><?= e(t('payment.receive')) ?></h2>
          <div class="small text-body-secondary"><?= e(t('pos.new_order')) ?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('common.close')) ?>"></button>
      </div>
      <div class="modal-body pt-0">
        <div class="alert alert-danger small py-2 d-none" role="alert" id="paymentError"><span data-alert-text></span></div>
        <div class="d-flex justify-content-between align-items-end mb-4">
          <span class="text-body-secondary"><?= e(t('payment.amount_due')) ?></span>
          <span class="kp-total text-primary" id="payDue">RM 0.00</span>
        </div>

        <div class="row g-2 mb-4" id="methodList"></div>

        <div id="cashSection">
          <label for="cashIn" class="form-label"><?= e(t('payment.cash_received')) ?></label>
          <div class="kp-amount mb-2">
            <span>RM</span>
            <input type="text" id="cashIn" inputmode="decimal" autocomplete="off">
          </div>
          <div class="d-flex flex-wrap gap-2 mb-4" id="cashSuggest"></div>
          <div class="kp-change d-flex justify-content-between align-items-center px-3 py-3">
            <span class="fw-semibold"><?= e(t('payment.change')) ?></span>
            <span class="h3 fw-bold mb-0 kp-num" id="changeAmount">RM 0.00</span>
          </div>
        </div>
        <div class="kp-notice d-flex gap-2 small px-3 py-2 d-none" id="methodNote">
          <i class="fa-solid fa-circle-info mt-1"></i><span></span>
        </div>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(t('common.cancel')) ?></button>
        <button type="submit" class="btn btn-primary" id="confirmPay"><i class="fa-solid fa-check"></i><?= e(t('payment.confirm')) ?></button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL VARIASI: harga unit = harga asas + price_delta (dikira semula di pelayan) -->
<div class="modal fade kp-modal d-print-none" id="variantModal" tabindex="-1" aria-labelledby="variantTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content p-2">
      <div class="modal-header border-0 gap-3">
        <span class="kp-thumb" id="variantThumb"><i class="fa-solid fa-utensils"></i></span>
        <div class="flex-grow-1">
          <h2 class="h5 fw-bold mb-0" id="variantTitle"></h2>
          <div class="small text-body-secondary kp-num" id="variantBase"></div>
        </div>
        <button type="button" class="btn-close align-self-start" data-bs-dismiss="modal" aria-label="<?= e(t('common.close')) ?>"></button>
      </div>
      <div class="modal-body pt-0">
        <div id="variantGroups"></div>
        <label for="variantNote" class="form-label"><?= e(t('pos.note')) ?></label>
        <input type="text" class="form-control" id="variantNote" maxlength="255" placeholder="<?= e(t('pos.note_placeholder')) ?>">
      </div>
      <div class="modal-footer border-0 flex-nowrap">
        <div class="kp-stepper kp-stepper-light me-auto">
          <button type="button" id="variantMinus" aria-label="<?= e(t('pos.decrease')) ?>"><i class="fa-solid fa-minus"></i></button><span id="variantQty">1</span><button type="button" id="variantPlus" aria-label="<?= e(t('pos.increase')) ?>"><i class="fa-solid fa-plus"></i></button>
        </div>
        <button type="button" class="btn btn-primary btn-lg text-nowrap" id="variantAdd"></button>
      </div>
    </div>
  </div>
</div>

<!-- MODAL BERJAYA: resit untuk dicetak -->
<div class="modal fade kp-modal d-print-none" id="doneModal" tabindex="-1" aria-labelledby="doneTitle" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content p-2">
      <div class="modal-header border-0">
        <div>
          <h2 class="h5 fw-bold mb-0" id="doneTitle"><i class="fa-solid fa-circle-check text-success me-1"></i><?= e(t('payment.done')) ?></h2>
          <div class="small text-body-secondary kp-num" id="doneReceiptNo"></div>
        </div>
      </div>
      <div class="modal-body pt-0">
        <div class="kp-change d-flex justify-content-between align-items-center px-3 py-3 mb-3 d-none" id="doneChangeBox">
          <span class="fw-semibold"><?= e(t('payment.change')) ?></span>
          <span class="h3 fw-bold mb-0 kp-num" id="doneChange"></span>
        </div>
        <div class="kp-receipt-stage rounded-4 py-3" id="doneReceipt"></div>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn btn-light" id="printReceipt"><i class="fa-solid fa-print"></i><?= e(t('receipt.print')) ?></button>
        <button type="button" class="btn btn-kunyit" id="newSale" data-bs-dismiss="modal"><i class="fa-solid fa-plus"></i><?= e(t('pos.new_sale')) ?></button>
      </div>
    </div>
  </div>
</div>

<!-- Kawasan cetak: hanya resit dicetak -->
<div class="d-none d-print-block" id="printArea"></div>

<div class="toast-container position-fixed bottom-0 start-0 p-3 d-print-none">
  <div class="toast align-items-center text-bg-dark border-0" role="status" aria-live="polite" id="posToast">
    <div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="<?= e(t('common.close')) ?>"></button></div>
  </div>
</div>

<script type="application/json" id="posText"><?= json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php View::foot(['js/receipt.js', 'js/pos.js']);
