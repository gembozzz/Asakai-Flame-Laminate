<?php

namespace App\ValueObjects;

use Illuminate\Validation\ValidationException;

final readonly class JoinFabricCommonBarcode
{
    private function __construct(
        public string $lotFabric,
        public float $quantity,
        public string $formattedQuantity,
        public string $raw,
    ) {}

    public static function matches(string $barcode): bool
    {
        $segments = explode('|', trim(str_replace(["\r", "\n"], '', $barcode)));

        return count($segments) === 3 && trim($segments[0]) === '';
    }

    public static function parse(string $barcode): self
    {
        $normalized = trim(str_replace(["\r", "\n"], '', $barcode));
        $segments = array_map('trim', explode('|', $normalized));
        if (count($segments) !== 3 || $segments[0] !== '') {
            self::invalid('Format barcode Common tidak valid.');
        }

        [, $lotFabric, $quantity] = $segments;
        if ($lotFabric === '' || mb_strlen($lotFabric) > 100) {
            self::invalid('Lot Fabric pada barcode Common wajib diisi dan maksimal 100 karakter.');
        }
        if (! preg_match('/^\d+(?:[.,]\d{1,2})?$/', $quantity)) {
            self::invalid('Qty Fabric pada barcode Common harus berupa angka positif dengan maksimal 2 desimal.');
        }

        $normalizedQuantity = (float) str_replace(',', '.', $quantity);
        if (! is_finite($normalizedQuantity) || $normalizedQuantity <= 0 || $normalizedQuantity > 99999999.99) {
            self::invalid('Qty Fabric pada barcode Common harus lebih besar dari 0 dan tidak melebihi kapasitas.');
        }

        return new self(
            $lotFabric,
            round($normalizedQuantity, 2),
            rtrim(rtrim(number_format($normalizedQuantity, 2, '.', ''), '0'), '.'),
            $normalized,
        );
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['barcode' => $message]);
    }
}
