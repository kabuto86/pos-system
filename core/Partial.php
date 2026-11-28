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
}
