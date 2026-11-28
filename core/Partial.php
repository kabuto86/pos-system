<?php
// Bahagian halaman yang berulang: bar atas admin & kaunter.
// Semua teks melalui t(), semua output melalui e().

class Partial
{
    // Bar atas untuk admin / tauke.
    public static function adminTopbar(array $user, string $vendorName = '', string $outletName = ''): void
    {
        ?>
<header class="kp-topbar">
  <div class="container d-flex align-items-center gap-3 py-2">
    <span class="kp-brand">KedaiPOS</span>
    <?php if ($vendorName !== ''): ?>
    <div class="vr d-none d-lg-block"></div>
    <div class="d-none d-lg-block lh-sm">
      <div class="fw-bold"><?= e($vendorName) ?></div>
      <?php if ($outletName !== ''): ?><div class="small text-body-secondary"><?= e($outletName) ?></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="ms-auto dropdown">
      <button class="btn btn-light kp-pill dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="fa-regular fa-user"></i><?= e($user['full_name']) ?>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php if ($user['role'] === 'admin' && !$user['restricted']): ?>
        <li><a class="dropdown-item" href="../auth/outlet.php"><i class="fa-solid fa-store fa-fw"></i><?= e(t('auth.choose_outlet')) ?></a></li>
        <li><hr class="dropdown-divider"></li>
        <?php endif; ?>
        <li><a class="dropdown-item text-danger" href="#" data-logout="../api/auth/logout.php"><i class="fa-solid fa-arrow-right-from-bracket fa-fw"></i><?= e(t('auth.logout')) ?></a></li>
      </ul>
    </div>
  </div>
</header>
        <?php
    }

    // Bar atas untuk kaunter (sesi PIN). $shift: syif terbuka (cip "Syif sejak").
    // $back: pautan "Kembali ke jualan" menggantikan jenama (skrin sejarah).
    public static function cashierTopbar(array $user, ?array $shift = null, ?string $back = null): void
    {
        $terminal = $user['terminal'];
        ?>
<header class="kp-topbar flex-shrink-0 d-print-none">
  <div class="d-flex align-items-center gap-3 px-3 px-lg-4 py-2">
    <?php if ($back !== null): ?>
    <a href="<?= e($back) ?>" class="btn btn-light kp-pill"><i class="fa-solid fa-arrow-left"></i><?= e(t('pos.back_to_sales')) ?></a>
    <?php else: ?>
    <span class="kp-brand">KedaiPOS</span>
    <div class="vr d-none d-lg-block"></div>
    <div class="d-none d-lg-block lh-sm">
      <div class="fw-bold"><?= e($terminal['vendor_name']) ?></div>
      <div class="small text-body-secondary"><?= e($terminal['outlet_name']) ?></div>
    </div>
    <?php endif; ?>
    <div class="ms-auto d-flex align-items-center gap-2">
      <span class="kp-chip"><i class="fa-solid fa-cash-register"></i><?= e($terminal['name']) ?></span>
      <?php if ($shift !== null): ?>
      <span class="kp-chip d-none d-sm-inline-flex"><span class="kp-status kp-status-live"><?= e(t('pos.shift_since', ['time' => date('H:i', strtotime($shift['opened_at']))])) ?></span></span>
      <?php endif; ?>
      <div class="dropdown">
        <button class="btn btn-light kp-pill dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
          <i class="fa-regular fa-user"></i><?= e($user['full_name']) ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <?php if ($shift !== null): ?>
          <li><a class="dropdown-item" href="index.php"><i class="fa-solid fa-cash-register fa-fw"></i><?= e(t('pos.title')) ?></a></li>
          <li><a class="dropdown-item" href="history.php"><i class="fa-solid fa-clock-rotate-left fa-fw"></i><?= e(t('history.title')) ?></a></li>
          <?php endif; ?>
          <li><a class="dropdown-item" href="#" data-logout="../api/auth/logout.php" data-fallback="../cashier/login.php"><i class="fa-solid fa-lock fa-fw"></i><?= e(t('auth.switch_staff')) ?></a></li>
          <?php if ($shift !== null): ?>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="shift.php"><i class="fa-solid fa-door-closed fa-fw"></i><?= e(t('shift.close')) ?></a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</header>
        <?php
    }

    // Rangka admin kedai (mockup admin/*): sidebar + bar atas. Tutup dengan adminEnd().
    // $active: kunci menu semasa. Hanya halaman yang sudah dibina dipapar dalam menu.
    public static function adminStart(array $user, array $vendor, array $outlet, string $active): void
    {
        $groups = [
            ''           => [['index', 'index.php', 'fa-chart-pie', t('admin.nav_dashboard')]],
            'nav_sales'  => [
                ['products', 'products.php', 'fa-box', t('admin.nav_products')],
                ['categories', 'categories.php', 'fa-layer-group', t('admin.nav_categories')],
                ['variations', 'variations.php', 'fa-sliders', t('admin.nav_variations')],
            ],
            'nav_outlet' => [
                ['devices', 'devices.php', 'fa-cash-register', t('admin.nav_devices')],
                ['subscription', 'subscription.php', 'fa-credit-card', t('admin.nav_subscription')],
            ],
        ];
        ?>
<div class="d-flex min-vh-100">
  <div class="kp-side-wrap flex-shrink-0">
  <aside class="offcanvas-lg offcanvas-start kp-side h-100" tabindex="-1" id="sidebar" aria-label="<?= e(t('admin.menu')) ?>">
    <div class="offcanvas-header">
      <span class="kp-brand">KedaiPOS</span>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="<?= e(t('common.close')) ?>"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column px-3 pb-3">
      <div class="d-none d-lg-flex align-items-center gap-2 px-2 pt-4 pb-3">
        <span class="kp-brand">KedaiPOS</span>
      </div>
      <?php foreach ($groups as $group => $links): ?>
      <?php if ($group !== ''): ?><div class="kp-side-group"><?= e(t('admin.' . $group)) ?></div><?php endif; ?>
      <nav class="nav nav-pills flex-column">
        <?php foreach ($links as [$key, $href, $icon, $label]): ?>
        <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><i class="fa-solid <?= e($icon) ?> fa-fw"></i><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php endforeach; ?>
    </div>
  </aside>
  </div>

  <div class="flex-grow-1 min-w-0">
    <header class="d-flex align-items-center gap-2 px-3 px-lg-5 pt-4 pb-2">
      <button class="btn btn-light kp-btn-icon d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="<?= e(t('admin.menu')) ?>"><i class="fa-solid fa-bars"></i></button>
      <span class="kp-chip text-truncate"><i class="fa-solid fa-store"></i><?= e(t('admin.vendor_outlet', ['vendor' => $vendor['name'], 'outlet' => $outlet['name']])) ?></span>
      <div class="ms-auto dropdown">
        <button class="btn btn-light kp-pill dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
          <i class="fa-regular fa-user"></i><?= e($user['full_name']) ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="../auth/outlet.php"><i class="fa-solid fa-store fa-fw"></i><?= e(t('auth.choose_outlet')) ?></a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="#" data-logout="../api/auth/logout.php"><i class="fa-solid fa-arrow-right-from-bracket fa-fw"></i><?= e(t('auth.logout')) ?></a></li>
        </ul>
      </div>
    </header>

    <main class="px-3 px-lg-5 pb-5">
        <?php
    }

    public static function adminEnd(): void
    {
        echo "\n    </main>\n  </div>\n</div>\n";
    }

    // "Produk tidak dijumpai" (mockup admin/product-missing): mesej SAMA untuk id
    // vendor lain dan id yang tidak wujud — tiada beza yang membocorkan kewujudan.
    public static function productMissing(array $vendor): void
    {
        ?>
      <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6 text-center py-5 my-lg-5">
          <span class="kp-role-swatch kp-sw-mint mx-auto mb-4"><i class="fa-solid fa-box-open"></i></span>
          <h1 class="h2 fw-bold mb-2"><?= e(t('product.missing_title')) ?></h1>
          <p class="text-body-secondary mb-4"><?= e(t('product.missing_body', ['vendor' => $vendor['name']])) ?></p>
          <div class="d-flex justify-content-center gap-2">
            <a href="products.php" class="btn btn-primary"><i class="fa-solid fa-arrow-left"></i><?= e(t('product.back_to_list')) ?></a>
          </div>
        </div>
      </div>
        <?php
    }
}
