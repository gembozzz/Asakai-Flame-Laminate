<?php

namespace App\Support;

use InvalidArgumentException;

class FabricReceivingQrPayload
{
    public static function build(array $receiving): string
    {
        $status = $receiving['fabric_status'] ?? null;

        $parts = match ($status) {
            'plan' => [
                $receiving['item_id'] ?? '',
                $receiving['lot_production'] ?? '',
                $receiving['qty'] ?? '',
            ],
            'common' => [
                '',
                $receiving['lot_production'] ?? '',
                $receiving['qty'] ?? '',
            ],
            'trial' => [
                $receiving['trial_id'] ?? '',
                $receiving['trial_customer'] ?? '',
                $receiving['trial_model'] ?? '',
                $receiving['trial_fabric_name'] ?? '',
                $receiving['trial_color'] ?? '',
                $receiving['trial_foam_type'] ?? '',
                $receiving['trial_ft'] ?? '',
                $receiving['trial_size_foam'] ?? '',
                $receiving['trial_scrim'] ?? '',
                $receiving['lot_production'] ?? '',
                $receiving['qty'] ?? '',
            ],
            default => throw new InvalidArgumentException('Unsupported Fabric Receiving status.'),
        };

        $parts = array_map(static fn (mixed $part): string => trim((string) $part), $parts);
        $qtyIndex = count($parts) - 1;
        $parts[$qtyIndex] = self::formatQuantity($parts[$qtyIndex]);

        return implode('|', $parts);
    }

    private static function formatQuantity(string $quantity): string
    {
        $normalized = str_replace(',', '.', $quantity);
        if (! is_numeric($normalized)) {
            throw new InvalidArgumentException('Fabric Receiving quantity must be numeric.');
        }

        return rtrim(rtrim(number_format((float) $normalized, 2, '.', ''), '0'), '.');
    }
}
