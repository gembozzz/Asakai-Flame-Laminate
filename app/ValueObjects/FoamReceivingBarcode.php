<?php

namespace App\ValueObjects;

use App\Models\ItemMaster;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final readonly class FoamReceivingBarcode
{
    private function __construct(
        public string $raw,
        public string $lotLooper,
        public string $foamCode,
        public string $quantity,
        public string $typeFoam,
        public string $sizeFoam,
        public string $lotFoaming,
    ) {}

    public static function parse(string $barcode): self
    {
        $segments = array_map('trim', explode('|', trim($barcode)));
        if (count($segments) !== 8) {
            self::invalid('Format barcode tidak valid. Barcode harus terdiri dari 8 segmen yang dipisahkan tanda "|".');
        }

        [, $lotLooper, $foamCode, $quantity, $typeFoam, $sizeFoam, $quantityCheck, $lotFoaming] = $segments;

        if ($lotLooper === '') {
            self::invalid('Lot looper tidak valid');
        }
        if ($foamCode === '') {
            self::invalid('Foam code tidak valid');
        }
        if (! is_numeric($quantity) || ! is_finite((float) $quantity) || (float) $quantity <= 0) {
            self::invalid('Qty foam tidak valid');
        }
        if ($typeFoam === '') {
            self::invalid('Type foam tidak valid');
        }
        if ($sizeFoam === '') {
            self::invalid('Spesifikasi foam pada barcode tidak lengkap');
        }
        if (! is_numeric($quantityCheck)
            || ! self::sameNumber((float) $quantityCheck, (float) $quantity)) {
            self::invalid('Qty foam pada barcode tidak konsisten');
        }
        if ($lotFoaming === '') {
            self::invalid('Lot foaming tidak valid');
        }

        $segments[2] = mb_strtoupper($foamCode);
        return new self(
            implode('|', $segments),
            $lotLooper,
            mb_strtoupper($foamCode),
            $quantity,
            $typeFoam,
            $sizeFoam,
            $lotFoaming,
        );
    }

    public static function forItemMaster(ItemMaster $item, string $lotLooper, string $lotFoaming): self
    {
        $foamCode = trim((string) $item->foam_code);
        if (! preg_match('/^.*?(\d{3})(\d{4})(\d+(?:[.,]\d+)?)$/i', $foamCode, $matches)) {
            self::invalid('Spesifikasi foam code di Item Master tidak valid.');
        }

        $quantity = (int) $matches[1];
        $size = implode('X', [
            (string) ($quantity * 1000),
            $matches[2],
            self::formatNumber((float) str_replace(',', '.', $matches[3])),
        ]);
        $barcode = self::parse(implode('|', [
            'K',
            $lotLooper,
            $foamCode,
            (string) $quantity,
            trim((string) $item->foam),
            $size,
            (string) $quantity,
            $lotFoaming,
        ]));
        $barcode->matchingItemMaster(new Collection([$item]));

        return $barcode;
    }

    /**
     * @param Collection<int, ItemMaster> $items
     */
    public function matchingItemMaster(Collection $items): ?ItemMaster
    {
        if ($items->isEmpty()) {
            self::invalid('Foam code tidak ditemukan di Item Master. Receiving dibatalkan.');
        }

        if (! preg_match('/^.*?(\d{3})(\d{4})(\d+(?:[.,]\d+)?)$/i', $this->foamCode, $matches)) {
            self::invalid('Spesifikasi foam code di Item Master tidak valid.');
        }

        $expectedQuantity = (float) $matches[1];
        $codeWidth = (float) $matches[2];
        $expectedThickness = (float) str_replace(',', '.', $matches[3]);
        if (! self::sameNumber((float) $this->quantity, $expectedQuantity)) {
            self::invalid('Qty foam pada barcode tidak sesuai dengan spesifikasi Item Master.');
        }

        $dimensions = preg_split('/\s*[xX]\s*/', $this->sizeFoam);
        if (! is_array($dimensions) || count($dimensions) !== 3
            || collect($dimensions)->contains(fn (string $dimension): bool => ! is_numeric(str_replace(',', '.', $dimension)))) {
            self::invalid('Ukuran foam pada barcode tidak valid.');
        }
        $dimensions = array_map(fn (string $dimension): float => (float) str_replace(',', '.', $dimension), $dimensions);
        if (! self::sameNumber($dimensions[0], $expectedQuantity * 1000)
            || ! self::sameNumber($dimensions[2], $expectedThickness)) {
            self::invalid('Ukuran foam pada barcode tidak sesuai dengan spesifikasi Item Master.');
        }

        $specifications = $items->map(function (ItemMaster $item) use ($codeWidth): array {
            $masterWidth = is_numeric($item->foam_width) && (float) $item->foam_width > 0
                ? (float) $item->foam_width
                : $codeWidth;
            if (! self::sameNumber($masterWidth, $codeWidth)) {
                self::invalid('Lebar foam pada Item Master tidak konsisten dengan foam code.');
            }

            return [
                'item' => $item,
                'type' => mb_strtoupper(trim((string) $item->foam)),
                'width' => $masterWidth,
            ];
        });

        $distinctSpecifications = $specifications
            ->map(fn (array $specification): string => json_encode([
                $specification['type'],
                $specification['width'],
            ], JSON_THROW_ON_ERROR))
            ->unique();
        if ($distinctSpecifications->count() !== 1) {
            self::invalid('Spesifikasi foam code tidak unik di Item Master.');
        }

        $specification = $specifications->first();
        if ($specification['type'] === ''
            || $specification['type'] !== mb_strtoupper(trim($this->typeFoam))) {
            self::invalid('Type foam pada barcode tidak sesuai dengan Item Master.');
        }
        if (! self::sameNumber($dimensions[1], $specification['width'])) {
            self::invalid('Lebar foam pada barcode tidak sesuai dengan Item Master.');
        }

        return $specification['item'];
    }

    private static function sameNumber(float $left, float $right): bool
    {
        return abs($left - $right) < 0.0001;
    }

    private static function formatNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['barcode' => $message]);
    }
}
