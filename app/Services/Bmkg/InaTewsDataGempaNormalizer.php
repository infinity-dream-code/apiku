<?php

namespace App\Services\Bmkg;

use App\Services\Bmkg\Dto\NormalizedObservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class InaTewsDataGempaNormalizer
{
    /**
     * Normalize InaTEWS datagempa CAP-like payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, NormalizedObservation>
     */
    public function normalize(array $payload, string $sourceKey): array
    {
        $info = $payload['info'] ?? null;

        if (! is_array($info)) {
            Log::channel('bmkg')->warning('Payload datagempa tanpa info', [
                'source' => $sourceKey,
            ]);

            return [];
        }

        $source = config("bmkg.sources.{$sourceKey}", []);
        $item = $this->normalizeInfo($payload, $info, $sourceKey, $source);

        return $item === null ? [] : [$item];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $info
     * @param  array<string, mixed>  $source
     */
    private function normalizeInfo(
        array $payload,
        array $info,
        string $sourceKey,
        array $source
    ): ?NormalizedObservation {
        $coords = $this->parsePointCoordinates($info['point']['coordinates'] ?? null);
        $magnitude = $this->parseMagnitude($info['magnitude'] ?? null);
        $depthKm = $this->parseDepth($info['depth'] ?? null);
        $occurredAt = $this->parseOccurredAt($info);

        $region = $this->nullableString($info['area'] ?? null);
        if ($region === null) {
            $region = $this->nullableString($info['headline'] ?? null) ?? 'Unknown';
        }

        if ($coords === null || $magnitude === null || $depthKm === null || $occurredAt === null) {
            Log::channel('bmkg')->info('datagempa dilewati karena field wajib invalid', [
                'source' => $sourceKey,
                'eventid' => $info['eventid'] ?? null,
            ]);

            return null;
        }

        [$longitude, $latitude] = $coords;

        $sourceEventId = $this->nullableString($info['eventid'] ?? null)
            ?? $this->nullableString($payload['identifier'] ?? null);

        $shakemapFile = $this->nullableString($info['shakemap'] ?? null);
        $fingerprint = $sourceEventId !== null
            ? hash('sha256', $sourceKey.'|id|'.$sourceEventId)
            : hash('sha256', implode('|', [
                $sourceKey,
                $occurredAt,
                number_format(round($latitude, 2), 2, '.', ''),
                number_format(round($longitude, 2), 2, '.', ''),
                number_format($magnitude, 1, '.', ''),
                number_format($depthKm, 1, '.', ''),
            ]));

        $extra = [];
        foreach (['identifier', 'sender', 'sent', 'status', 'msgType', 'scope', 'code'] as $key) {
            if (array_key_exists($key, $payload)) {
                $extra[$key] = $payload[$key];
            }
        }
        foreach (['subject', 'instruction', 'timesent', 'event', 'date', 'time', 'latitude', 'longitude'] as $key) {
            if (array_key_exists($key, $info)) {
                $extra[$key] = $info[$key];
            }
        }

        return new NormalizedObservation(
            sourceKey: $sourceKey,
            sourceGroup: (string) ($source['group'] ?? 'inatews'),
            sourceRole: (string) ($source['role'] ?? 'disseminated'),
            observationFingerprint: $fingerprint,
            sourceEventId: $sourceEventId,
            occurredAt: $occurredAt,
            latitude: $latitude,
            longitude: $longitude,
            magnitude: $magnitude,
            depthKm: $depthKm,
            region: $region,
            potency: $this->nullableString($info['potential'] ?? null),
            felt: null,
            headline: $this->nullableString($info['headline'] ?? null),
            narrative: $this->nullableString($info['description'] ?? null),
            shakemapFile: $shakemapFile,
            shakemapUrl: $shakemapFile
                ? rtrim((string) config('bmkg.shakemap_base_url'), '/').'/'.$shakemapFile
                : null,
            phase: null,
            sourceStatus: $this->nullableString($payload['status'] ?? null),
            dataQuality: (string) ($source['quality'] ?? 'confirmed'),
            rawPayload: $payload,
            extraFields: $extra,
        );
    }

    /**
     * @return array{0: float, 1: float}|null  [longitude, latitude]
     */
    private function parsePointCoordinates(mixed $value): ?array
    {
        if (! is_string($value) || ! str_contains($value, ',')) {
            return null;
        }

        [$lonRaw, $latRaw] = array_map('trim', explode(',', $value, 2));

        if (! is_numeric($lonRaw) || ! is_numeric($latRaw)) {
            return null;
        }

        $longitude = (float) $lonRaw;
        $latitude = (float) $latRaw;

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        return [$longitude, $latitude];
    }

    /**
     * @param  array<string, mixed>  $info
     */
    private function parseOccurredAt(array $info): ?string
    {
        $date = $this->nullableString($info['date'] ?? null);
        $time = $this->nullableString($info['time'] ?? null);

        if ($date === null || $time === null) {
            return null;
        }

        // Contoh: date=12-12-26, time=18:20:37 WIB
        $timeClean = preg_replace('/\s*WIB$/i', '', $time) ?? $time;

        try {
            return Carbon::createFromFormat('d-m-y H:i:s', $date.' '.$timeClean, 'Asia/Jakarta')
                ->utc()
                ->toIso8601String();
        } catch (\Throwable) {
            try {
                return Carbon::parse($date.' '.$timeClean, 'Asia/Jakarta')->utc()->toIso8601String();
            } catch (\Throwable) {
                return null;
            }
        }
    }

    private function parseMagnitude(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $magnitude = (float) $value;

        return ($magnitude > 0 && $magnitude <= 12) ? $magnitude : null;
    }

    private function parseDepth(mixed $value): ?float
    {
        if (is_numeric($value)) {
            $depth = (float) $value;

            return $depth >= 0 ? $depth : null;
        }

        if (! is_string($value)) {
            return null;
        }

        if (! preg_match('/([0-9]+(?:\.[0-9]+)?)/', $value, $matches)) {
            return null;
        }

        return (float) $matches[1];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
