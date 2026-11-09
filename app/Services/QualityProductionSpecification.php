<?php

namespace App\Services;

use App\Models\ItemMaster;
use LogicException;

class QualityProductionSpecification
{
    public const ITEM_FIELDS = [
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'backing',
        'wip_code',
    ];

    public function normalizeInput(array $input): array
    {
        foreach (self::ITEM_FIELDS as $field) {
            $key = 'item_'.$field;
            if (isset($input[$key]) && is_string($input[$key])) {
                $input[$key] = trim($input[$key]);
                if ($input[$key] === '') {
                    $input[$key] = null;
                }
            }
        }

        return $input;
    }

    public function trialValidationRules(): array
    {
        $rules = [];
        foreach (self::ITEM_FIELDS as $field) {
            $rules['item_'.$field] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function ignoredItemRules(): array
    {
        $rules = [];
        foreach (self::ITEM_FIELDS as $field) {
            $rules['item_'.$field] = ['exclude'];
        }

        return $rules;
    }

    public function snapshotAttributes(string $productionType, ?ItemMaster $itemMaster, array $validated): array
    {
        if ($productionType === 'regular' && $itemMaster === null) {
            throw new LogicException('A regular production record requires an Item Master.');
        }

        $attributes = [
            'production_type' => $productionType,
            'id_barang' => $productionType === 'regular' ? $itemMaster->id_barang : null,
        ];

        foreach (self::ITEM_FIELDS as $field) {
            $attributes['item_'.$field] = $productionType === 'regular'
                ? $itemMaster->getAttribute($field)
                : ($validated['item_'.$field] ?? null);
        }

        return $attributes;
    }
}
