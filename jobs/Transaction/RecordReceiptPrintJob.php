<?php
// Rekod satu cetakan resit dan tentukan sama ada ia ASAL atau SALINAN.
//
// Tandaan SALINAN ialah keperluan audit (PROGRES.md Fasa 5): tanpa label,
// juruwang boleh cetak resit kedua dan serahkan sebagai asal. Jadi keputusan
// dibuat oleh PELAYAN dari kiraan dalam DB, bukan oleh parameter URL/JS:
// cetakan pertama = asal, setiap cetakan seterusnya = SALINAN.
//
// print_count dinaikkan secara atomik (LAST_INSERT_ID(expr)) — dua tab yang
// mencetak serentak tidak boleh kedua-duanya mendapat "asal".
// Cetakan semula direkod dalam activity_logs (siapa, kaunter mana, bila).
// Resit vendor lain / kedai lain -> 404 (tiada baris dikemas kini).

namespace Transaction;

use Database;
use JobException;

class RecordReceiptPrintJob
{
    public function __construct(private int $vendorId, private int $userId, private ?int $terminalId) {}

    // Pulang ['print_no' => 1, 'copy' => false, 'printed_at' => 'Y-m-d H:i:s']
    public function handle(int $transactionId, ?int $outletId): array
    {
        return Database::transaction(function (\PDO $db) use ($transactionId, $outletId) {
            $stmt = $db->prepare(
                'UPDATE transactions
                    SET print_count = LAST_INSERT_ID(print_count + 1), printed_at = COALESCE(printed_at, NOW())
                  WHERE id = ? AND vendor_id = ? AND (? IS NULL OR outlet_id = ?)'
            );
            $stmt->execute([$transactionId, $this->vendorId, $outletId, $outletId]);
            if ($stmt->rowCount() !== 1) {
                throw JobException::notFound();
            }
            $printNo = (int) $db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
            $now = date('Y-m-d H:i:s');

            if ($printNo > 1) {
                $db->prepare(
                    "INSERT INTO activity_logs (vendor_id, user_id, action, entity, entity_id, detail_json)
                     VALUES (?, ?, 'receipt.reprint', 'transaction', ?, ?)"
                )->execute([
                    $this->vendorId, $this->userId, $transactionId,
                    json_encode(['print_no' => $printNo, 'terminal_id' => $this->terminalId]),
                ]);
            }

            return ['print_no' => $printNo, 'copy' => $printNo > 1, 'printed_at' => $now];
        });
    }
}
