<?php

namespace Tests\Unit;

use App\Support\FabricReceivingQrPayload;
use PHPUnit\Framework\TestCase;

class FabricReceivingQrPayloadTest extends TestCase
{
    public function test_it_builds_plan_payload(): void
    {
        self::assertSame('106|12365FF4|30', FabricReceivingQrPayload::build([
            'fabric_status' => 'plan',
            'item_id' => '106',
            'lot_production' => '12365FF4',
            'qty' => '30.00',
        ]));
    }

    public function test_it_builds_common_payload_with_an_empty_item_id(): void
    {
        self::assertSame('|12365FF4|30', FabricReceivingQrPayload::build([
            'fabric_status' => 'common',
            'lot_production' => ' 12365FF4 ',
            'qty' => '30,00',
        ]));
    }

    public function test_it_builds_trial_payload_in_the_required_order(): void
    {
        self::assertSame(
            'TRIAL|SHIMNU HANA INDONESIA|CL2D|CL2D-A1|BLACK|ULQ-GR|3|1530|NT|TR001|40',
            FabricReceivingQrPayload::build([
                'fabric_status' => 'trial',
                'trial_id' => ' TRIAL ',
                'trial_customer' => 'SHIMNU HANA INDONESIA',
                'trial_model' => 'CL2D',
                'trial_fabric_name' => 'CL2D-A1',
                'trial_color' => 'BLACK',
                'trial_foam_type' => 'ULQ-GR',
                'trial_ft' => '3',
                'trial_size_foam' => '1530',
                'trial_scrim' => 'NT',
                'lot_production' => 'TR001',
                'qty' => '40.00',
            ]),
        );
    }
}
