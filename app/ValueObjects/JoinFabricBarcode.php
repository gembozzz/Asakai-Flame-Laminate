<?php

namespace App\ValueObjects;

use Illuminate\Validation\ValidationException;

final readonly class JoinFabricBarcode
{
    private function __construct(
        public string $idBarang,
        public string $lotFabric,
        public float $quantity,
        public string $raw,
    ) {}

    public static function parse(string $barcode): self
    {
        return self::parseFabricQr($barcode);
    }

    public static function parseFabricQr(string $raw): self
    {
        $normalizedRaw = trim(str_replace(["\r", "\n"], '', $raw));
        $segments = array_map('trim', explode('|', $normalizedRaw));
        if (count($segments) !== 3) {
            self::invalid('Format barcode kain harus ID Barang|Lot Fabric|Qty Fabric.');
        }

        [$idBarang, $lotFabric, $quantity] = $segments;
        if ($idBarang === '' || mb_strlen($idBarang) > 50) {
            self::invalid('ID Barang pada barcode wajib diisi dan maksimal 50 karakter.');
        }
        if ($lotFabric === '' || mb_strlen($lotFabric) > 100) {
            self::invalid('Lot Fabric pada barcode wajib diisi dan maksimal 100 karakter.');
        }
        if (! preg_match('/^\d+(?:[.,]\d{1,2})?$/', $quantity)) {
            self::invalid('Qty Fabric pada barcode harus berupa angka positif dengan maksimal 2 desimal.');
        }

        $normalizedQuantity = (float) str_replace(',', '.', $quantity);
        if (! is_finite($normalizedQuantity) || $normalizedQuantity <= 0 || $normalizedQuantity > 99999999.99) {
            self::invalid('Qty Fabric pada barcode harus lebih besar dari 0 dan tidak melebihi kapasitas.');
        }

        return new self($idBarang, $lotFabric, round($normalizedQuantity, 2), $normalizedRaw);
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['barcode' => $message]);
    }
}
