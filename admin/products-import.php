<?php
// Import produk dari CSV (mockup admin/products-import). Empat langkah:
// templat -> muat naik -> Semak (pratonton, TIADA apa disimpan) -> Siap.
// Keputusan Sufi pusingan 3: barcode/SKU sedia ada dikemas kini (lalai; boleh
// langkau), kategori baharu dicipta automatik, stok untuk produk baharu sahaja.
require __DIR__ . '/boot.php';

$outlets = (new Outlet\ListOutletsJob(Auth::vendorId()))->handle();
if (Request::query('template') === '1') {
    // Templat CSV dengan dua baris contoh. Tiada data vendor dalam fail ini.
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="templat-produk.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, Product\ImportProductsCsvJob::COLUMNS, ',', '"', '');
    fputcsv($out, ['Gula Pasir Halus 1kg', 'Barang kering', '9556041600011', 'GUL-001', '2.85', '2.60', 'bungkus', 'tidak', '48', '20'], ',', '"', '');
    fputcsv($out, ['Sabun Basuh Serbuk 2kg', 'Kebersihan', '9555000111223', 'SBN-020', '16.90', '13.80', 'kotak', 'ya', '19', '8'], ',', '"', '');
    fclose($out);
    exit;
}

View::head(t('import.title'));
Partial::adminStart($user, $vendor, $outlet, 'products');
?>
      <nav aria-label="breadcrumb" class="mt-2">
        <ol class="breadcrumb small mb-2">
          <li class="breadcrumb-item"><a href="products.php"><?= e(t('admin.nav_products')) ?></a></li>
          <li class="breadcrumb-item active" aria-current="page"><?= e(t('import.button')) ?></li>
        </ol>
      </nav>
      <h1 class="h2 fw-bold mb-1"><?= e(t('import.title')) ?></h1>
      <p class="text-body-secondary mb-4"><?= e(t('import.intro')) ?></p>

      <div class="d-flex align-items-center gap-2 mb-4 kp-scroll-x" id="steps">
        <?php foreach (['import.step_template', 'import.step_upload', 'import.step_review', 'import.step_done'] as $i => $key): ?>
        <?php if ($i > 0): ?><span class="kp-step-line"></span><?php endif; ?>
        <div class="kp-step text-nowrap" data-step="<?= e($i + 1) ?>"><span class="kp-step-num"><?= e($i + 1) ?></span><?= e(t($key)) ?></div>
        <?php endforeach; ?>
      </div>

      <div class="alert alert-danger d-flex gap-2 align-items-start d-none" role="alert" id="pageError">
        <i class="fa-solid fa-circle-exclamation mt-1"></i><div data-alert-text></div>
      </div>

      <!-- Langkah 1–2: templat & muat naik -->
      <div class="row g-4" id="uploadStep">
        <div class="col-xl-8">
          <section class="kp-panel p-4">
            <h2 class="h5 fw-bold mb-3"><?= e(t('import.choose_file')) ?></h2>
            <div class="kp-dropzone p-4 text-center" id="dropzone">
              <span class="kp-thumb kp-thumb-sm mx-auto mb-3"><i class="fa-solid fa-file-csv"></i></span>
              <div class="mb-3"><?= e(t('import.drop_here')) ?></div>
              <label for="csvFile" class="btn btn-primary"><i class="fa-solid fa-upload"></i><?= e(t('import.choose_file')) ?></label>
              <input type="file" class="d-none" id="csvFile" accept=".csv,text/csv">
              <div class="small text-body-secondary mt-2"><?= e(t('import.file_help', ['max' => number_format(Product\ImportProductsCsvJob::MAX_ROWS)])) ?></div>
              <div class="small text-danger mt-2 d-none" data-error-for="file" role="alert"></div>
            </div>
          </section>
        </div>
        <div class="col-xl-4 d-flex flex-column gap-4">
          <section class="kp-panel p-4">
            <h2 class="h6 fw-bold mb-2"><?= e(t('import.columns')) ?></h2>
            <p class="small text-body-secondary kp-code"><?= e(implode(', ', Product\ImportProductsCsvJob::COLUMNS)) ?></p>
            <ul class="small text-body-secondary ps-3 mb-3">
              <li><?= e(t('import.rule_required')) ?></li>
              <li><?= e(t('import.rule_tax')) ?></li>
              <li><?= e(t('import.rule_stock')) ?></li>
              <li><?= e(t('import.rule_match')) ?></li>
            </ul>
            <a href="products-import.php?template=1" class="btn btn-light btn-sm" id="templateLink"><i class="fa-solid fa-download"></i><?= e(t('import.download_template')) ?></a>
          </section>
        </div>
      </div>

      <!-- Langkah 3: Semak -->
      <div class="d-none" id="reviewStep">
        <div class="row g-4">
          <div class="col-xl-8 d-flex flex-column gap-4">
            <section class="kp-panel p-3 px-lg-4 d-flex align-items-center gap-3">
              <span class="kp-thumb kp-thumb-sm"><i class="fa-solid fa-file-csv"></i></span>
              <div class="flex-grow-1">
                <div class="fw-semibold" id="fileName"></div>
                <div class="small text-body-secondary kp-num" id="fileMeta"></div>
              </div>
              <button type="button" class="btn btn-light btn-sm" id="changeFile"><i class="fa-solid fa-arrow-rotate-left"></i><?= e(t('import.change_file')) ?></button>
            </section>

            <section class="kp-panel kp-summary row g-0">
              <div class="col-md-4 p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('import.count_new')) ?></div><div class="kp-summary-figure text-success" id="countNew">0</div></div>
              <div class="col-md-4 p-3 px-lg-4"><div class="small text-body-secondary" id="countExistingLabel"><?= e(t('import.count_update')) ?></div><div class="kp-summary-figure" id="countUpdate">0</div></div>
              <div class="col-md-4 p-3 px-lg-4"><div class="small text-body-secondary"><?= e(t('import.count_errors')) ?></div><div class="kp-summary-figure text-danger" id="countErrors">0</div></div>
            </section>

            <section class="kp-panel d-none" id="updatesPanel">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-4 pb-3">
                <div>
                  <h2 class="h5 fw-bold mb-0" id="updatesTitle"></h2>
                  <div class="small text-body-secondary"><?= e(t('import.updates_help')) ?></div>
                </div>
                <button type="button" class="btn btn-light btn-sm d-none" id="showAllUpdates"><i class="fa-solid fa-list"></i><span></span></button>
              </div>
              <div class="table-responsive">
                <table class="table kp-table-clean align-middle mb-0">
                  <thead><tr><th><?= e(t('product.col_product')) ?></th><th><?= e(t('import.changes')) ?></th></tr></thead>
                  <tbody id="updatesRows"></tbody>
                </table>
              </div>
            </section>

            <section class="kp-panel d-none" id="errorsPanel">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-4 pb-3">
                <div>
                  <h2 class="h5 fw-bold mb-0" id="errorsTitle"></h2>
                  <div class="small text-body-secondary"><?= e(t('import.errors_help')) ?></div>
                </div>
                <button type="button" class="btn btn-light btn-sm" id="downloadErrors"><i class="fa-solid fa-download"></i><?= e(t('import.download_errors')) ?></button>
              </div>
              <div class="table-responsive">
                <table class="table kp-table-clean align-middle mb-0">
                  <thead><tr><th><?= e(t('import.line')) ?></th><th><?= e(t('product.name')) ?></th><th><?= e(t('import.problem')) ?></th></tr></thead>
                  <tbody id="errorsRows"></tbody>
                </table>
              </div>
              <div class="small text-body-secondary px-4 py-3 border-top d-none" id="errorsMore"></div>
            </section>
          </div>

          <div class="col-xl-4 d-flex flex-column gap-4">
            <section class="kp-panel p-4">
              <h2 class="h5 fw-bold mb-3"><?= e(t('import.if_exists')) ?></h2>
              <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="dup" id="dupUpdate" value="update" checked>
                <label class="form-check-label" for="dupUpdate"><?= e(t('import.dup_update')) ?> <span class="kp-tag kp-tag-paid"><?= e(t('import.default')) ?></span><div class="small text-body-secondary"><?= e(t('import.dup_update_help')) ?></div></label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="dup" id="dupSkip" value="skip">
                <label class="form-check-label" for="dupSkip"><?= e(t('import.dup_skip')) ?></label>
              </div>
            </section>

            <section class="kp-panel p-4">
              <h2 class="h5 fw-bold mb-3"><?= e(t('import.opening_stock')) ?></h2>
              <label for="stockOutlet" class="form-label"><?= e(t('import.stock_outlet')) ?></label>
              <select class="form-select mb-2" id="stockOutlet">
                <?php foreach ($outlets as $o): ?>
                <option value="<?= e($o['id']) ?>"<?= $o['id'] === $outlet['id'] ? ' selected' : '' ?>><?= e($o['name'] . ($o['address'] ? ', ' . $o['address'] : '')) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="form-text"><?= e(t('import.stock_help')) ?></div>
            </section>

            <section class="kp-panel p-4 border-warning-subtle d-none" id="newCatsPanel">
              <h2 class="h6 fw-bold mb-2"><i class="fa-solid fa-circle-info me-1 text-warning"></i><?= e(t('import.new_categories')) ?></h2>
              <p class="small text-body-secondary mb-2"><?= e(t('import.new_categories_help')) ?></p>
              <div class="d-flex flex-wrap gap-2" id="newCats"></div>
            </section>
          </div>
        </div>

        <div class="sticky-bottom bg-white border-top d-flex flex-wrap gap-2 justify-content-end align-items-center py-3 px-3 mt-4 rounded-top-4">
          <span class="small text-body-secondary me-auto" id="leftOut"></span>
          <a href="products.php" class="btn btn-light"><?= e(t('common.cancel')) ?></a>
          <button type="button" class="btn btn-primary" id="importBtn"><i class="fa-solid fa-file-import"></i><span></span></button>
        </div>
      </div>

      <!-- Langkah 4: Siap -->
      <section class="kp-panel p-5 text-center d-none" id="doneStep">
        <span class="kp-role-swatch kp-sw-mint mx-auto mb-4"><i class="fa-solid fa-check"></i></span>
        <h2 class="h3 fw-bold mb-2"><?= e(t('import.done_title')) ?></h2>
        <p class="text-body-secondary mb-4" id="doneText"></p>
        <div class="d-flex justify-content-center gap-2">
          <a href="products.php" class="btn btn-primary"><i class="fa-solid fa-box"></i><?= e(t('import.go_products')) ?></a>
          <a href="products-import.php" class="btn btn-light"><?= e(t('import.another')) ?></a>
        </div>
      </section>

<script type="application/json" id="pageText"><?= json_encode([
    'meta'         => t('import.file_meta', ['rows' => '{rows}', 'size' => '{size}']),
    'updatesTitle' => t('import.updates_title', ['count' => '{count}']),
    'skipTitle'    => t('import.skip_title', ['count' => '{count}']),
    'showAll'      => t('import.show_all', ['count' => '{count}']),
    'errorsTitle'  => t('import.errors_title', ['count' => '{count}']),
    'errorsMore'   => t('import.errors_more', ['count' => '{count}']),
    'leftOut'      => t('import.left_out', ['count' => '{count}']),
    'importN'      => t('import.import_n', ['count' => '{count}']),
    'nothing'      => t('import.nothing'),
    'done'         => t('import.done_text', ['created' => '{created}', 'updated' => '{updated}', 'categories' => '{categories}']),
    'countUpdate'  => t('import.count_update'),
    'countSkip'    => t('import.count_skip'),
    'unchanged'    => t('import.unchanged', ['count' => '{count}']),
    'fieldName'    => t('import.field_name'),
    'fieldPrice'   => t('import.field_price'),
    'fieldCost'    => t('import.field_cost'),
    'errorsCsv'    => t('import.errors_csv_header'),
    'empty'        => t('import.empty_value'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php Partial::adminEnd(); View::foot(['js/common.js', 'js/products-import.js']);
