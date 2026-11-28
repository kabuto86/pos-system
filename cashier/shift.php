<?php
// Buka / tutup syif kaunter (mockup cashier/shift.html).
// Kedai & kaunter diambil dari sesi PIN, bukan dari borang.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['cashier'], 'login.php');
$current = (new Shift\CurrentShiftJob(Auth::vendorId()))->handle((int) Auth::terminalId());
$shift = $current['shift'];
$report = $shift ? (new Shift\ShiftReportJob(Auth::vendorId()))->handle($shift['id'], (int) Auth::terminalId()) : null;
$money = fn ($v) => number_format((float) $v, 2, '.', ',');
$denoms = [100, 50, 20, 10, 5, 1];

View::head($shift ? t('shift.close') : t('shift.open'));
Partial::cashierTopbar($user, $shift);
?>
<main class="container py-4 py-lg-5">
  <div class="alert alert-danger small py-2 d-none" role="alert" id="shiftError"><span data-alert-text></span></div>

  <?php if (!$shift): ?>
  <!-- BUKA SYIF -->
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-5">
      <form class="kp-panel p-4 p-lg-5" id="openForm" novalidate>
        <h1 class="h3 fw-bold mb-1"><?= e(t('shift.greeting', ['name' => $user['full_name']])) ?></h1>
        <p class="text-body-secondary mb-4"><?= e(t('shift.count_first')) ?></p>

        <label for="openingFloat" class="form-label"><?= e(t('shift.opening_float')) ?></label>
        <div class="kp-amount mb-2">
          <span>RM</span>
          <input type="text" id="openingFloat" name="opening_float" inputmode="decimal" autocomplete="off" value="<?= e($current['last_float'] ?? '0.00') ?>">
        </div>
        <div class="d-flex flex-wrap gap-2 mb-4">
          <?php if ($current['last_float'] !== null): ?>
          <button type="button" class="btn btn-light btn-sm kp-pill kp-num" data-float="<?= e($current['last_float']) ?>"><?= e(t('shift.same_as_last', ['amount' => $current['last_float']])) ?></button>
          <?php endif; ?>
          <button type="button" class="btn btn-light btn-sm kp-pill kp-num" data-float="100.00">100</button>
          <button type="button" class="btn btn-light btn-sm kp-pill kp-num" data-float="200.00">200</button>
        </div>
        <button type="submit" class="btn btn-kunyit btn-lg w-100"><?= e(t('shift.open')) ?></button>
      </form>
    </div>
  </div>

  <?php else: ?>
  <!-- TUTUP SYIF -->
  <div class="row g-4 justify-content-center">
    <div class="col-lg-5">
      <div class="kp-panel p-4 h-100">
        <h1 class="h4 fw-bold mb-1"><?= e(t('shift.close')) ?></h1>
        <p class="small text-body-secondary mb-4"><?= e(t('shift.opened_info', ['name' => $shift['opened_by'], 'time' => date('H:i', strtotime($shift['opened_at']))])) ?></p>

        <dl class="row g-0 mb-0 kp-num">
          <dt class="col-7 fw-normal text-body-secondary"><?= e(t('shift.transactions')) ?></dt>
          <dd class="col-5 text-end mb-2"><?= e($report['transactions']) ?></dd>
          <?php foreach ($report['methods'] as $m): ?>
          <dt class="col-7 fw-normal"><i class="fa-solid <?= e($m['icon']) ?> kp-pay-icon me-1"></i><?= e($m['label']) ?></dt>
          <dd class="col-5 text-end mb-2"><?= e($money($m['amount'])) ?></dd>
          <?php endforeach; ?>
          <?php if ((int) $report['void']['count'] > 0): ?>
          <dt class="col-7 fw-normal text-body-secondary"><?= e(t('shift.voids', ['count' => $report['void']['count']])) ?></dt>
          <dd class="col-5 text-end mb-2 text-body-secondary"><?= e($money($report['void']['amount'])) ?></dd>
          <?php endif; ?>
        </dl>
        <hr>
        <dl class="row g-0 mb-0 kp-num">
          <dt class="col-7 fw-normal text-body-secondary"><?= e(t('shift.opening_float_short')) ?></dt>
          <dd class="col-5 text-end mb-2"><?= e($money($shift['opening_float'])) ?></dd>
          <dt class="col-7 fw-normal text-body-secondary"><?= e(t('shift.cash_sales')) ?></dt>
          <dd class="col-5 text-end mb-2"><?= e($money($report['cash_sales'])) ?></dd>
          <dt class="col-7"><?= e(t('shift.expected_cash')) ?></dt>
          <dd class="col-5 text-end mb-0 fw-bold"><?= e($money($report['expected_cash'])) ?></dd>
        </dl>
        <p class="small text-body-secondary mt-3 mb-0"><?= e(t('shift.online_note')) ?></p>
      </div>
    </div>

    <div class="col-lg-5">
      <form class="kp-panel p-4 h-100 d-flex flex-column" id="closeForm" novalidate
            data-shift-id="<?= e($shift['id']) ?>" data-expected="<?= e($report['expected_cash']) ?>"
            data-short="<?= e(t('shift.short')) ?>" data-over="<?= e(t('shift.over')) ?>" data-match="<?= e(t('shift.match')) ?>">
        <h2 class="h5 fw-bold mb-3"><?= e(t('shift.count_drawer')) ?></h2>

        <?php foreach ($denoms as $d): ?>
        <div class="kp-denom"><span class="kp-denom-label">RM <?= $d ?></span><input type="text" class="form-control form-control-sm" inputmode="numeric" value="0" data-denom="<?= $d ?>" aria-label="<?= e(t('shift.denom_count', ['value' => 'RM ' . $d])) ?>"><span class="text-end kp-num" data-line>0.00</span></div>
        <?php endforeach; ?>
        <div class="kp-denom"><span class="kp-denom-label"><?= e(t('shift.coins')) ?></span><input type="text" class="form-control form-control-sm" inputmode="decimal" value="0.00" data-coins aria-label="<?= e(t('shift.coins')) ?>"><span class="text-end kp-num" data-line>0.00</span></div>

        <div class="d-flex justify-content-between align-items-end border-top pt-3 mt-2 mb-3">
          <span class="fw-semibold"><?= e(t('shift.counted')) ?></span>
          <span class="kp-variance-figure" id="countedTotal">0.00</span>
        </div>

        <div class="kp-variance d-flex justify-content-between align-items-center px-3 py-3 mb-3">
          <span class="fw-semibold"><i class="fa-solid fa-triangle-exclamation me-1"></i><span id="varianceLabel"></span></span>
          <span class="h4 fw-bold mb-0 kp-num" id="varianceAmount">RM 0.00</span>
        </div>

        <label for="closeNote" class="form-label"><?= e(t('shift.note')) ?> <span class="text-danger fw-normal"><?= e(t('shift.note_required_hint')) ?></span></label>
        <textarea class="form-control mb-4" id="closeNote" name="note" rows="2" maxlength="255" placeholder="<?= e(t('shift.note_placeholder')) ?>"></textarea>

        <button type="submit" class="btn btn-primary btn-lg w-100 mt-auto"><i class="fa-solid fa-lock"></i><?= e(t('shift.close')) ?></button>
      </form>
      <a href="index.php" class="btn btn-light w-100 mt-3"><i class="fa-solid fa-cash-register"></i><?= e(t('shift.back_to_pos')) ?></a>
    </div>
  </div>
  <?php endif; ?>
</main>
<?php View::foot(['js/shift.js']);
