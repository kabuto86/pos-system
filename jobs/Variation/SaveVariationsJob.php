<?php
// Simpan SEMUA kumpulan & pilihan satu produk sekali gus (editor admin/variations).
//
//   groups: [{ id?, name, type: single|multi, required, options: [{ id?, label, price_delta, active }] }]
//
// - Susunan tatasusunan = sort_order
// - Id sedia ada mesti milik produk INI (dan vendor ini); id lain -> 422 tanpa perubahan
// - Kumpulan / pilihan yang tiada dalam muatan dipadam (jualan lama kekal: resit
//   menyimpan salinan label dalam transaction_items.variant_label)
// - Kod baharu dijana dari label; kod sedia ada TIDAK berubah walaupun label diubah
// - Beza harga NEGATIF dibenarkan (keputusan Sufi, cth. Gred B -0.30)

namespace Variation;

use Database;
use JobException;
use PDO;
use Validator;

class SaveVariationsJob
{
    private const MAX_GROUPS = 20;
    private const MAX_OPTIONS = 50;

    public function __construct(private int $vendorId, private int $userId) {}

    public function handle(int $productId, mixed $groups): array
    {
        $groups = is_array($groups) ? array_values($groups) : null;
        if ($groups === null || count($groups) > self::MAX_GROUPS) {
            throw new JobException(t('variation.invalid_payload'), 422);
        }

        Database::transaction(function (PDO $db) use ($productId, $groups): void {
            $stmt = $db->prepare('SELECT id, name FROM products WHERE id = ? AND vendor_id = ? FOR UPDATE');
            $stmt->execute([$productId, $this->vendorId]);
            $product = $stmt->fetch();
            if (!$product) {
                throw JobException::notFound();
            }

            [$existingGroups, $existingOptions] = $this->existing($db, $productId);
            $clean = $this->validate($groups, $existingGroups, $existingOptions);

            // Padam yang dibuang dahulu (kod boleh digunakan semula oleh pilihan baharu)
            $keepGroups = array_filter(array_column($clean, 'id'));
            $keepOptions = [];
            foreach ($clean as $g) {
                foreach ($g['options'] as $o) {
                    if ($o['id']) {
                        $keepOptions[] = $o['id'];
                    }
                }
            }
            foreach (array_keys($existingOptions) as $oid) {
                if (!in_array($oid, $keepOptions, true)) {
                    $db->prepare('DELETE FROM variation_options WHERE id = ? AND vendor_id = ?')->execute([$oid, $this->vendorId]);
                    unset($existingOptions[$oid]);
                }
            }
            foreach (array_keys($existingGroups) as $gid) {
                if (!in_array($gid, $keepGroups, true)) {
                    $db->prepare('DELETE FROM variation_groups WHERE id = ? AND vendor_id = ?')->execute([$gid, $this->vendorId]);
                    unset($existingGroups[$gid]);
                }
            }

            $groupCodes = array_values($existingGroups);
            foreach ($clean as $gi => $g) {
                if ($g['id']) {
                    $gid = $g['id'];
                    $db->prepare(
                        'UPDATE variation_groups SET name = ?, type = ?, is_required = ?, sort_order = ?
                          WHERE id = ? AND vendor_id = ? AND product_id = ?'
                    )->execute([$g['name'], $g['type'], $g['required'], $gi + 1, $gid, $this->vendorId, $productId]);
                } else {
                    $code = VariationCode::fromLabel($g['name'], $groupCodes, 'kumpulan');
                    $groupCodes[] = $code;
                    $db->prepare(
                        'INSERT INTO variation_groups (vendor_id, product_id, code, name, type, is_required, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$this->vendorId, $productId, $code, $g['name'], $g['type'], $g['required'], $gi + 1]);
                    $gid = (int) $db->lastInsertId();
                }

                $optionCodes = [];
                foreach ($existingOptions as $o) {
                    if ($o['group_id'] === $gid) {
                        $optionCodes[] = $o['code'];
                    }
                }
                foreach ($g['options'] as $oi => $o) {
                    if ($o['id']) {
                        $db->prepare(
                            'UPDATE variation_options SET label = ?, price_delta = ?, is_active = ?, sort_order = ?
                              WHERE id = ? AND vendor_id = ? AND group_id = ?'
                        )->execute([$o['label'], $o['price_delta'], $o['active'], $oi + 1, $o['id'], $this->vendorId, $gid]);
                    } else {
                        $code = VariationCode::fromLabel($o['label'], $optionCodes, 'pilihan');
                        $optionCodes[] = $code;
                        $db->prepare(
                            'INSERT INTO variation_options (vendor_id, group_id, code, label, price_delta, sort_order, is_active)
                             VALUES (?, ?, ?, ?, ?, ?, ?)'
                        )->execute([$this->vendorId, $gid, $code, $o['label'], $o['price_delta'], $oi + 1, $o['active']]);
                    }
                }
            }

            $db->prepare('UPDATE products SET updated_at = NOW() WHERE id = ? AND vendor_id = ?')->execute([$productId, $this->vendorId]);
            $db->prepare(
                "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
                 VALUES (?, ?, 'product.variations', 'product', ?, ?)"
            )->execute([$this->vendorId, $this->userId ?: null, $productId, json_encode(['groups' => count($clean)])]);
        });

        return (new GetVariationsJob($this->vendorId))->handle($productId);
    }

    // [group_id => code], [option_id => ['group_id', 'code']] — produk & vendor ini sahaja.
    private function existing(PDO $db, int $productId): array
    {
        $stmt = $db->prepare('SELECT id, code FROM variation_groups WHERE vendor_id = ? AND product_id = ? FOR UPDATE');
        $stmt->execute([$this->vendorId, $productId]);
        $groups = [];
        foreach ($stmt->fetchAll() as $g) {
            $groups[(int) $g['id']] = $g['code'];
        }
        $options = [];
        if ($groups) {
            $in = implode(',', array_fill(0, count($groups), '?'));
            $stmt = $db->prepare("SELECT id, group_id, code FROM variation_options WHERE vendor_id = ? AND group_id IN ({$in}) FOR UPDATE");
            $stmt->execute([$this->vendorId, ...array_keys($groups)]);
            foreach ($stmt->fetchAll() as $o) {
                $options[(int) $o['id']] = ['group_id' => (int) $o['group_id'], 'code' => $o['code']];
            }
        }
        return [$groups, $options];
    }

    private function validate(array $groups, array $existingGroups, array $existingOptions): array
    {
        $errors = [];
        $clean = [];
        $seenGroups = [];
        $seenOptions = [];
        foreach ($groups as $gi => $g) {
            if (!is_array($g)) {
                throw new JobException(t('variation.invalid_payload'), 422);
            }
            $gid = $this->id($g['id'] ?? null);
            if ($gid !== null && (!isset($existingGroups[$gid]) || isset($seenGroups[$gid]))) {
                throw new JobException(t('variation.invalid_ref'), 422);
            }
            $seenGroups[$gid ?? -1 - $gi] = true;

            $row = [
                'id'       => $gid,
                'name'     => is_scalar($g['name'] ?? null) ? trim((string) $g['name']) : '',
                'type'     => is_scalar($g['type'] ?? null) ? (string) $g['type'] : '',
                'required' => !empty($g['required']) ? 1 : 0,
                'options'  => [],
            ];
            foreach (Validator::check($row, ['name' => 'required|max:100', 'type' => 'required|in:single,multi']) as $f => $m) {
                $errors["groups.{$gi}.{$f}"] = $m;
            }

            $options = is_array($g['options'] ?? null) ? array_values($g['options']) : [];
            if (!$options) {
                $errors["groups.{$gi}.options"] = t('variation.need_option');
            }
            if (count($options) > self::MAX_OPTIONS) {
                throw new JobException(t('variation.invalid_payload'), 422);
            }
            $activeCount = 0;
            foreach ($options as $oi => $o) {
                if (!is_array($o)) {
                    throw new JobException(t('variation.invalid_payload'), 422);
                }
                $oid = $this->id($o['id'] ?? null);
                // Pilihan sedia ada mesti milik kumpulan yang SAMA (bukan dipindah antara kumpulan / produk)
                if ($oid !== null && (!isset($existingOptions[$oid]) || $existingOptions[$oid]['group_id'] !== $gid || isset($seenOptions[$oid]))) {
                    throw new JobException(t('variation.invalid_ref'), 422);
                }
                if ($oid !== null) {
                    $seenOptions[$oid] = true;
                }
                $opt = [
                    'id'          => $oid,
                    'label'       => is_scalar($o['label'] ?? null) ? trim((string) $o['label']) : '',
                    'price_delta' => is_scalar($o['price_delta'] ?? null) && trim((string) $o['price_delta']) !== '' ? trim((string) $o['price_delta']) : '0',
                    'active'      => !array_key_exists('active', $o) || !empty($o['active']) ? 1 : 0,
                ];
                foreach (Validator::check($opt, ['label' => 'required|max:100', 'price_delta' => 'decimal|min:-99999|max:99999']) as $f => $m) {
                    $errors["groups.{$gi}.options.{$oi}.{$f}"] = $m;
                }
                $activeCount += $opt['active'];
                $row['options'][] = $opt;
            }
            if ($options && $row['required'] && $activeCount === 0) {
                $errors["groups.{$gi}.options"] = t('variation.need_active');
            }
            $clean[] = $row;
        }
        if ($errors) {
            throw new JobException(t('variation.not_saved'), 422, $errors);
        }
        return $clean;
    }

    private function id(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            throw new JobException(t('variation.invalid_ref'), 422);
        }
        return $id;
    }
}
