<?php
// Buang emoji dari teks yang akan dicetak (keputusan Sufi 13 Nov 2026).
// Driver pencetak termal murah mencetak emoji sebagai kotak hitam. Skrin
// juruwang KEKAL papar emoji — panggil ini hanya untuk output kertas
// (resit Fasa 5, slip dapur Fasa 9C).
//
//   Emoji::strip('🍛 Nasi Lemak')      -> 'Nasi Lemak'
//   Emoji::strip('Teh  ☕ Tarik ')     -> 'Teh Tarik'
//   Emoji::strip('🍔🍟')               -> ''

class Emoji
{
    // Julat blok emoji (termasuk pengubah ton kulit, bendera, ZWJ, pemilih variasi,
    // keycap dan aksara tag). U+1F000–U+1FFFF = semua aksara berbait F0 9F dalam UTF-8.
    private const PATTERN = '/[\x{1F000}-\x{1FFFF}\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}'
        . '\x{3030}\x{303D}\x{3297}\x{3299}\x{200D}\x{20E3}\x{FE00}-\x{FE0F}\x{E0020}-\x{E007F}]/u';

    public static function strip(?string $text): string
    {
        $text = preg_replace(self::PATTERN, '', (string) $text) ?? '';
        // Rapikan ruang berganda & ruang di hujung yang ditinggalkan emoji; baris kekal
        $text = preg_replace('/\h+/u', ' ', $text) ?? '';
        $text = preg_replace('/ *\R */u', "\n", $text) ?? '';
        return trim($text);
    }
}
