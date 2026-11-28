-- 009 Admin katalog (Fasa 6). Tiada jadual baharu (39 jadual kekal).

-- Import CSV merekod stok awal produk baharu sebagai pergerakan jenis 'import'
-- (mockup products-import: "Direkod sebagai pergerakan stok jenis import"),
-- supaya laporan stok Fasa 11 boleh membezakannya dari jualan & pelarasan.
ALTER TABLE stock_movements
  MODIFY COLUMN type ENUM('sale','refund','void','restock','adjustment','import') NOT NULL;
