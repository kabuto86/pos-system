<?php
// Dashboard admin kedai (mockup admin/index): jualan hari perniagaan semasa,
// transaksi, paling laku, cara bayar, kaunter dibuka, stok rendah ikut
// min_stock kedai. VENDOR SEMASA & kedai dipilih sahaja.
require __DIR__ . '/boot.php';

$d = (new Report\DashboardJob(Auth::vendorId()))->handle($outlet['id']);
$now = new DateTimeImmutable();
$hour = (int) $now->format('G');
$greeting = t($hour < 12 ? 'dashboard.morning' : ($hour < 14 ? 'dashboard.noon' : ($hour < 19 ? 'dashboard.afternoon' : 'dashboard.evening')));
$day = new DateTimeImmutable($d['business_day']);
$money = fn ($v) => number_format((float) $v, 2);
$hourLabel = fn (int $h) => (string) ($h % 12 === 0 ? 12 : $h % 12);
$qty = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
// Lebar bar ikut kelas Bootstrap (tiada inline CSS): dibundar ke 25/50/75/100%
$width = fn (int $share) => $share >= 88 ? 'w-100' : ($share >= 63 ? 'w-75' : ($share >= 38 ? 'w-50' : 'w-25'));
$bars = $d['hours'];
$barWidth = 48;
$viewWidth = max(1, count($bars) * $barWidth - 12);

View::head(t('admin.nav_dashboard'));
Partial::adminStart($user, $vendor, $outlet, 'index');
?>
      <h1 class="h2 fw-bold mt-2 mb-1"><?= e(t('dashboard.greeting', ['greeting' => $greeting, 'name' => $user['full_name']])) ?></h1>
      <p class="text-body-secondary mb-4"><?= e(t('dashboard.subtitle', [
          'outlet' => $outlet['name'],
          'day'    => t('date.day_' . $day->format('w')),
          'date'   => $day->format('j') . ' ' . t('date.month_' . $day->format('n')),
          'time'   => $now->format('H:i'),
      ])) ?></p>

      <section class="kp-hero p-4 p-lg-5 mb-4">
        <div class="row g-4 align-items-end">
          <div class="col-lg-7">
            <div class="text-body-secondary mb-2"><?= e(t('dashboard.sales_today')) ?></div>
            <div class="kp-hero-figure mb-2" id="salesToday">RM <?= e($money($d['sales'])) ?></div>
            <?php if ($d['delta'] !== null): ?>
            <div><span class="<?= $d['delta'] >= 0 ? 'kp-delta-up' : 'kp-delta-down' ?>"><?= e(($d['delta'] >= 0 ? '+' : '') . $d['delta'] . '%') ?></span> <span class="text-body-secondary"><?= e(t('dashboard.vs_last_week', ['day' => t('date.day_' . $day->format('w'))])) ?></span></div>
            <?php endif; ?>

            <?php if ($d['count'] > 0): ?>
            <svg class="kp-bars w-100 mt-4" viewBox="0 0 <?= e($viewWidth) ?> 96" role="img" aria-label="<?= e(t('dashboard.by_hour')) ?>">
              <?php foreach ($bars as $i => $b): $h = max(2, (int) round($b['height'] * 0.78)); ?>
              <rect x="<?= e($i * $barWidth) ?>" y="<?= e(84 - $h) ?>" width="36" height="<?= e($h) ?>" rx="4"<?= $b['now'] ? ' class="kp-bar-now"' : '' ?>><title><?= e(sprintf('%02d:00 — RM %s', $b['hour'], $money($b['amount']))) ?></title></rect>
              <?php if ($i % 2 === 0): ?><text x="<?= e($i * $barWidth + 18) ?>" y="96" text-anchor="middle"><?= e($hourLabel($b['hour'])) ?></text><?php endif; ?>
              <?php endforeach; ?>
            </svg>
            <?php else: ?>
            <p class="text-body-secondary mt-4 mb-0"><?= e(t('dashboard.no_sales')) ?></p>
            <?php endif; ?>
          </div>
          <div class="col-lg-4 offset-lg-1">
            <div class="kp-hero-split py-3">
              <div class="text-body-secondary small"><?= e(t('dashboard.transactions')) ?></div>
              <div class="h3 fw-bold mb-0 kp-num" id="txnCount"><?= e($d['count']) ?> <span class="fs-6 fw-normal text-body-secondary"><?= e(t('dashboard.average', ['amount' => $money($d['average'])])) ?></span></div>
            </div>
            <div class="kp-hero-split py-3">
              <div class="text-body-secondary small"><?= e(t('dashboard.counters_open')) ?></div>
              <div class="h3 fw-bold mb-0 kp-num"><?= e(count($d['shifts'])) ?></div>
            </div>
            <div class="kp-hero-split py-3">
              <div class="text-body-secondary small"><?= e(t('dashboard.busiest')) ?></div>
              <div class="h3 fw-bold mb-0 kp-num"><?= $d['busiest'] === null ? '—' : e(sprintf('%02d:00 – %02d:00', $d['busiest'], ($d['busiest'] + 1) % 24)) ?></div>
            </div>
          </div>
        </div>
      </section>

      <div class="row g-4">
        <div class="col-xl-7">
          <section class="kp-panel p-4 h-100">
            <h2 class="h5 fw-bold mb-3"><?= e(t('dashboard.top_today')) ?></h2>
            <?php if (!$d['top']): ?>
            <p class="text-body-secondary small mb-0"><?= e(t('dashboard.no_sales')) ?></p>
            <?php endif; ?>
            <ol class="list-unstyled mb-0" id="topProducts">
              <?php foreach ($d['top'] as $i => $p): ?>
              <li class="d-flex align-items-center gap-3 py-2">
                <span class="kp-rank"><?= e($i + 1) ?></span>
                <div class="flex-grow-1">
                  <div class="d-flex justify-content-between"><span class="fw-semibold"><?= e($p['name']) ?></span><span class="kp-num">RM <?= e($money($p['amount'])) ?></span></div>
                  <div class="progress kp-progress-thin mt-1" role="progressbar" aria-label="<?= e(t('dashboard.units', ['qty' => $qty($p['qty'])])) ?>" aria-valuenow="<?= e($p['share']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar <?= e($width($p['share'])) ?>"></div></div>
                  <div class="small text-body-secondary mt-1"><?= e(t('dashboard.units', ['qty' => $qty($p['qty'])])) ?></div>
                </div>
              </li>
              <?php endforeach; ?>
            </ol>
          </section>
        </div>

        <div class="col-xl-5 d-flex flex-column gap-4">
          <section class="kp-panel p-4 <?= $d['low_stock']['count'] ? 'border-danger-subtle' : '' ?>" id="lowStock">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h2 class="h5 fw-bold mb-0"><?= e(t('dashboard.restock')) ?></h2>
              <span class="badge rounded-pill <?= $d['low_stock']['count'] ? 'text-bg-danger' : 'text-bg-light' ?>" data-low-count><?= e($d['low_stock']['count']) ?></span>
            </div>
            <?php if (!$d['low_stock']['items']): ?>
            <p class="small text-body-secondary mb-3"><?= e(t('dashboard.stock_ok')) ?></p>
            <?php else: ?>
            <ul class="list-unstyled mb-3 small">
              <?php foreach ($d['low_stock']['items'] as $s): ?>
              <li class="d-flex justify-content-between gap-2 py-1" data-low-item="<?= e($s['id']) ?>">
                <a class="text-reset text-decoration-none" href="product-edit.php?id=<?= e($s['id']) ?>"><?= e($s['name']) ?></a>
                <span class="text-nowrap"><span class="text-danger fw-semibold"><?= e($s['out'] ? t('dashboard.out') : t('dashboard.left', ['qty' => $qty($s['stock'])])) ?></span> <span class="text-body-secondary"><?= e(t('dashboard.min', ['qty' => $qty($s['min_stock'])])) ?></span></span>
              </li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <a href="products.php?status=low" class="btn btn-light btn-sm"><i class="fa-solid fa-boxes-stacked"></i><?= e(t('dashboard.see_all')) ?></a>
          </section>

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('dashboard.payments')) ?></h2>
            <?php if (!$d['payments']): ?>
            <p class="small text-body-secondary mb-0"><?= e(t('dashboard.no_sales')) ?></p>
            <?php endif; ?>
            <?php foreach ($d['payments'] as $p): ?>
            <div class="d-flex justify-content-between py-1"><span><i class="fa-solid <?= e($p['icon'] ?: 'fa-money-bill') ?> kp-pay-icon"></i> <?= e($p['label']) ?></span><span class="kp-num fw-semibold">RM <?= e($money($p['amount'])) ?></span></div>
            <?php endforeach; ?>
            <hr>
            <h3 class="h6 fw-bold mb-2"><?= e(t('dashboard.counters_open')) ?></h3>
            <?php if (!$d['shifts']): ?>
            <p class="small text-body-secondary mb-0"><?= e(t('dashboard.no_counters')) ?></p>
            <?php endif; ?>
            <?php foreach ($d['shifts'] as $s): ?>
            <div class="d-flex justify-content-between small py-1"><span><?= e($s['terminal'] . ', ' . $s['cashier']) ?></span><span class="kp-status kp-status-live"><?= e(t('dashboard.since', ['time' => date('H:i', strtotime($s['opened_at']))])) ?></span></div>
            <?php endforeach; ?>
          </section>
        </div>
      </div>
<?php Partial::adminEnd(); View::foot();
