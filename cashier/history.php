<?php
// Sejarah transaksi syif semasa (mockup cashier/history.html).
// Juruwang hanya nampak syif kaunternya sendiri (PELAN.md 5).
// Void resit: Fasa 11 (VoidTransactionJob) — butang belum dipapar.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['cashier'], 'login.php');
$shift = (new Shift\CurrentShiftJob(Auth::vendorId()))->handle((int) Auth::terminalId())['shift'];
if ($shift === null) {
    View::redirect('shift.php');
}

$text = [
    'summary'   => t('history.summary'),
    'items'     => t('history.items'),
    'paid'      => t('history.paid'),
    'void'      => t('history.void'),
    'empty'     => t('history.empty'),
    'select'    => t('history.select'),
    'preview'   => t('history.preview'),
    'print_failed' => t('receipt.print_failed'),
];

View::head(t('history.title'), '..', ['css/receipt.css']);
?>
<div class="d-flex flex-column vh-100 d-print-none">
<?php Partial::cashierTopbar($user, $shift, 'index.php'); ?>

  <div class="row g-0 flex-grow-1 overflow-hidden">
    <main class="col-lg-8 d-flex flex-column h-100 px-3 px-lg-4 pt-4">
      <div class="d-flex flex-wrap align-items-end gap-3 mb-3 flex-shrink-0">
        <div class="me-auto">
          <h1 class="h3 fw-bold mb-0"><?= e(t('history.title')) ?></h1>
          <div class="small text-body-secondary kp-num" id="historySummary">&nbsp;</div>
        </div>
        <div class="kp-segment" role="group" aria-label="<?= e(t('history.filter')) ?>">
          <input type="radio" class="btn-check" name="txnFilter" id="tfAll" value="all" checked>
          <label class="btn" for="tfAll"><?= e(t('pos.all')) ?></label>
          <input type="radio" class="btn-check" name="txnFilter" id="tfPaid" value="paid">
          <label class="btn" for="tfPaid"><?= e(t('history.paid')) ?></label>
          <input type="radio" class="btn-check" name="txnFilter" id="tfVoid" value="void">
          <label class="btn" for="tfVoid"><?= e(t('history.void')) ?></label>
        </div>
      </div>

      <div class="kp-search mb-3 flex-shrink-0">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" class="form-control" id="historySearch" placeholder="<?= e(t('history.search')) ?>" aria-label="<?= e(t('history.search')) ?>">
      </div>

      <div class="alert alert-danger small py-2 d-none" role="alert" id="historyError"><span data-alert-text></span></div>

      <div class="flex-grow-1 overflow-y-auto pb-3">
        <div class="kp-panel">
          <table class="table kp-table-clean table-hover align-middle mb-0">
            <thead>
              <tr>
                <th><?= e(t('history.receipt_no')) ?></th>
                <th><?= e(t('history.time')) ?></th>
                <th class="d-none d-md-table-cell"><?= e(t('history.order')) ?></th>
                <th class="d-none d-sm-table-cell"><?= e(t('history.payment')) ?></th>
                <th class="text-end"><?= e(t('history.total_rm')) ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody class="kp-num" id="historyRows"></tbody>
          </table>
        </div>
        <div class="text-center mt-3">
          <button type="button" class="btn btn-light btn-sm kp-pill d-none" id="historyMore"><?= e(t('history.more')) ?></button>
        </div>
      </div>
    </main>

    <aside class="col-lg-4 kp-receipt-stage border-start d-none d-lg-flex flex-column h-100">
      <div class="d-flex align-items-center gap-2 px-4 pt-4 pb-3 flex-shrink-0">
        <div class="me-auto">
          <h2 class="h5 fw-bold mb-0" id="previewTitle">&nbsp;</h2>
          <div class="small text-body-secondary" id="previewSub"></div>
        </div>
        <button type="button" class="btn btn-light btn-sm" id="reprint" disabled><i class="fa-solid fa-print"></i><?= e(t('receipt.reprint')) ?></button>
      </div>
      <div class="flex-grow-1 overflow-y-auto px-4 pb-3" id="previewBody">
        <p class="text-body-secondary text-center py-5 mb-0"><?= e(t('history.select')) ?></p>
      </div>
    </aside>
  </div>
</div>

<script type="application/json" id="historyText"><?= json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php View::foot(['js/receipt.js', 'js/print.js', 'js/history.js']);
