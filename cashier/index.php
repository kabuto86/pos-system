<?php
// Skrin jualan kaunter. Fasa 2: pintu masuk sahaja (sesi PIN + syif terbuka).
// Jualan penuh, troli & bayaran dibina di Fasa 3 (mockup cashier/index.html).
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['cashier'], 'login.php');
$current = (new Shift\CurrentShiftJob(Auth::vendorId()))->handle((int) Auth::terminalId());
if ($current['shift'] === null) {
    View::redirect('shift.php');
}

View::head(t('pos.title'));
Partial::cashierTopbar($user);
?>
<main class="container py-5">
  <div class="kp-panel p-4 p-lg-5 text-center">
    <span class="kp-module-icon mb-3"><i class="fa-solid fa-cash-register"></i></span>
    <h1 class="h4 fw-bold mb-2"><?= e(t('shift.is_open')) ?></h1>
    <p class="text-body-secondary mb-4"><?= e(t('pos.coming')) ?></p>
    <a href="shift.php" class="btn btn-light"><i class="fa-solid fa-lock"></i><?= e(t('shift.close')) ?></a>
  </div>
</main>
<?php View::foot();
