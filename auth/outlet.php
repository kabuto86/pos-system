<?php
// Pemilih kedai selepas log masuk e-mel (PELAN.md 4.1) + daftar peranti (4.3).
// Senarai kedai hanya dipapar jika vendor ada lebih daripada satu kedai.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['admin'], 'login.php');
$vendor = (new Vendor\GetVendorJob(Auth::vendorId()))->handle();
$outlets = (new Outlet\ListOutletsJob(Auth::vendorId()))->handle();
$current = Auth::outletId();
$swatches = ['kp-sw-pandan', 'kp-sw-kunyit', 'kp-sw-mint', 'kp-sw-ink'];
$types = [
    'cashier' => ['fa-cash-register', t('device.type_cashier'), Module::enabled(Auth::vendorId(), 'pos')],
    'waiter'  => ['fa-mobile-screen', t('device.type_waiter'), Module::enabled(Auth::vendorId(), 'waiter_app')],
    'kitchen' => ['fa-fire-burner', t('device.type_kitchen'), Module::enabled(Auth::vendorId(), 'kitchen')],
];

View::head(t('auth.choose_outlet'));
Partial::adminTopbar($user, $vendor['name']);
?>
<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-7 col-xl-6">
      <div class="alert alert-danger d-flex gap-2 small py-2 mb-4 d-none" role="alert" id="pageError">
        <i class="fa-solid fa-circle-exclamation mt-1"></i><span data-alert-text></span>
      </div>

      <?php if (count($outlets) > 1): ?>
      <h1 class="h2 fw-bold mb-1"><?= e(t('auth.choose_outlet')) ?></h1>
      <p class="text-body-secondary mb-4"><?= e(t('outlet.picker_text', ['vendor' => $vendor['name'], 'count' => count($outlets)])) ?></p>

      <div class="d-flex flex-column gap-2 mb-5">
        <?php foreach ($outlets as $i => $o): ?>
        <a href="#" class="kp-outlet" data-outlet-id="<?= e($o['id']) ?>">
          <span class="kp-initial <?= e($swatches[$i % count($swatches)]) ?>"><?= e(mb_substr(trim(strrchr(' ' . $o['name'], ' ')), 0, 1)) ?></span>
          <span class="flex-grow-1 overflow-hidden">
            <span class="fw-bold d-block"><?= e($o['name']) ?></span>
            <span class="small text-body-secondary d-block text-truncate"><?= e($o['address']) ?></span>
          </span>
          <span class="text-end">
            <?php if ($o['id'] === $current): ?><span class="kp-tag d-block mb-1"><?= e(t('outlet.current')) ?></span><?php endif; ?>
            <?php if ($o['open_shifts'] > 0): ?>
            <span class="kp-status kp-status-live"><?= e(t('outlet.open_counters', ['count' => $o['open_shifts']])) ?></span>
            <?php else: ?>
            <span class="kp-status kp-status-off"><?= e(t('outlet.not_open')) ?></span>
            <?php endif; ?>
          </span>
        </a>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <h1 class="h2 fw-bold mb-1"><?= e($outlets[0]['name'] ?? $vendor['name']) ?></h1>
      <p class="text-body-secondary mb-4"><a href="../admin/index.php"><?= e(t('outlet.go_admin')) ?></a></p>
      <?php endif; ?>

      <!-- Pendaftaran peranti (PELAN.md 4.3) -->
      <div class="kp-panel p-4 d-flex flex-column flex-sm-row gap-3 align-items-sm-center" id="device">
        <span class="kp-module-icon"><i class="fa-solid fa-tablet-screen-button"></i></span>
        <div class="flex-grow-1">
          <div class="fw-bold"><?= e(t('device.use_this')) ?></div>
          <div class="small text-body-secondary"><?= e(t('device.use_this_text')) ?></div>
        </div>
        <button class="btn btn-light text-nowrap" data-bs-toggle="modal" data-bs-target="#deviceModal"><?= e(t('device.register')) ?></button>
      </div>
    </div>
  </div>
</main>

<!-- MODAL DAFTAR PERANTI -->
<div class="modal fade kp-modal" id="deviceModal" tabindex="-1" aria-labelledby="deviceTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content p-2" id="deviceForm" novalidate>
      <div class="modal-header border-0">
        <div>
          <h2 class="h5 fw-bold mb-0" id="deviceTitle"><?= e(t('device.register_this')) ?></h2>
          <div class="small text-body-secondary"><?= e(t('device.register_note')) ?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('common.close')) ?>"></button>
      </div>
      <div class="modal-body pt-0">
        <div class="alert alert-danger small py-2 d-none" role="alert" id="deviceError"><span data-alert-text></span></div>
        <div class="mb-3">
          <label for="deviceOutlet" class="form-label"><?= e(t('outlet.outlet')) ?></label>
          <select class="form-select" id="deviceOutlet" name="outlet_id">
            <?php foreach ($outlets as $o): ?>
            <option value="<?= e($o['id']) ?>"<?= $o['id'] === $current ? ' selected' : '' ?>><?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label for="deviceTerminal" class="form-label"><?= e(t('device.device')) ?></label>
          <select class="form-select" id="deviceTerminal" name="terminal_id"
                  data-new-label="<?= e(t('device.new_device')) ?>"
                  data-registered-label="<?= e(t('device.registered_suffix')) ?>">
            <option value="0"><?= e(t('device.new_device')) ?></option>
          </select>
        </div>
        <div id="newDeviceFields">
          <div class="mb-3">
            <span class="form-label d-block"><?= e(t('device.type')) ?></span>
            <div class="row g-2">
              <?php foreach ($types as $code => [$icon, $label, $enabled]): ?>
              <div class="col-4">
                <input type="radio" class="btn-check" name="type" id="dt-<?= e($code) ?>" value="<?= e($code) ?>"<?= $code === 'cashier' ? ' checked' : '' ?><?= $enabled ? '' : ' disabled' ?>>
                <label class="btn kp-method" for="dt-<?= e($code) ?>"><i class="fa-solid <?= e($icon) ?>"></i><?= e($label) ?></label>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="mb-2">
            <label for="deviceName" class="form-label"><?= e(t('device.name')) ?></label>
            <input type="text" class="form-control" id="deviceName" name="name" maxlength="100">
            <div class="form-text"><?= e(t('device.name_hint')) ?></div>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(t('common.cancel')) ?></button>
        <button type="submit" class="btn btn-primary"><?= e(t('device.register')) ?></button>
      </div>
    </form>
  </div>
</div>
<?php View::foot(['js/outlet.js']);
