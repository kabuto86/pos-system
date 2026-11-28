<?php
// Gambar produk (PELAN.md 11). Produk disahkan milik vendor SEBELUM fail
// disimpan, supaya muat naik ke id vendor lain tidak meninggalkan fail.
// $file null = buang gambar (rantai jatuh balik: emoji, kemudian gambar lalai).

namespace Product;

use Database;
use JobException;
use PDO;
use Uploader;

class UploadProductImageJob
{
    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(int $productId, ?array $file): array
    {
        $stmt = Database::connection()->prepare('SELECT id, image_path FROM products WHERE id = ? AND vendor_id = ?');
        $stmt->execute([$productId, $this->vendorId]);
        $product = $stmt->fetch();
        if (!$product) {
            throw JobException::notFound();
        }

        $path = $file === null ? null : Uploader::productImage($this->vendorId, $file);
        try {
            Database::transaction(function (PDO $db) use ($productId, $path): void {
                $db->prepare('UPDATE products SET image_path = ?, updated_at = NOW() WHERE id = ? AND vendor_id = ?')
                   ->execute([$path, $productId, $this->vendorId]);
                $db->prepare(
                    "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id)
                     VALUES (?, ?, ?, 'product', ?)"
                )->execute([$this->vendorId, $this->userId ?: null, $path === null ? 'product.image_remove' : 'product.image_upload', $productId]);
            });
        } catch (\Throwable $e) {
            Uploader::deleteProductImage($this->vendorId, $path);
            throw $e;
        }
        Uploader::deleteProductImage($this->vendorId, $product['image_path']);

        return ['id' => $productId, 'image_url' => ProductImage::url($this->vendorId, $path, '..')];
    }
}
