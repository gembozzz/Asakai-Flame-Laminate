<?php

namespace App\Models\Concerns;

use InvalidArgumentException;

trait HasItemSpecificationSnapshot
{
    public function itemSpecification(string $field): ?string
    {
        $allowedFields = [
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

        if (! in_array($field, $allowedFields, true)) {
            throw new InvalidArgumentException("Unsupported item specification field [{$field}].");
        }

        $value = $this->getAttribute('item_'.$field);
        if ($value === null && $this->production_type === 'regular') {
            $value = $this->itemMaster?->getAttribute($field);
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
