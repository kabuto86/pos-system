<?php
// Jualan kaunter dalam satu klik (PELAN.md 7.1): juruwang tidak nampak
// pesanan, tetapi jualan tetap melalui `orders` supaya Fasa 9 (bayar pesanan
// meja, gabung/pecah bil) guna CreateTransactionJob yang SAMA.
//
// Penyelaras sahaja — setiap langkah ialah job sendiri, semuanya dalam
// satu DB transaction. Mana-mana langkah gagal (stok habis, tunai kurang)
// -> tiada apa-apa ditulis.
//
//   CalculateCartJob -> OpenOrderJob -> AddOrderItemJob (+ DeductStockJob)
//   -> CreateTransactionJob -> CloseOrderJob

namespace Transaction;

use Cart\CalculateCartJob;
use Database;
use JobException;
use Order\AddOrderItemJob;
use Order\CloseOrderJob;
use Order\OpenOrderJob;
use Shift\CurrentShiftJob;

class CheckoutCounterJob
{
    public function __construct(
        private int $vendorId,
        private ?int $outletId,
        private ?int $terminalId,
        private int $userId
    ) {}

    public function handle(array $items, array $manual, int $paymentMethodId, ?string $cashReceived): array
    {
        if ($this->outletId === null || $this->terminalId === null) {
            throw new JobException(t('pos.no_terminal'), 409);
        }
        if (!$items) {
            throw new JobException(t('cart.empty'), 422);
        }
        $shift = (new CurrentShiftJob($this->vendorId))->handle($this->terminalId)['shift'];
        if ($shift === null || (int) $shift['outlet_id'] !== $this->outletId) {
            throw new JobException(t('pos.no_shift'), 409);
        }

        return Database::transaction(function () use ($items, $manual, $paymentMethodId, $cashReceived, $shift) {
            $cart = (new CalculateCartJob($this->vendorId))->handle($this->outletId, $items, $manual, 'counter');

            $order = (new OpenOrderJob($this->vendorId, $this->outletId, $this->terminalId, $this->userId))->handle('counter');
            $add = new AddOrderItemJob($this->vendorId, $this->outletId, $this->userId);
            foreach ($cart['lines'] as $i => $line) {
                $cart['lines'][$i]['order_item_id'] = $add->handle($order['id'], $line);
            }

            $txn = (new CreateTransactionJob($this->vendorId, $this->outletId, $this->terminalId, $shift['id'], $this->userId))
                ->handle([$order['id']], $cart, $paymentMethodId, $cashReceived);

            (new CloseOrderJob($this->vendorId))->handle($order['id']);

            return $txn + ['order_no' => $order['order_no'], 'order_id' => $order['id']];
        });
    }
}
