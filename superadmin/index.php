<?php
// Panel platform. Senarai vendor, pelan & langganan dibina di Fasa 14.
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::page(['superadmin'], '../auth/login.php');

View::head(t('superadmin.title'));
Partial::adminTopbar($user);
?>
<main class="container py-5">
  <div class="kp-panel p-4 p-lg-5">
    <h1 class="h3 fw-bold mb-2"><?= e(t('superadmin.title')) ?></h1>
    <p class="text-body-secondary mb-0"><?= e(t('superadmin.coming')) ?></p>
  </div>
</main>
<?php View::foot();
