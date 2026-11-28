<?php
// Pilihan & variasi halaman penuh (mockup admin/variations) — menggantikan
// editor modal lama js/admin.js. Kod dijana dari label dan DIKUNCI selepas
// disimpan (makeLineId() bergantung padanya). Beza harga negatif dibenarkan.
// ?product= produk vendor lain / tidak wujud -> 404 "Produk tidak dijumpai".
require __DIR__ . '/boot.php';

$job = new Variation\GetVariationsJob(Auth::vendorId());
$withGroups = $job->productsWithGroups();
$productId = Request::int('product');
if ($productId <= 0 && $withGroups) {
    $productId = $withGroups[0]['id'];
}
$data = null;
if ($productId > 0) {
    try {
        $data = $job->handle($productId);
    } catch (JobException) {
        http_response_code(404);
        View::head(t('product.missing_title'));
        Partial::adminStart($user, $vendor, $outlet, 'variations');
        Partial::productMissing($vendor);
        Partial::adminEnd();
        View::foot();
        exit;
    }
}

View::head(t('admin.nav_variations'));
Partial::adminStart($user, $vendor, $outlet, 'variations');
?>
      <div class="d-flex flex-wrap align-items-end gap-3 mt-2 mb-4">
        <div class="me-auto">
          <h1 class="h2 fw-bold mb-1"><?= e(t('admin.nav_variations')) ?></h1>
          <p class="text-body-secondary mb-0"><?= e(t('variation.intro')) ?></p>
        </div>
      </div>

      <div class="row g-4">
        <div class="col-lg-4 col-xl-3">
          <section class="kp-panel p-3">
            <div class="small text-body-secondary px-2 mb-2"><?= e(t('variation.with_options')) ?></div>
            <?php if (!$withGroups): ?>
            <p class="small text-body-secondary px-2"><?= e(t('variation.none_yet')) ?></p>
            <?php endif; ?>
            <nav class="nav nav-pills flex-column" id="productNav">
              <?php foreach ($withGroups as $p): $on = $data && $p['id'] === $data['product']['id']; ?>
              <a href="variations.php?product=<?= e($p['id']) ?>" class="nav-link d-flex justify-content-between align-items-center<?= $on ? ' active' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($p['name']) ?><span class="small<?= $on ? ' fw-normal' : ' text-body-secondary' ?>"><?= e(t('product.groups', ['count' => $p['group_count']])) ?></span></a>
              <?php endforeach; ?>
            </nav>
            <hr>
            <label for="addTo" class="form-label px-1"><?= e(t('variation.add_to_other')) ?></label>
            <div class="kp-search">
              <i class="fa-solid fa-magnifying-glass"></i>
              <input type="search" class="form-control" id="addTo" placeholder="<?= e(t('variation.search_product')) ?>" autocomplete="off" aria-controls="addToResults">
            </div>
            <div class="list-group list-group-flush mt-2" id="addToResults"></div>
          </section>
        </div>

        <div class="col-lg-8 col-xl-9 d-flex flex-column gap-4">
          <?php if ($data === null): ?>
          <section class="kp-panel p-5 text-center text-body-secondary"><?= e(t('variation.pick_product')) ?></section>
          <?php else: $p = $data['product']; ?>
          <section class="kp-panel p-3 px-lg-4 d-flex flex-wrap align-items-center gap-3">
            <span class="kp-thumb kp-thumb-sm"><?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt=""><?php elseif ($p['icon']): ?><?= e($p['icon']) ?><?php else: ?><img src="<?= e(Product\ProductImage::defaultUrl()) ?>" alt=""><?php endif; ?></span>
            <div class="flex-grow-1">
              <div class="fw-bold"><?= e($p['name']) ?></div>
              <div class="small text-body-secondary kp-num"><?= e(t('variation.base_price', ['price' => number_format((float) $p['price'], 2)])) ?><?php if ($p['barcode']): ?> · <?= e(t('variation.barcode', ['code' => $p['barcode']])) ?><?php endif; ?></div>
            </div>
            <div class="text-end">
              <div class="small text-body-secondary"><?= e(t('variation.price_range')) ?></div>
              <div class="fw-bold kp-num" id="priceRange">—</div>
            </div>
            <a href="product-edit.php?id=<?= e($p['id']) ?>" class="btn btn-light btn-sm"><i class="fa-solid fa-pen"></i><?= e(t('variation.edit_product')) ?></a>
          </section>

          <div class="alert alert-danger d-flex gap-2 align-items-start d-none mb-0" role="alert" id="pageError">
            <i class="fa-solid fa-circle-exclamation mt-1"></i><div data-alert-text></div>
          </div>
          <div class="alert alert-success d-flex gap-2 align-items-start d-none mb-0" role="status" id="savedAlert">
            <i class="fa-solid fa-circle-check mt-1"></i><div><?= e(t('variation.saved')) ?></div>
          </div>

          <div class="d-flex flex-column gap-4" id="groups"></div>
          <p class="text-body-secondary d-none mb-0" id="noGroups"><?= e(t('variation.no_groups')) ?></p>

          <button type="button" class="btn btn-light align-self-start" id="addGroup"><i class="fa-solid fa-plus"></i><?= e(t('variation.add_group')) ?></button>

          <div class="sticky-bottom bg-white border-top d-flex flex-wrap gap-2 justify-content-end align-items-center py-3 px-3 rounded-top-4">
            <span class="small text-body-secondary me-auto"><i class="fa-solid fa-circle-info me-1"></i><?= e(t('variation.inactive_help')) ?></span>
            <a href="variations.php?product=<?= e($p['id']) ?>" class="btn btn-light"><?= e(t('common.cancel')) ?></a>
            <button type="button" class="btn btn-primary" id="saveBtn"><i class="fa-solid fa-check"></i><?= e(t('variation.save')) ?></button>
          </div>
          <?php endif; ?>
        </div>
      </div>

<template id="groupTpl">
  <section class="kp-panel" data-group>
    <div class="d-flex flex-wrap align-items-end gap-3 p-4 pb-3">
      <span class="kp-handle align-self-center" draggable="true" data-group-handle aria-label="<?= e(t('variation.drag_group')) ?>"><i class="fa-solid fa-grip-vertical"></i></span>
      <div class="flex-grow-1">
        <label class="form-label" data-name-label><?= e(t('variation.group_name')) ?></label>
        <input type="text" class="form-control" data-g="name" maxlength="100">
        <div class="invalid-feedback d-none" data-g-error="name"></div>
      </div>
      <div>
        <div class="form-label"><?= e(t('variation.mode')) ?></div>
        <div class="kp-segment" role="group" aria-label="<?= e(t('variation.mode')) ?>">
          <input type="radio" class="btn-check" value="single" data-g="type">
          <label class="btn"><?= e(t('variation.single')) ?></label>
          <input type="radio" class="btn-check" value="multi" data-g="type">
          <label class="btn"><?= e(t('variation.multi')) ?></label>
        </div>
      </div>
      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" role="switch" data-g="required">
        <label class="form-check-label ms-2"><?= e(t('variation.required')) ?></label>
      </div>
      <button type="button" class="btn btn-light kp-btn-icon text-danger" data-remove-group aria-label="<?= e(t('variation.remove_group')) ?>"><i class="fa-regular fa-trash-can"></i></button>
    </div>
    <div class="table-responsive">
      <table class="table kp-table-clean align-middle mb-0">
        <thead>
          <tr><th></th><th><?= e(t('variation.label')) ?></th><th><?= e(t('variation.code')) ?></th><th class="text-end"><?= e(t('variation.delta')) ?></th><th class="text-end"><?= e(t('product.active')) ?></th><th></th></tr>
        </thead>
        <tbody data-options></tbody>
      </table>
    </div>
    <div class="small text-danger px-4 pt-2 d-none" data-g-error="options" role="alert"></div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3 border-top">
      <button type="button" class="btn btn-light btn-sm" data-add-option><i class="fa-solid fa-plus"></i><?= e(t('variation.add_option')) ?></button>
      <span class="small text-body-secondary"><?= e(t('variation.code_help')) ?> <span data-group-code></span></span>
    </div>
  </section>
</template>
<template id="optionTpl">
  <tr data-option>
    <td class="text-center"><span class="kp-handle" draggable="true" data-option-handle aria-label="<?= e(t('variation.drag_option')) ?>"><i class="fa-solid fa-grip-vertical"></i></span></td>
    <td>
      <input type="text" class="form-control form-control-sm" data-o="label" maxlength="100" aria-label="<?= e(t('variation.label')) ?>">
      <div class="invalid-feedback d-none" data-o-error="label"></div>
    </td>
    <td><span class="kp-code text-nowrap" data-code></span></td>
    <td class="text-end">
      <input type="text" class="form-control form-control-sm kp-input-narrow kp-num text-end ms-auto" inputmode="decimal" data-o="price_delta" aria-label="<?= e(t('variation.delta')) ?>">
      <div class="invalid-feedback d-none" data-o-error="price_delta"></div>
    </td>
    <td class="text-end"><div class="form-check form-switch d-inline-block mb-0"><input class="form-check-input" type="checkbox" role="switch" data-o="active" aria-label="<?= e(t('product.active')) ?>"></div></td>
    <td class="text-end"><button type="button" class="btn btn-light btn-sm kp-btn-icon" data-remove-option aria-label="<?= e(t('variation.remove_option')) ?>"><i class="fa-solid fa-xmark"></i></button></td>
  </tr>
</template>

<script type="application/json" id="pageText"><?= json_encode([
    'locked'      => t('variation.code_locked'),
    'newCode'     => t('variation.code_new'),
    'range'       => t('variation.range_value', ['min' => '{min}', 'max' => '{max}']),
    'removeGroup' => t('variation.remove_group_confirm', ['name' => '{name}']),
    'unsaved'     => t('variation.unsaved'),
    'noResults'   => t('variation.no_results'),
    'groupsCount' => t('product.groups', ['count' => '{count}']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="variationData"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php Partial::adminEnd(); View::foot(['js/common.js', 'js/variations.js']);
