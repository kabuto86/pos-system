<?php
// Laman admin kedai (Fasa 2: peranti & kunci PIN sahaja).
// Dashboard penuh, katalog, laporan dibina di fasa 6, 12, 13.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['admin'], '../auth/login.php');
if (Auth::outletId() === null) {
    View::redirect('../auth/outlet.php');
}
$vendor = (new Vendor\GetVendorJob(Auth::vendorId()))->handle();
$outlet = (new Outlet\ValidateOutletJob(Auth::vendorId()))->handle((int) Auth::outletId());
$terminals = (new Terminal\ListTerminalsJob(Auth::vendorId()))->handle($outlet['id']);
$locked = (new User\ListLockedStaffJob(Auth::vendorId()))->handle($outlet['id']);
$typeLabels = ['cashier' => t('device.type_cashier'), 'waiter' => t('device.type_waiter'), 'kitchen' => t('device.type_kitchen')];

View::head(t('admin.title'));
Partial::adminTopbar($user, $vendor['name'], $outlet['name']);
?>
<main class="container py-4 py-lg-5">
  <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <div>
      <h1 class="h3 fw-bold mb-0"><?= e($outlet['name']) ?></h1>
      <div class="text-body-secondary small"><?= e(t('admin.plan', ['plan' => $vendor['plan_name'] ?? '-'])) ?></div>
    </div>
    <a href="../auth/outlet.php#device" class="btn btn-primary ms-auto"><i class="fa-solid fa-tablet-screen-button"></i><?= e(t('device.register')) ?></a>
  </div>

  <div class="alert alert-danger small py-2 d-none" role="alert" id="pageError"><span data-alert-text></span></div>

  <div class="row g-4">
    <section class="col-lg-7">
      <div class="kp-panel p-4 h-100">
        <h2 class="h5 fw-bold mb-3"><?= e(t('device.devices')) ?></h2>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr>
                <th><?= e(t('device.device')) ?></th>
                <th><?= e(t('device.type')) ?></th>
                <th><?= e(t('device.status')) ?></th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($terminals as $t): ?>
              <tr>
                <td><span class="fw-semibold"><?= e($t['name']) ?></span> <span class="text-body-secondary small"><?= e($t['code']) ?></span></td>
                <td><?= e($typeLabels[$t['type']] ?? $t['type']) ?></td>
                <td>
                  <?php if ($t['registered']): ?>
                  <span class="kp-status kp-status-live"><?= e(t('device.registered')) ?></span>
                  <?php else: ?>
                  <span class="kp-status kp-status-off"><?= e(t('device.unregistered')) ?></span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($t['registered']): ?>
                  <button class="btn btn-light btn-sm text-danger" data-revoke="<?= e($t['id']) ?>" data-confirm="<?= e(t('device.revoke_confirm', ['name' => $t['name']])) ?>"><i class="fa-solid fa-ban"></i><?= e(t('device.revoke')) ?></button>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section class="col-lg-5">
      <div class="kp-panel p-4 h-100">
        <h2 class="h5 fw-bold mb-3"><?= e(t('staff.locked_title')) ?></h2>
        <?php if (!$locked): ?>
        <p class="text-body-secondary small mb-0"><?= e(t('staff.none_locked')) ?></p>
        <?php endif; ?>
        <?php foreach ($locked as $s): ?>
        <div class="d-flex align-items-center gap-2 py-2 border-bottom">
          <span class="kp-initial"><i class="fa-solid fa-lock"></i></span>
          <span class="flex-grow-1 fw-semibold"><?= e($s['full_name']) ?></span>
          <button class="btn btn-light btn-sm" data-unlock="<?= e($s['id']) ?>"><i class="fa-solid fa-lock-open"></i><?= e(t('staff.unlock')) ?></button>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</main>
<?php View::foot(['js/admin.js']);
