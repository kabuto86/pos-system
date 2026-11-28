<?php
// Peranan kakitangan yang boleh masuk dengan PIN pada setiap jenis peranti.
// Peranti dapur tiada PIN (PELAN.md 9.5).

namespace Auth;

class TerminalRole
{
    public static function for(string $terminalType): ?string
    {
        return match ($terminalType) {
            'cashier' => 'cashier',
            'waiter'  => 'waiter',
            default   => null,
        };
    }
}
