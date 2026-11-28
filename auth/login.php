<?php
// Log masuk e-mel: tauke, admin, superadmin (PELAN.md 4.1).
// Juruwang & waiter guna PIN pada peranti berdaftar (cashier/login.php).
require __DIR__ . '/../core/bootstrap.php';

$user = Auth::user();
if ($user !== null && $user['method'] === 'password') {
    View::redirect(Auth::home($user));
}

View::head(t('auth.login'));
?>
<div class="row g-0 min-vh-100">

  <aside class="col-lg-6 kp-auth-brand d-none d-lg-flex flex-column p-5">
    <span class="kp-brand kp-brand-light">KedaiPOS</span>
    <div class="my-auto">
      <h1 class="kp-auth-headline mb-4"><?= e(t('auth.headline')) ?></h1>
      <div class="d-flex flex-column gap-4 mb-2">
        <div class="kp-auth-point">
          <i class="fa-solid fa-store"></i>
          <div>
            <div class="fw-bold"><?= e(t('auth.point_outlet')) ?></div>
            <div class="small text-body-secondary"><?= e(t('auth.point_outlet_text')) ?></div>
          </div>
        </div>
        <div class="kp-auth-point">
          <i class="fa-solid fa-tablet-screen-button"></i>
          <div>
            <div class="fw-bold"><?= e(t('auth.point_device')) ?></div>
            <div class="small text-body-secondary"><?= e(t('auth.point_device_text')) ?></div>
          </div>
        </div>
        <div class="kp-auth-point">
          <i class="fa-solid fa-user-lock"></i>
          <div>
            <div class="fw-bold"><?= e(t('auth.point_revoke')) ?></div>
            <div class="small text-body-secondary"><?= e(t('auth.point_revoke_text')) ?></div>
          </div>
        </div>
      </div>
    </div>
  </aside>

  <main class="col-lg-6 d-flex flex-column px-4 py-5">
    <div class="d-flex d-lg-none mb-5"><span class="kp-brand">KedaiPOS</span></div>

    <div class="kp-auth-form w-100 mx-auto my-auto">
      <h2 class="h3 fw-bold mb-1"><?= e(t('auth.login')) ?></h2>
      <p class="text-body-secondary mb-4"><?= e(t('auth.login_for')) ?></p>

      <div class="alert alert-danger d-flex gap-2 small py-2 mb-4 d-none" role="alert" id="loginError">
        <i class="fa-solid fa-circle-exclamation mt-1"></i>
        <span data-alert-text></span>
      </div>

      <form id="loginForm" novalidate>
        <div class="mb-3">
          <label for="email" class="form-label"><?= e(t('auth.email')) ?></label>
          <input type="email" class="form-control form-control-lg" id="email" name="email" autocomplete="username" required>
        </div>
        <div class="mb-2">
          <label for="password" class="form-label"><?= e(t('auth.password')) ?></label>
          <div class="input-group kp-input-group">
            <input type="password" class="form-control form-control-lg" id="password" name="password" autocomplete="current-password" required>
            <button class="btn btn-light kp-btn-icon" type="button" id="togglePassword" aria-label="<?= e(t('auth.show_password')) ?>" title="<?= e(t('auth.show_password')) ?>"><i class="fa-regular fa-eye"></i></button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100 mt-4"><?= e(t('auth.login')) ?></button>
      </form>

      <hr class="my-4">

      <div class="d-flex gap-3 small text-body-secondary">
        <i class="fa-solid fa-circle-info mt-1"></i>
        <span><?= e(t('auth.staff_hint')) ?> <a href="../cashier/login.php"><?= e(t('auth.staff_hint_link')) ?></a></span>
      </div>
    </div>
  </main>
</div>
<?php View::foot(['js/login.js']);
