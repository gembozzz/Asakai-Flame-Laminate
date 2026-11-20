<?php

namespace Tests\Unit;

use App\ValueObjects\JoinFabricBarcode;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class JoinFabricBarcodeTest extends TestCase
{
    public function test_it_parses_the_legacy_id_lot_quantity_format(): void
    {
        $barcode = JoinFabricBarcode::parseFabricQr('2|087-42|40');

        $this->assertSame('2', $barcode->idBarang);
        $this->assertSame('087-42', $barcode->lotFabric);
        $this->assertSame(40.0, $barcode->quantity);
    }

    public function test_it_accepts_decimal_comma_and_point(): void
    {
        $commaDecimal = JoinFabricBarcode::parseFabricQr('2|087-42|40,5');
        $pointDecimal = JoinFabricBarcode::parseFabricQr('2|087-42|40.5');

        $this->assertSame(40.5, $commaDecimal->quantity);
        $this->assertSame(40.5, $pointDecimal->quantity);
    }

    public function test_it_ignores_scanner_whitespace_and_trailing_newlines(): void
    {
        $barcode = JoinFabricBarcode::parseFabricQr("  2|087-42|40\n");

        $this->assertSame('2', $barcode->idBarang);
        $this->assertSame('087-42', $barcode->lotFabric);
        $this->assertSame(40.0, $barcode->quantity);
    }

    public function test_it_rejects_wrong_segment_count_empty_lot_and_invalid_quantity(): void
    {
        $this->assertParseFailure('2|087-42', 'Format barcode kain');
        $this->assertParseFailure('2|087-42|40|x', 'Format barcode kain');
        $this->assertParseFailure('|087-42|40', 'ID Barang');
        $this->assertParseFailure('2||40', 'Lot Fabric');
        $this->assertParseFailure('2|087-42|abc', 'Qty Fabric');
        $this->assertParseFailure('2|087-42|0', 'Qty Fabric');
    }

    private function assertParseFailure(string $raw, string $expectedMessage): void
    {
        try {
            JoinFabricBarcode::parseFabricQr($raw);
            $this->fail("Expected parser failure containing: {$expectedMessage}");
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->implode(' ');
            $this->assertStringContainsString($expectedMessage, $messages);
        }
    }
}
