<?php

namespace Tests\Unit;

use App\Services\Bmkg\BmkgEarthquakeNormalizer;
use Tests\TestCase;

class BmkgEarthquakeNormalizerTest extends TestCase
{
    private BmkgEarthquakeNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizer = new BmkgEarthquakeNormalizer;
    }

    public function test_it_normalizes_autogempa_payload(): void
    {
        $payload = [
            'Infogempa' => [
                'gempa' => [
                    'Tanggal' => '10 Des 2026',
                    'Jam' => '17:53:29 WIB',
                    'DateTime' => '2026-12-10T10:53:29+00:00',
                    'Coordinates' => '-8.54,116.04',
                    'Magnitude' => '3.6',
                    'Kedalaman' => '7 km',
                    'Wilayah' => 'Pusat gempa berada di laut 19 km barat laut Lombok Barat',
                    'Potensi' => 'Gempa ini dirasakan untuk diteruskan pada masyarakat',
                    'Dirasakan' => 'III Kota Mataram',
                    'Shakemap' => '20261210175329.mmi.jpg',
                ],
            ],
        ];

        $events = $this->normalizer->normalize($payload, 'autogempa');

        $this->assertCount(1, $events);
        $this->assertSame(-8.54, $events[0]->latitude);
        $this->assertSame(116.04, $events[0]->longitude);
        $this->assertSame(3.6, $events[0]->magnitude);
        $this->assertSame(7.0, $events[0]->depthKm);
        $this->assertNotEmpty($events[0]->fingerprint);
        $this->assertStringContainsString('20261210175329.mmi.jpg', (string) $events[0]->shakemapUrl);
    }

    public function test_it_skips_invalid_items(): void
    {
        $payload = [
            'Infogempa' => [
                'gempa' => [
                    'DateTime' => 'bukan-tanggal',
                    'Coordinates' => 'abc',
                    'Magnitude' => 'x',
                    'Kedalaman' => 'y',
                    'Wilayah' => '',
                ],
            ],
        ];

        $this->assertSame([], $this->normalizer->normalize($payload, 'autogempa'));
    }

    public function test_fingerprint_is_stable(): void
    {
        $a = $this->normalizer->fingerprint('2026-12-10T10:53:29+00:00', -8.54, 116.04, 3.6, 7.0);
        $b = $this->normalizer->fingerprint('2026-12-10T10:53:29+00:00', -8.54, 116.04, 3.6, 7.0);

        $this->assertSame($a, $b);
        $this->assertSame(64, strlen($a));
    }
}
