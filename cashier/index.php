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

// Mod runcit (Fasa 4): troli besar + medan imbas, tiada jubin (keputusan Sufi
// 28 Nov 2026). Jenis perniagaan dari vendor peranti, bukan dari input.
$retail = ($user['terminal']['business_type'] ?? '') === 'retail';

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
    'mode'           => $retail ? 'retail' : 'counter',
];
if ($retail) {
    $text += [
        'retail_summary'  => t('pos.retail_summary'),
        'results_count'   => t('scan.results_count'),
        'results_more'    => t('scan.results_more'),
        'no_results'      => t('scan.no_results'),
        'no_barcode'      => t('scan.no_barcode'),
        'stock'           => t('scan.stock'),
        'scanned'         => t('scan.scanned'),
        'new_badge'       => t('scan.new_badge'),
        'remove_line'     => t('scan.remove_line'),
    ];
}

View::head(t('pos.title'), '..', ['css/receipt.css']);
?>
<div class="d-flex flex-column vh-100 d-print-none">
<?php Partial::cashierTopbar($user, $shift); ?>

<?php require __DIR__ . ($retail ? '/partials/retail.php' : '/partials/counter.php'); ?>
</div>

<!-- MODAL BAYARAN -->
<div class="modal fade kp-modal d-print-none" id="paymentModal" tabindex="-1" aria-labelledby="paymentTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content p-2" id="paymentForm" novalidate>
      <div class="modal-header border-0">
        <div>
          <h2 class="h5 fw-bold mb-0" id="paymentTitle"><?= e(t('payment.receive')) ?></h2>
          <div class="small text-body-secondary"><?= e(t($retail ? 'pos.new_sale' : 'pos.new_order')) ?></div>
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
          <div class="small text-body-secondary kp-num"><span id="variantBase"></span><span class="d-none" id="variantScanned"> · <i class="fa-solid fa-barcode"></i> <span></span></span></div>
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
<?php if ($retail): ?>
  <!-- Barcode tidak dijumpai — medan dikosongkan, fokus kekal di medan imbas -->
  <div class="toast align-items-center text-bg-danger border-0" role="alert" aria-live="assertive" id="scanToast">
    <div class="d-flex">
      <div class="toast-body">
        <i class="fa-solid fa-triangle-exclamation me-2"></i><strong><?= e(t('scan.not_found_title')) ?></strong> <span class="kp-num" id="scanToastCode"></span>
        <div class="small"><?= e(t('scan.not_found_hint')) ?></div>
      </div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="<?= e(t('common.close')) ?>"></button>
    </div>
  </div>
<?php endif; ?>
  <div class="toast align-items-center text-bg-dark border-0" role="status" aria-live="polite" id="posToast">
    <div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="<?= e(t('common.close')) ?>"></button></div>
  </div>
</div>

<script type="application/json" id="posText"><?= json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php View::foot($retail ? ['js/receipt.js', 'js/scan.js', 'js/pos.js'] : ['js/receipt.js', 'js/pos.js']);
