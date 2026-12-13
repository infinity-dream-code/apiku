<?php

namespace App\Services\Bmkg;

use App\Services\Bmkg\Dto\NormalizedObservation;
use InvalidArgumentException;

class SourceNormalizer
{
    public function __construct(
        private readonly BmkgEarthquakeNormalizer $openDataNormalizer,
        private readonly InaTewsGeoJsonNormalizer $geoJsonNormalizer,
        private readonly InaTewsDataGempaNormalizer $dataGempaNormalizer,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, NormalizedObservation>
     */
    public function normalize(string $sourceKey, array $payload): array
    {
        $adapter = (string) config("bmkg.sources.{$sourceKey}.adapter", '');

        return match ($adapter) {
            'opendata_infogempa' => array_map(
                fn ($event) => NormalizedObservation::fromNormalizedEarthquake($event),
                $this->openDataNormalizer->normalize($payload, $sourceKey)
            ),
            'inatews_geojson' => $this->geoJsonNormalizer->normalize($payload, $sourceKey),
            'inatews_datagempa' => $this->dataGempaNormalizer->normalize($payload, $sourceKey),
            default => throw new InvalidArgumentException("Adapter sumber tidak dikenal: {$sourceKey}/{$adapter}"),
        };
    }
}
