<?php
// Aplikasi waiter. Fasa 2: pintu masuk sahaja (sesi PIN + modul waiter_app).
// Paparan meja & pesanan dibina di Fasa 8 (mockup waiter/index.html).
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['waiter'], '../cashier/login.php');
Module::require(Auth::vendorId(), 'waiter_app');

View::head(t('waiter.title'));
Partial::cashierTopbar($user);
?>
<main class="container py-5">
  <div class="kp-panel p-4 text-center">
    <h1 class="h4 fw-bold mb-2"><?= e(t('waiter.title')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('waiter.coming')) ?></p>
  </div>
</main>
<?php View::foot();
