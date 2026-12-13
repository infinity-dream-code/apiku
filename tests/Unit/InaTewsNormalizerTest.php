<?php

namespace Tests\Unit;

use App\Services\Bmkg\InaTewsDataGempaNormalizer;
use App\Services\Bmkg\InaTewsGeoJsonNormalizer;
use Tests\TestCase;

class InaTewsNormalizerTest extends TestCase
{
    public function test_it_normalizes_lastql_geojson(): void
    {
        $payload = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'id' => 'bmg2026yigd',
                        'time' => '2026-12-13 01:02:19.357144',
                        'mag' => '2.699000',
                        'place' => 'Sumba Region, Indonesia',
                        'fase' => '12',
                        'status' => 'M',
                        'depth' => '9.969308',
                    ],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => ['119.753738', '-10.121441', 1],
                    ],
                ],
            ],
        ];

        $items = (new InaTewsGeoJsonNormalizer)->normalize($payload, 'lastql');

        $this->assertCount(1, $items);
        $this->assertSame('bmg2026yigd', $items[0]->sourceEventId);
        $this->assertSame('lastql', $items[0]->sourceKey);
        $this->assertSame('inatews', $items[0]->sourceGroup);
        $this->assertEqualsWithDelta(-10.121441, $items[0]->latitude, 0.000001);
        $this->assertEqualsWithDelta(119.753738, $items[0]->longitude, 0.000001);
        $this->assertEqualsWithDelta(2.699, $items[0]->magnitude, 0.001);
        $this->assertSame('preliminary', $items[0]->dataQuality);
    }

    public function test_it_normalizes_datagempa_payload(): void
    {
        $payload = [
            'identifier' => 'Indonesia-InaTEWS-20261212182316',
            'sender' => 'inatews@bmkg.go.id',
            'status' => 'Actual',
            'info' => [
                'date' => '12-12-26',
                'time' => '18:20:37 WIB',
                'point' => ['coordinates' => '126.81,3.00'],
                'magnitude' => '5.4',
                'depth' => '10 Km',
                'area' => '111 km Tenggara MELONGUANE-SULUT',
                'eventid' => '20261212182316',
                'potential' => 'tidak berpotensi TSUNAMI',
                'headline' => 'Info Gempa Mag:5.4',
                'description' => 'Telah terjadi gempabumi mag:5.4',
                'shakemap' => '20261212182316.mmi.jpg',
            ],
        ];

        $items = (new InaTewsDataGempaNormalizer)->normalize($payload, 'datagempa');

        $this->assertCount(1, $items);
        $this->assertSame('20261212182316', $items[0]->sourceEventId);
        $this->assertSame(5.4, $items[0]->magnitude);
        $this->assertSame(10.0, $items[0]->depthKm);
        $this->assertSame(3.0, $items[0]->latitude);
        $this->assertSame(126.81, $items[0]->longitude);
        $this->assertStringContainsString('tidak berpotensi', (string) $items[0]->potency);
        $this->assertNotEmpty($items[0]->extraFields);
    }
}
