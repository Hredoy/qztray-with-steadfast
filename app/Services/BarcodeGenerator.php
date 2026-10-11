<?php

namespace App\Services;

use App\Models\ProductVariant;

/** Generates unique SKUs and in-store EAN-13 codes (prefix 200); check digit mirrors resources/js/lib/barcode.ts gtinValid. */
class BarcodeGenerator
{
    public static function checkDigit(string $body): int
    {
        $sum = 0;
        for ($i = 0, $n = strlen($body); $i < $n; $i++) {
            $sum += (int) $body[$n - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    public static function ean13Valid(string $code): bool
    {
        return preg_match('/^\d{13}$/', $code) === 1 && self::checkDigit(substr($code, 0, 12)) === (int) $code[12];
    }

    public function ean13(): string
    {
        do {
            $body = '200'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
            $code = $body.self::checkDigit($body);
        } while ($this->taken($code));

        return $code;
    }

    public function sku(): string
    {
        $n = (int) ProductVariant::max('id') + 1;
        do {
            $code = 'V'.str_pad((string) $n++, 6, '0', STR_PAD_LEFT);
        } while ($this->taken($code));

        return $code;
    }

    private function taken(string $code): bool
    {
        return ProductVariant::where('barcode', $code)->orWhere('sku', $code)->exists();
    }
}
