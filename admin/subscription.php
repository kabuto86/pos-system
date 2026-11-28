<?php
// Vendor digantung / langganan tamat: admin hanya boleh melihat mesej ini (PELAN.md 4.5).
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['admin'], '../auth/login.php', true);
if (!$user['restricted']) {
    View::redirect(Auth::home($user));
}
$vendor = (new Vendor\GetVendorJob(Auth::vendorId()))->handle();

View::head(t('subscription.title'));
Partial::adminTopbar($user, $vendor['name']);
?>
<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-6">
      <div class="kp-panel p-4 p-lg-5 text-center">
        <span class="kp-module-icon mb-3"><i class="fa-solid fa-circle-pause"></i></span>
        <h1 class="h3 fw-bold mb-2"><?= e(t('subscription.title')) ?></h1>
        <p class="text-body-secondary mb-4"><?= e(t('auth.subscription_ended')) ?></p>
        <p class="small mb-0"><?= e(t('subscription.status', ['status' => t('vendor.status.' . $vendor['status'])])) ?></p>
      </div>
    </div>
  </div>
</main>
<?php View::foot();
