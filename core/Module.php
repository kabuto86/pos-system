<?php
// Modul per pelan (PELAN.md 9.4).
//
//   Module::enabled($vendorId, 'waiter_app')  -> bool
//   Module::require($vendorId, 'waiter_app')  -> 403 JSON jika tiada
//
// Satu pertanyaan subscriptions -> plan_modules, di-cache untuk SATU permintaan
// sahaja (bukan dalam sesi) supaya perubahan pelan berkuat kuasa serta-merta.
// Menyorok menu bukan kawalan keselamatan: setiap endpoint modul mesti memanggil require().

class Module
{
    private static array $cache = []; // [vendor_id => [kod => true]]

    public static function enabled(int $vendorId, string $code): bool
    {
        if (!isset(self::$cache[$vendorId])) {
            // Langganan terkini vendor sahaja; modul teras sentiasa ada.
            $stmt = Database::connection()->prepare(
                "SELECT pm.module_code
                   FROM plan_modules pm
                   JOIN subscriptions s ON s.plan_id = pm.plan_id
                  WHERE s.vendor_id = ?
                    AND s.id = (SELECT MAX(id) FROM subscriptions WHERE vendor_id = ?)
                 UNION
                 SELECT code FROM modules WHERE is_core = 1"
            );
            $stmt->execute([$vendorId, $vendorId]);
            self::$cache[$vendorId] = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
        }
        return isset(self::$cache[$vendorId][$code]);
    }

    public static function require(int $vendorId, string $code): void
    {
        if (!self::enabled($vendorId, $code)) {
            Response::error(t('error.module_unavailable'), 403);
        }
    }

    // Untuk ujian sahaja.
    public static function reset(): void
    {
        self::$cache = [];
    }
}
