<?php
// Tetapan berkesan untuk satu kedai: lalai vendor (outlet_id NULL) ditindih
// oleh baris kedai itu (PELAN.md 6.F). Fasa 13 menambah SaveSettingsJob.

namespace Setting;

use Database;

class GetSettingsJob
{
    public function __construct(private int $vendorId) {}

    // $keys kosong = semua kunci.
    public function handle(?int $outletId, array $keys = []): array
    {
        $sql = 'SELECT setting_key, setting_value FROM settings
                 WHERE vendor_id = ? AND (outlet_id IS NULL OR outlet_id = ?)';
        $args = [$this->vendorId, $outletId];
        if ($keys) {
            $sql .= ' AND setting_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ')';
            array_push($args, ...$keys);
        }
        // Lalai vendor dahulu, kemudian tindihan kedai menulis atasnya
        $sql .= ' ORDER BY outlet_id IS NOT NULL';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($args);
        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }
}
