<?php
// Tambah / sunting produk (mockup admin/product-edit). ?id= produk vendor lain
// atau tidak wujud -> 404 dengan halaman "Produk tidak dijumpai" yang SAMA
// (mockup admin/product-missing), tanpa membezakan sebabnya.
require __DIR__ . '/boot.php';

$id = Request::int('id');
$product = null;
if ($id > 0) {
    try {
        $product = (new Product\GetProductJob(Auth::vendorId()))->handle($id);
    } catch (JobException) {
        http_response_code(404);
        View::head(t('product.missing_title'));
        Partial::adminStart($user, $vendor, $outlet, 'products');
        Partial::productMissing($vendor);
        Partial::adminEnd();
        View::foot();
        exit;
    }
}
$isNew = $product === null;
$categories = (new Product\ListCategoriesJob(Auth::vendorId()))->handle();
$units = (new Product\GetProductJob(Auth::vendorId()))->units();
if ($isNew) {
    $outlets = array_map(fn (array $o): array => [
        'outlet_id' => $o['id'], 'name' => $o['name'], 'address' => $o['address'],
        'price_override' => null, 'stock' => '0.00', 'min_stock' => '0.00', 'is_available' => true,
    ], (new Outlet\ListOutletsJob(Auth::vendorId()))->handle());
} else {
    $outlets = $product['outlets'];
}
$v = fn (string $k, $default = '') => $product[$k] ?? $default;
$title = $isNew ? t('product.add') : $product['name'];

View::head($title);
Partial::adminStart($user, $vendor, $outlet, 'products');
?>
      <nav aria-label="breadcrumb" class="mt-2">
        <ol class="breadcrumb small mb-2">
          <li class="breadcrumb-item"><a href="products.php"><?= e(t('admin.nav_products')) ?></a></li>
          <li class="breadcrumb-item active" aria-current="page"><?= e($title) ?></li>
        </ol>
      </nav>
      <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
        <div class="me-auto">
          <h1 class="h2 fw-bold mb-1" id="pageTitle"><?= e($title) ?></h1>
          <?php if (!$isNew && $product['last_change']): ?>
          <p class="text-body-secondary mb-0"><?= e(t('product.updated_by', [
              'date' => date('j/n/Y, H:i', strtotime($product['last_change']['created_at'])),
              'name' => $product['last_change']['full_name'] ?? '-',
          ])) ?></p>
          <?php elseif ($isNew): ?>
          <p class="text-body-secondary mb-0"><?= e(t('product.new_intro')) ?></p>
          <?php endif; ?>
        </div>
      </div>

      <?php if (Request::query('saved') === '1'): ?>
      <div class="alert alert-success d-flex gap-2 align-items-start" role="status" id="savedAlert">
        <i class="fa-solid fa-circle-check mt-1"></i><div><?= e(t('product.saved')) ?></div>
      </div>
      <?php endif; ?>
      <div class="alert alert-danger d-flex gap-2 align-items-start d-none" role="alert" id="formError">
        <i class="fa-solid fa-circle-exclamation mt-1"></i>
        <div><strong><?= e(t('product.not_saved_title')) ?></strong> <span data-alert-text></span></div>
      </div>

      <form id="productForm" novalidate data-id="<?= e($isNew ? '' : $product['id']) ?>">
      <div class="row g-4">
        <div class="col-xl-8 d-flex flex-column gap-4">

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('product.basic')) ?></h2>
            <div class="row g-3">
              <div class="col-md-8">
                <label for="pName" class="form-label"><?= e(t('product.name')) ?></label>
                <input type="text" class="form-control" id="pName" name="name" data-field="name" maxlength="150" value="<?= e($v('name')) ?>" required>
                <div class="invalid-feedback d-none" data-error-for="name"></div>
              </div>
              <div class="col-md-4">
                <label for="pIcon" class="form-label"><?= e(t('product.icon')) ?></label>
                <input type="text" class="form-control" id="pIcon" name="icon" data-field="icon" maxlength="8" value="<?= e($v('icon')) ?>" placeholder="<?= e(t('product.icon_placeholder')) ?>">
                <div class="invalid-feedback d-none" data-error-for="icon"></div>
                <div class="form-text"><?= e(t('product.icon_help')) ?></div>
              </div>
              <div class="col-md-6">
                <label for="pCat" class="form-label"><?= e(t('product.category')) ?></label>
                <select class="form-select" id="pCat" name="category_id" data-field="category_id">
                  <option value=""><?= e(t('product.no_category')) ?></option>
                  <?php foreach ($categories as $c): ?>
                  <option value="<?= e($c['id']) ?>"<?= $v('category_id') === $c['id'] ? ' selected' : '' ?>><?= e($c['name'] . ($c['is_active'] ? '' : ' (' . t('product.inactive') . ')')) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="invalid-feedback d-none" data-error-for="category_id"></div>
              </div>
              <div class="col-md-6">
                <label for="pUnit" class="form-label"><?= e(t('product.unit')) ?></label>
                <input type="text" class="form-control" id="pUnit" name="unit" data-field="unit" maxlength="20" list="unitList" value="<?= e($v('unit', 'pcs')) ?>">
                <datalist id="unitList"><?php foreach ($units as $u): ?><option value="<?= e($u) ?>"></option><?php endforeach; ?></datalist>
                <div class="invalid-feedback d-none" data-error-for="unit"></div>
              </div>
            </div>
          </section>

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-1"><?= e(t('product.codes')) ?></h2>
            <p class="small text-body-secondary mb-3"><?= e(t('product.codes_help')) ?></p>
            <div class="row g-3">
              <div class="col-md-7">
                <label for="pBarcode" class="form-label"><?= e(t('product.barcode')) ?></label>
                <div class="input-group has-validation kp-input-group">
                  <span class="input-group-text bg-white"><i class="fa-solid fa-barcode"></i></span>
                  <input type="text" class="form-control kp-num" id="pBarcode" name="barcode" data-field="barcode" maxlength="64" value="<?= e($v('barcode')) ?>" autocomplete="off">
                  <div class="invalid-feedback d-none" data-error-for="barcode"></div>
                </div>
              </div>
              <div class="col-md-5">
                <label for="pSku" class="form-label"><?= e(t('product.sku')) ?></label>
                <input type="text" class="form-control kp-num" id="pSku" name="sku" data-field="sku" maxlength="64" value="<?= e($v('sku')) ?>" autocomplete="off">
                <div class="invalid-feedback d-none" data-error-for="sku"></div>
              </div>
            </div>
          </section>

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('product.price_tax')) ?></h2>
            <div class="row g-3 align-items-end">
              <div class="col-md-4">
                <label for="pPrice" class="form-label"><?= e(t('product.price')) ?></label>
                <input type="text" class="form-control kp-num" id="pPrice" name="price" data-field="price" inputmode="decimal" value="<?= e($v('price')) ?>" required>
                <div class="invalid-feedback d-none" data-error-for="price"></div>
              </div>
              <div class="col-md-4">
                <label for="pCost" class="form-label"><?= e(t('product.cost')) ?></label>
                <input type="text" class="form-control kp-num" id="pCost" name="cost_price" data-field="cost_price" inputmode="decimal" value="<?= e($v('cost_price')) ?>">
                <div class="invalid-feedback d-none" data-error-for="cost_price"></div>
              </div>
              <div class="col-md-4">
                <div class="kp-change px-3 py-2">
                  <div class="small"><?= e(t('product.profit_unit')) ?></div>
                  <div class="fw-bold kp-num" id="profit">—</div>
                </div>
              </div>
              <div class="col-12">
                <div class="form-check form-switch">
                  <input class="form-check-input" type="checkbox" role="switch" id="pTaxExempt" name="is_tax_exempt"<?= $v('is_tax_exempt', false) ? ' checked' : '' ?>>
                  <label class="form-check-label ms-2" for="pTaxExempt"><?= e(t('product.tax_exempt')) ?></label>
                </div>
                <div class="form-text"><?= e(t('product.tax_exempt_help')) ?></div>
              </div>
            </div>
          </section>

          <section class="kp-panel">
            <div class="p-4 pb-2">
              <h2 class="h5 fw-bold mb-1"><?= e(t('product.per_outlet')) ?></h2>
              <p class="small text-body-secondary mb-0"><?= e(t('product.per_outlet_help')) ?></p>
            </div>
            <div class="table-responsive">
              <table class="table kp-table-clean align-middle mb-0">
                <thead>
                  <tr>
                    <th><?= e(t('outlet.outlet')) ?></th>
                    <th><?= e(t('product.price_override')) ?></th>
                    <th><?= e($isNew ? t('product.opening_stock') : t('product.stock')) ?></th>
                    <th><?= e(t('product.min_stock')) ?></th>
                    <th class="text-end"><?= e(t('product.sold_here')) ?></th>
                  </tr>
                </thead>
                <tbody class="kp-num">
                  <?php foreach ($outlets as $o): $oid = $o['outlet_id']; $low = (float) $o['stock'] <= 0 || ((float) $o['min_stock'] > 0 && (float) $o['stock'] <= (float) $o['min_stock']); ?>
                  <tr data-outlet="<?= e($oid) ?>">
                    <td class="fw-semibold"><?= e($o['name']) ?><?php if ($o['address']): ?><div class="small text-body-secondary fw-normal"><?= e($o['address']) ?></div><?php endif; ?></td>
                    <td>
                      <input type="text" class="form-control form-control-sm kp-input-narrow" inputmode="decimal" data-outlet-field="price_override" data-field="outlets.<?= e($oid) ?>.price_override" value="<?= e($o['price_override'] ?? '') ?>" placeholder="<?= e($v('price')) ?>" aria-label="<?= e(t('product.price_override_for', ['outlet' => $o['name']])) ?>">
                      <div class="invalid-feedback d-none" data-error-for="outlets.<?= e($oid) ?>.price_override"></div>
                    </td>
                    <td>
                      <?php if ($isNew): ?>
                      <input type="text" class="form-control form-control-sm kp-input-narrow" inputmode="decimal" data-outlet-field="stock" data-field="outlets.<?= e($oid) ?>.stock" value="" placeholder="0" aria-label="<?= e(t('product.opening_stock_for', ['outlet' => $o['name']])) ?>">
                      <div class="invalid-feedback d-none" data-error-for="outlets.<?= e($oid) ?>.stock"></div>
                      <?php else: ?>
                      <span class="kp-tag <?= $low ? ((float) $o['stock'] <= 0 ? 'kp-tag-void' : 'kp-tag-low') : 'kp-tag-paid' ?>" data-stock><?= e(qty($o['stock']) . ' ' . $v('unit')) ?></span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <input type="text" class="form-control form-control-sm kp-input-narrow" inputmode="decimal" data-outlet-field="min_stock" data-field="outlets.<?= e($oid) ?>.min_stock" value="<?= e(qty($o['min_stock'])) ?>" aria-label="<?= e(t('product.min_stock_for', ['outlet' => $o['name']])) ?>">
                      <div class="invalid-feedback d-none" data-error-for="outlets.<?= e($oid) ?>.min_stock"></div>
                    </td>
                    <td class="text-end"><div class="form-check form-switch d-inline-block mb-0"><input class="form-check-input" type="checkbox" role="switch" data-outlet-field="is_available"<?= $o['is_available'] ? ' checked' : '' ?> aria-label="<?= e(t('product.sold_at', ['outlet' => $o['name']])) ?>"></div></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="small text-body-secondary px-4 py-3 border-top"><?= e($isNew ? t('product.opening_stock_help') : t('product.stock_help')) ?></div>
          </section>
        </div>

        <div class="col-xl-4 d-flex flex-column gap-4">
          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('product.image')) ?></h2>
            <div class="kp-dropzone p-3 text-center" id="dropzone">
              <div class="kp-dropzone-preview mb-3" id="imagePreview" data-default="<?= e(Product\ProductImage::defaultUrl()) ?>">
                <?php if (!$isNew && $product['image_url']): ?><img src="<?= e($product['image_url']) ?>" alt=""><?php elseif ($v('icon')): ?><span><?= e($v('icon')) ?></span><?php else: ?><img src="<?= e(Product\ProductImage::defaultUrl()) ?>" alt=""><?php endif; ?>
              </div>
              <label for="pImage" class="btn btn-light btn-sm"><i class="fa-solid fa-upload"></i><?= e(t('product.choose_image')) ?></label>
              <input type="file" class="d-none" id="pImage" accept="image/jpeg,image/png,image/webp" data-field="image">
              <button type="button" class="btn btn-light btn-sm text-danger<?= !$isNew && $product['image_url'] ? '' : ' d-none' ?>" id="removeImage"><i class="fa-regular fa-trash-can"></i><?= e(t('product.remove_image')) ?></button>
              <div class="small text-body-secondary mt-2"><?= e(t('product.image_help')) ?></div>
              <div class="small text-danger mt-2 d-none" data-error-for="image" role="alert"></div>
              <?php if ($isNew): ?><div class="small text-body-secondary mt-1 d-none" id="imagePending"><?= e(t('product.image_after_save')) ?></div><?php endif; ?>
            </div>
            <ol class="small text-body-secondary mt-3 mb-0 ps-3">
              <li><?= e(t('product.fallback_1')) ?></li>
              <li><?= e(t('product.fallback_2')) ?></li>
              <li><?= e(t('product.fallback_3')) ?></li>
            </ol>
          </section>

          <section class="kp-panel p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h2 class="h5 fw-bold mb-0"><?= e(t('admin.nav_variations')) ?></h2>
              <?php if (!$isNew && $product['group_count']): ?>
              <span class="kp-tag kp-tag-paid"><?= e(t('product.groups', ['count' => $product['group_count']])) ?></span>
              <?php else: ?>
              <span class="kp-tag kp-tag-off"><?= e(t('product.none_short')) ?></span>
              <?php endif; ?>
            </div>
            <p class="small text-body-secondary"><?= e(t('product.variations_help')) ?></p>
            <?php if ($isNew): ?>
            <p class="small text-body-secondary mb-0"><?= e(t('product.variations_after_save')) ?></p>
            <?php else: ?>
            <a href="variations.php?product=<?= e($product['id']) ?>" class="btn btn-light btn-sm"><i class="fa-solid fa-sliders"></i><?= e(t('product.manage_variations')) ?></a>
            <?php endif; ?>
          </section>

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('product.col_status')) ?></h2>
            <div class="form-check form-switch mb-1">
              <input class="form-check-input" type="checkbox" role="switch" id="pActive" name="is_active"<?= $isNew || $product['is_active'] ? ' checked' : '' ?>>
              <label class="form-check-label ms-2" for="pActive"><?= e(t('product.active')) ?></label>
            </div>
            <div class="form-text"><?= e(t('product.active_help')) ?></div>
          </section>
        </div>
      </div>

      <div class="sticky-bottom bg-white border-top d-flex flex-wrap gap-2 justify-content-end py-3 px-3 mt-4 rounded-top-4">
        <?php if (!$isNew && $product['is_active']): ?>
        <button type="button" class="btn btn-light text-danger me-auto" id="archiveBtn" data-confirm="<?= e(t('product.archive_confirm', ['name' => $product['name']])) ?>"><i class="fa-regular fa-trash-can"></i><?= e(t('product.archive')) ?></button>
        <?php endif; ?>
        <a href="products.php" class="btn btn-light"><?= e(t('common.cancel')) ?></a>
        <button type="submit" class="btn btn-primary" id="saveBtn"><i class="fa-solid fa-check"></i><?= e(t('product.save')) ?></button>
      </div>
      </form>

<script type="application/json" id="pageText"><?= json_encode([
    'notSaved' => t('product.not_saved', ['count' => '{count}']),
    'profit'   => t('product.profit_value', ['amount' => '{amount}', 'percent' => '{percent}']),
    'tooLarge' => t('upload.too_large', ['max' => '2MB']),
    'badType'  => t('upload.bad_type'),
    'pending'  => t('product.image_after_save'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php Partial::adminEnd(); View::foot(['js/common.js', 'js/product-edit.js']);
