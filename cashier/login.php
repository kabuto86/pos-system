<?php
// Skrin PIN pada peranti berdaftar (PELAN.md 4.1 hingga 4.3).
// Tekan nama dahulu, kemudian PIN 4 hingga 6 digit. 3 salah -> dikunci sehingga admin buka.
// Peranti belum berdaftar -> tiada senarai nama langsung.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::user();
if ($user !== null && $user['method'] === 'pin') {
    View::redirect(Auth::home($user));
}

$terminal = (new Auth\ResolveDeviceJob())->handle(Device::token());
$staff = $terminal
    ? (new Auth\ListPinStaffJob((int) $terminal['vendor_id'], (int) $terminal['outlet_id']))->handle($terminal['type'])
    : [];
$roleLabels = ['cashier' => t('role.cashier'), 'waiter' => t('role.waiter')];

View::head(t('auth.pin_title'));
?>
<?php if ($terminal === null || $terminal['type'] === 'kitchen'): ?>
<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-5">
      <div class="kp-panel p-4 p-lg-5 text-center">
        <span class="kp-module-icon mb-3"><i class="fa-solid fa-tablet-screen-button"></i></span>
        <?php if ($terminal === null): ?>
        <h1 class="h4 fw-bold mb-2"><?= e(t('device.not_registered')) ?></h1>
        <p class="text-body-secondary mb-4"><?= e(t('device.not_registered_text')) ?></p>
        <?php else: ?>
        <h1 class="h4 fw-bold mb-2"><?= e($terminal['name']) ?></h1>
        <p class="text-body-secondary mb-4"><?= e(t('device.no_pin')) ?></p>
        <?php endif; ?>
        <a href="../auth/login.php" class="btn btn-primary"><?= e(t('auth.login_email')) ?></a>
      </div>
    </div>
  </div>
</main>
<?php else: ?>
<div class="row g-0 min-vh-100">
  <main class="col-lg-7 d-flex flex-column p-4 p-lg-5">
    <div class="d-flex align-items-center gap-3 mb-5">
      <span class="kp-brand">KedaiPOS</span>
      <span class="ms-auto kp-chip text-nowrap"><i class="fa-solid <?= $terminal['type'] === 'waiter' ? 'fa-mobile-screen' : 'fa-cash-register' ?>"></i><?= e($terminal['name']) ?><span class="d-none d-sm-inline">, <?= e($terminal['outlet_name']) ?></span></span>
    </div>

    <h1 class="h2 fw-bold mb-1"><?= e(t('auth.who_is_on_duty')) ?></h1>
    <p class="text-body-secondary mb-4"><?= e(t('auth.enter_pin')) ?></p>

    <?php if (!$staff): ?>
    <p class="text-body-secondary"><?= e(t('auth.no_staff')) ?></p>
    <?php endif; ?>
    <div class="row row-cols-3 row-cols-sm-4 g-2 g-lg-3" role="radiogroup" aria-label="<?= e(t('auth.staff')) ?>">
      <?php foreach ($staff as $s): ?>
      <div class="col">
        <input type="radio" class="btn-check" name="staff" id="st<?= e($s['id']) ?>" value="<?= e($s['id']) ?>" data-name="<?= e($s['full_name']) ?>"<?= $s['locked'] ? ' disabled' : '' ?>>
        <label class="kp-staff" for="st<?= e($s['id']) ?>">
          <span class="kp-initial"><?php if ($s['locked']): ?><i class="fa-solid fa-lock"></i><?php else: ?><?= e(mb_substr($s['full_name'], 0, 1)) ?><?php endif; ?></span><?= e($s['full_name']) ?>
          <span class="kp-staff-role"><?= e($s['locked'] ? t('auth.pin_locked') : ($roleLabels[$s['role']] ?? $s['role'])) ?></span>
        </label>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="mt-auto pt-5 small text-body-secondary">
      <?= e(t('auth.admin_hint')) ?> <a href="../auth/login.php"><?= e(t('auth.login_email')) ?></a>
    </div>
  </main>

  <aside class="col-lg-5 kp-pinpad-wrap d-flex flex-column justify-content-center p-4 p-lg-5">
    <div class="text-center mb-4">
      <div class="small text-body-secondary mb-1"><?= e(t('auth.pin_for')) ?></div>
      <div class="h3 fw-bold mb-4" id="pinName" data-empty="<?= e(t('auth.pick_name')) ?>"><?= e(t('auth.pick_name')) ?></div>
      <div class="kp-pin-dots mb-3" id="pinDots">
        <?php for ($i = 0; $i < 6; $i++): ?><span class="kp-pin-dot<?= $i >= 4 ? ' d-none' : '' ?>"></span><?php endfor; ?>
      </div>
      <div class="small text-body-secondary" id="pinMessage" role="status"></div>
    </div>

    <div class="kp-pinpad" id="pinpad">
      <?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $n): ?>
      <button class="kp-key" type="button" data-digit="<?= $n ?>"><?= $n ?></button>
      <?php endforeach; ?>
      <button class="kp-key kp-key-muted" type="button" data-back aria-label="<?= e(t('auth.pin_delete')) ?>"><i class="fa-solid fa-delete-left"></i></button>
      <button class="kp-key" type="button" data-digit="0">0</button>
      <button class="kp-key kp-key-go" type="button" data-go><?= e(t('auth.enter')) ?></button>
    </div>
  </aside>
</div>
<?php endif; ?>
<?php View::foot(['js/pin.js']);
