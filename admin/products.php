<?php
// Senarai produk (mockup admin/products). Katalog VENDOR SEMASA; stok & stok
// minimum ialah nilai kedai yang dipilih. Tapisan melalui GET (boleh ditanda buku).
require __DIR__ . '/boot.php';

$filters = [
    'q'           => Request::string('q'),
    'category_id' => Request::int('category_id'),
    'status'      => in_array(Request::string('status'), ['low', 'off'], true) ? Request::string('status') : 'all',
];
$catalog = new Product\ListCatalogJob(Auth::vendorId());
$list = $catalog->handle($outlet['id'], $filters, Request::int('page', 1));
$summary = $catalog->summary($outlet['id']);
$categories = (new Product\ListCategoriesJob(Auth::vendorId()))->handle();
$n = fn (int $v) => number_format($v);
$pageUrl = fn (int $p) => 'products.php?' . http_build_query(array_filter($filters + ['page' => $p], fn ($v) => $v !== '' && $v !== 0 && $v !== 'all'));

View::head(t('admin.nav_products'));
Partial::adminStart($user, $vendor, $outlet, 'products');
?>
      <div class="d-flex flex-wrap align-items-end gap-3 mt-2 mb-4">
        <div class="me-auto">
          <h1 class="h2 fw-bold mb-1"><?= e(t('admin.nav_products')) ?></h1>
          <p class="text-body-secondary mb-0"><?= e(t('product.list_intro')) ?></p>
        </div>
        <a href="products-import.php" class="btn btn-light"><i class="fa-solid fa-file-csv"></i><?= e(t('import.button')) ?></a>
        <a href="product-edit.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i><?= e(t('product.add')) ?></a>
      </div>

      <section class="kp-panel kp-summary row g-0 mb-4" id="summary">
        <div class="col-6 col-md p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('product.sum_total')) ?></div><div class="kp-summary-figure" data-sum="total"><?= e($n($summary['total'])) ?></div></div>
        <div class="col-6 col-md p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('product.sum_active')) ?></div><div class="kp-summary-figure" data-sum="active"><?= e($n($summary['active'])) ?></div></div>
        <div class="col-6 col-md p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('product.sum_low')) ?></div><div class="kp-summary-figure text-warning" data-sum="low"><?= e($n($summary['low'])) ?></div></div>
        <div class="col-6 col-md p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('product.sum_out')) ?></div><div class="kp-summary-figure text-danger" data-sum="out"><?= e($n($summary['out_of_stock'])) ?></div></div>
        <div class="col-12 col-md p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('product.sum_no_barcode')) ?></div><div class="kp-summary-figure" data-sum="no_barcode"><?= e($n($summary['no_barcode'])) ?></div></div>
      </section>

      <form class="d-flex flex-wrap align-items-center gap-2 mb-3" method="get" action="products.php" id="filterForm">
        <div class="kp-search flex-grow-1">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="search" class="form-control" name="q" id="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('product.search_placeholder')) ?>" aria-label="<?= e(t('product.search_placeholder')) ?>">
        </div>
        <select class="form-select w-auto rounded-pill" name="category_id" aria-label="<?= e(t('product.filter_category')) ?>" data-autosubmit>
          <option value="0"><?= e(t('product.all_categories')) ?></option>
          <?php foreach ($categories as $c): ?>
          <option value="<?= e($c['id']) ?>"<?= $filters['category_id'] === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="kp-segment" role="group" aria-label="<?= e(t('product.filter_status')) ?>">
          <?php foreach (['all' => 'product.status_all', 'low' => 'product.status_low', 'off' => 'product.status_off'] as $value => $key): ?>
          <input type="radio" class="btn-check" name="status" value="<?= e($value) ?>" id="pf_<?= e($value) ?>" data-autosubmit<?= $filters['status'] === $value ? ' checked' : '' ?>>
          <label class="btn" for="pf_<?= e($value) ?>"><?= e(t($key)) ?></label>
          <?php endforeach; ?>
        </div>
        <button class="btn btn-light visually-hidden-focusable" type="submit"><?= e(t('common.search')) ?></button>
      </form>

      <div class="kp-panel">
        <div class="table-responsive">
          <table class="table kp-table-clean table-hover align-middle mb-0" id="productTable">
            <thead>
              <tr>
                <th><?= e(t('product.col_product')) ?></th>
                <th class="d-none d-lg-table-cell"><?= e(t('product.col_category')) ?></th>
                <th class="d-none d-md-table-cell"><?= e(t('product.col_codes')) ?></th>
                <th class="text-end"><?= e(t('product.col_price')) ?></th>
                <th class="text-end"><?= e(t('product.col_cost')) ?></th>
                <th class="text-end d-none d-xl-table-cell"><?= e(t('product.col_margin')) ?></th>
                <th class="text-end"><?= e(t('product.col_stock')) ?></th>
                <th class="text-end"><?= e(t('product.col_status')) ?></th>
              </tr>
            </thead>
            <tbody class="kp-num">
              <?php if (!$list['rows']): ?>
              <tr><td colspan="8" class="text-center text-body-secondary py-5"><?= e(t('product.none')) ?></td></tr>
              <?php endif; ?>
              <?php foreach ($list['rows'] as $p): ?>
              <tr<?= $p['is_active'] ? '' : ' class="kp-txn-void"' ?> data-product="<?= e($p['id']) ?>">
                <td>
                  <a href="product-edit.php?id=<?= e($p['id']) ?>" class="d-flex align-items-center gap-3 text-reset text-decoration-none">
                    <span class="kp-thumb kp-thumb-sm"><?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt=""><?php elseif ($p['icon']): ?><?= e($p['icon']) ?><?php else: ?><img src="<?= e(Product\ProductImage::defaultUrl()) ?>" alt=""><?php endif; ?></span>
                    <span>
                      <span class="fw-semibold d-block"><?= e($p['name']) ?></span>
                      <span class="small text-body-secondary"><?= e($p['unit']) ?><?php if (!$p['is_tax_exempt']): ?> · <?= e(t('product.taxable')) ?><?php endif; ?><?php if ($p['group_count']): ?> · <span class="text-primary fw-semibold"><?= e(t('product.groups', ['count' => $p['group_count']])) ?></span><?php endif; ?></span>
                    </span>
                  </a>
                </td>
                <td class="d-none d-lg-table-cell"><?= e($p['category_name'] ?? '—') ?></td>
                <td class="d-none d-md-table-cell">
                  <?php if ($p['barcode']): ?><span class="kp-code d-block"><?= e($p['barcode']) ?></span><?php else: ?><span class="kp-code d-block text-danger"><?= e(t('scan.no_barcode')) ?></span><?php endif; ?>
                  <?php if ($p['sku']): ?><span class="kp-code"><?= e($p['sku']) ?></span><?php endif; ?>
                </td>
                <td class="text-end fw-bold"><?= e(number_format((float) $p['price'], 2)) ?><?php if ($p['overridden']): ?><div class="small fw-normal text-body-secondary"><?= e(t('product.override_here')) ?></div><?php endif; ?></td>
                <td class="text-end"><?= $p['cost_price'] === null ? '<span class="text-body-secondary">—</span>' : e(number_format((float) $p['cost_price'], 2)) ?></td>
                <td class="text-end d-none d-xl-table-cell"><?= $p['margin'] === null ? '<span class="text-body-secondary">—</span>' : e($p['margin'] . '%') ?></td>
                <td class="text-end">
                  <?php if ($p['stock'] === null || !$p['available']): ?>
                  <span class="small text-body-secondary"><?= e(t('product.not_sold_here')) ?></span>
                  <?php elseif ($p['out']): ?>
                  <span class="kp-tag kp-tag-void"><?= e(t('product.stock_out_min', ['min' => qty($p['min_stock'])])) ?></span>
                  <?php elseif ($p['low']): ?>
                  <span class="kp-tag kp-tag-low"><?= e(t('product.stock_min', ['qty' => qty($p['stock']), 'min' => qty($p['min_stock'])])) ?></span>
                  <?php else: ?>
                  <?= e(qty($p['stock'])) ?> <span class="small text-body-secondary"><?= e(t('product.min_short', ['min' => qty($p['min_stock'])])) ?></span>
                  <?php endif; ?>
                </td>
                <td class="text-end"><?= $p['is_active'] ? '<span class="kp-tag kp-tag-paid">' . e(t('product.active')) . '</span>' : '<span class="kp-tag kp-tag-off">' . e(t('product.inactive')) . '</span>' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-3 border-top">
          <span class="small text-body-secondary" id="rangeText"><?= e(t('product.range', ['from' => $n($list['from']), 'to' => $n($list['to']), 'total' => $n($list['total'])])) ?></span>
          <?php if ($list['pages'] > 1): ?>
          <nav aria-label="<?= e(t('product.pages')) ?>">
            <ul class="pagination pagination-sm mb-0">
              <?php
              $pg = $list['page'];
              $shown = array_unique(array_filter([1, $pg - 1, $pg, $pg + 1, $list['pages']], fn ($x) => $x >= 1 && $x <= $list['pages']));
              sort($shown);
              ?>
              <li class="page-item<?= $pg <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl(max(1, $pg - 1))) ?>" aria-label="<?= e(t('product.prev')) ?>"><i class="fa-solid fa-chevron-left"></i></a></li>
              <?php $prev = 0; foreach ($shown as $x): ?>
              <?php if ($x - $prev > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
              <li class="page-item<?= $x === $pg ? ' active' : '' ?>"><a class="page-link" href="<?= e($pageUrl($x)) ?>"<?= $x === $pg ? ' aria-current="page"' : '' ?>><?= e($x) ?></a></li>
              <?php $prev = $x; endforeach; ?>
              <li class="page-item<?= $pg >= $list['pages'] ? ' disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl(min($list['pages'], $pg + 1))) ?>" aria-label="<?= e(t('product.next')) ?>"><i class="fa-solid fa-chevron-right"></i></a></li>
            </ul>
          </nav>
          <?php endif; ?>
        </div>
      </div>
<?php Partial::adminEnd(); View::foot(['js/products.js']);
