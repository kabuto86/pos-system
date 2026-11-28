<?php
// Kod kumpulan / pilihan dijana dari label dan DIKUNCI selepas dicipta
// (keputusan Sufi pusingan 3). makeLineId() di kaunter bergantung pada kod
// untuk kunci troli yang stabil (PELAN.md 6.B), jadi menukar label TIDAK
// menukar kod.

namespace Variation;

class VariationCode
{
    public const MAX = 40;

    // "Gred A" -> "gred_a"; label emoji sahaja -> $fallback. $taken: kod sedia ada dalam skop sama.
    public static function fromLabel(string $label, array $taken, string $fallback): string
    {
        $base = mb_strtolower($label, 'UTF-8');
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base) : false;
        $base = preg_replace('/[^a-z0-9]+/', '_', $ascii !== false ? strtolower($ascii) : $base) ?? '';
        $base = trim(substr(trim($base, '_'), 0, self::MAX - 4), '_');
        if ($base === '') {
            $base = $fallback;
        }
        $taken = array_flip(array_map('strval', $taken));
        $code = $base;
        for ($n = 2; isset($taken[$code]); $n++) {
            $code = $base . '_' . $n;
        }
        return $code;
    }
}
