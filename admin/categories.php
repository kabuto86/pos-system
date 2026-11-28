<?php
// Kategori (mockup admin/categories). Susunan = susunan tab di skrin juruwang.
// Hanya kategori kosong boleh dipadam. Kategori tidak aktif disorok dari
// juruwang dan produknya tidak boleh dijual sehingga diaktifkan semula.
require __DIR__ . '/boot.php';

$categories = (new Product\ListCategoriesJob(Auth::vendorId()))->handle();

View::head(t('admin.nav_categories'));
Partial::adminStart($user, $vendor, $outlet, 'categories');
?>
      <div class="d-flex flex-wrap align-items-end gap-3 mt-2 mb-4">
        <div class="me-auto">
          <h1 class="h2 fw-bold mb-1"><?= e(t('admin.nav_categories')) ?></h1>
          <p class="text-body-secondary mb-0"><?= e(t('category.intro')) ?></p>
        </div>
      </div>

      <div class="alert alert-danger d-flex gap-2 align-items-start d-none" role="alert" id="pageError">
        <i class="fa-solid fa-circle-exclamation mt-1"></i><div data-alert-text></div>
      </div>

      <div class="row g-4">
        <div class="col-xl-8">
          <section class="kp-panel">
            <div class="table-responsive">
              <table class="table kp-table-clean table-hover align-middle mb-0">
                <thead>
                  <tr>
                    <th class="text-center"><?= e(t('category.sort')) ?></th>
                    <th><?= e(t('category.name')) ?></th>
                    <th class="text-end"><?= e(t('admin.nav_products')) ?></th>
                    <th class="text-end"><?= e(t('product.active')) ?></th>
                    <th></th>
                  </tr>
                </thead>
                <tbody class="kp-num" id="categoryRows">
                  <?php if (!$categories): ?>
                  <tr><td colspan="5" class="text-center text-body-secondary py-5"><?= e(t('category.none')) ?></td></tr>
                  <?php endif; ?>
                  <?php foreach ($categories as $c): ?>
                  <tr data-category="<?= e($c['id']) ?>" data-name="<?= e($c['name']) ?>" data-count="<?= e($c['product_count']) ?>" data-active="<?= $c['is_active'] ? '1' : '0' ?>"<?= $c['is_active'] ? '' : ' class="kp-txn-void"' ?>>
                    <td class="text-center">
                      <span class="kp-handle" draggable="true" data-handle role="button" tabindex="0" aria-label="<?= e(t('category.drag', ['name' => $c['name']])) ?>"><i class="fa-solid fa-grip-vertical"></i></span>
                      <span class="visually-hidden-focusable">
                        <button type="button" class="btn btn-light btn-sm" data-move="-1" aria-label="<?= e(t('category.move_up', ['name' => $c['name']])) ?>"><i class="fa-solid fa-arrow-up"></i></button>
                        <button type="button" class="btn btn-light btn-sm" data-move="1" aria-label="<?= e(t('category.move_down', ['name' => $c['name']])) ?>"><i class="fa-solid fa-arrow-down"></i></button>
                      </span>
                    </td>
                    <td class="fw-semibold"><span data-label><?= e($c['name']) ?></span></td>
                    <td class="text-end"><?= e(number_format($c['product_count'])) ?></td>
                    <td class="text-end"><div class="form-check form-switch d-inline-block mb-0"><input class="form-check-input" type="checkbox" role="switch" data-toggle<?= $c['is_active'] ? ' checked' : '' ?> aria-label="<?= e(t('category.active_for', ['name' => $c['name']])) ?>"></div></td>
                    <td class="text-end"><button type="button" class="btn btn-light btn-sm kp-btn-icon" data-edit aria-label="<?= e(t('category.edit_for', ['name' => $c['name']])) ?>"><i class="fa-solid fa-pen"></i></button></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="small text-body-secondary px-4 py-3 border-top"><?= e(t('category.inactive_help')) ?></div>
          </section>
        </div>

        <div class="col-xl-4 d-flex flex-column gap-4">
          <section class="kp-panel p-4 d-none" id="editPanel">
            <h2 class="h5 fw-bold mb-3"><?= e(t('category.edit')) ?></h2>
            <form id="editForm" novalidate>
              <label for="catName" class="form-label"><?= e(t('category.name')) ?></label>
              <input type="text" class="form-control mb-1" id="catName" data-field="name" maxlength="100">
              <div class="invalid-feedback d-none" data-error-for="name"></div>
              <div class="form-check form-switch mt-3 mb-4">
                <input class="form-check-input" type="checkbox" role="switch" id="catActive">
                <label class="form-check-label ms-2" for="catActive"><?= e(t('product.active')) ?></label>
              </div>
              <div class="d-flex gap-2">
                <button type="button" class="btn btn-light text-danger me-auto" id="deleteBtn"><i class="fa-regular fa-trash-can"></i><?= e(t('category.delete')) ?></button>
                <button type="button" class="btn btn-light" id="cancelEdit"><?= e(t('common.cancel')) ?></button>
                <button type="submit" class="btn btn-primary"><?= e(t('category.save')) ?></button>
              </div>
              <div class="form-text" id="deleteHelp"></div>
            </form>
          </section>

          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('category.new')) ?></h2>
            <form class="d-flex gap-2 align-items-start" id="newForm" novalidate>
              <div class="flex-grow-1">
                <input type="text" class="form-control" id="newName" data-field="name" maxlength="100" placeholder="<?= e(t('category.new_placeholder')) ?>" aria-label="<?= e(t('category.new_name')) ?>">
                <div class="invalid-feedback d-none" data-error-for="name"></div>
              </div>
              <button type="submit" class="btn btn-primary text-nowrap"><i class="fa-solid fa-plus"></i><?= e(t('category.add')) ?></button>
            </form>
          </section>
        </div>
      </div>

<script type="application/json" id="pageText"><?= json_encode([
    'deleteBlocked' => t('category.delete_blocked', ['count' => '{count}']),
    'deleteEmpty'   => t('category.delete_help'),
    'deleteConfirm' => t('category.delete_confirm', ['name' => '{name}']),
    'editing'       => t('category.editing'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php Partial::adminEnd(); View::foot(['js/common.js', 'js/categories.js']);
