-- 008 Resit termal (Fasa 5). Tiada jadual baharu; dua lajur gambaran.

-- Tandaan SALINAN ialah keperluan audit: pelayan mengira setiap cetakan
-- print/receipt.php. Cetakan pertama = asal, seterusnya = SALINAN.
ALTER TABLE transactions
  ADD COLUMN print_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER voided_by,
  ADD COLUMN printed_at  DATETIME NULL AFTER print_count;

-- Tanda * barang bercukai pada resit: salinan gambaran products.is_tax_exempt
-- semasa jualan, supaya resit lama kekal betul walaupun produk diubah kemudian.
ALTER TABLE transaction_items
  ADD COLUMN is_tax_exempt TINYINT(1) NOT NULL DEFAULT 0 AFTER variant_label;
