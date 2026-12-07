<?php

namespace App\Services\Location;

use App\Contracts\Location\GeocodingServiceInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NominatimGeocodingService implements GeocodingServiceInterface
{
    private const string BASE_URL = 'https://nominatim.openstreetmap.org';

    private const string PHOTON_URL = 'https://photon.komoot.io/api';

    private const string BOGOR_VIEWBOX = '106.50,-6.85,107.15,-6.30';

    private const float BOGOR_LATITUDE = -6.5971469;

    private const float BOGOR_LONGITUDE = 106.7918890;

    private const int CACHE_TTL_SECONDS = 600;

    /**
     * @var list<string>
     */
    private const array ALLOWED_MAP_HOSTS = [
        'maps.app.goo.gl',
        'goo.gl',
        'google.com',
        'www.google.com',
        'maps.google.com',
    ];

    public function search(string $query): array
    {
        $normalized = trim($query);

        if (mb_strlen($normalized) < 3) {
            return [];
        }

        $cacheKey = 'nominatim:search:v2:'.sha1(mb_strtolower($normalized));

        /** @var list<array{displayName: string, latitude: float, longitude: float, provinceName: string, cityName: string, districtName: string, postalCode: string, fullAddress: string}> $results */
        $results = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($normalized): array {
            $nominatimResults = $this->searchViaNominatim($normalized);

            if ($nominatimResults !== []) {
                return $nominatimResults;
            }

            return $this->searchViaPhoton($normalized);
        });

        return $results;
    }

    public function reverse(float $latitude, float $longitude): ?array
    {
        $latKey = number_format($latitude, 5, '.', '');
        $lngKey = number_format($longitude, 5, '.', '');
        $cacheKey = "nominatim:reverse:v2:{$latKey}:{$lngKey}";

        /** @var array{displayName: string, latitude: float, longitude: float, provinceName: string, cityName: string, districtName: string, postalCode: string, fullAddress: string}|null $result */
        $result = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($latitude, $longitude): ?array {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'KossumaBogor/1.0 ('.config('app.url').')',
                    'Accept-Language' => 'id,en;q=0.8',
                ])
                    ->acceptJson()
                    ->connectTimeout(4)
                    ->timeout(8)
                    ->get(self::BASE_URL.'/reverse', [
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'format' => 'jsonv2',
                        'addressdetails' => 1,
                        'zoom' => 18,
                    ]);
            } catch (ConnectionException $exception) {
                Log::warning('Nominatim reverse geocoding request failed.', [
                    'reason' => $exception->getMessage(),
                ]);

                return null;
            }

            if (! $response->successful()) {
                return null;
            }

            $row = $response->json();

            if (! is_array($row)) {
                return null;
            }

            return $this->normalizeRow($row, $latitude, $longitude);
        });

        return $result;
    }

    public function resolveMapLink(string $url): ?array
    {
        $trimmed = trim($url);

        if (! $this->isAllowedMapUrl($trimmed)) {
            return null;
        }

        $coordinates = $this->extractCoordinatesFromUrl($trimmed);

        if ($coordinates === null) {
            $coordinates = $this->followMapRedirectsForCoordinates($trimmed);
        }

        if ($coordinates === null) {
            return null;
        }

        [$latitude, $longitude] = $coordinates;
        $reversed = $this->reverse($latitude, $longitude);

        if ($reversed !== null) {
            $reversed['latitude'] = round($latitude, 7);
            $reversed['longitude'] = round($longitude, 7);

            return $reversed;
        }

        $roundedLat = round($latitude, 7);
        $roundedLng = round($longitude, 7);

        return [
            'displayName' => "{$roundedLat}, {$roundedLng}",
            'latitude' => $roundedLat,
            'longitude' => $roundedLng,
            'provinceName' => '',
            'cityName' => '',
            'districtName' => '',
            'postalCode' => '',
            'fullAddress' => '',
        ];
    }

    /**
     * @return list<array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }>
     */
    private function searchViaNominatim(string $query): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'KossumaBogor/1.0 ('.config('app.url').')',
                'Accept-Language' => 'id,en;q=0.8',
            ])
                ->acceptJson()
                ->connectTimeout(4)
                ->timeout(8)
                ->get(self::BASE_URL.'/search', [
                    'q' => $query,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'countrycodes' => 'id',
                    'viewbox' => self::BOGOR_VIEWBOX,
                    'bounded' => 0,
                    'limit' => 5,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Nominatim geocoding search request failed.', [
                'reason' => $exception->getMessage(),
            ]);

            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $rows = $response->json();

        if (! is_array($rows)) {
            return [];
        }

        $mapped = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalizedRow = $this->normalizeRow($row);

            if ($normalizedRow !== null) {
                $mapped[] = $normalizedRow;
            }
        }

        return $mapped;
    }

    /**
     * @return list<array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }>
     */
    private function searchViaPhoton(string $query): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'KossumaBogor/1.0 ('.config('app.url').')',
            ])
                ->acceptJson()
                ->connectTimeout(4)
                ->timeout(8)
                ->get(self::PHOTON_URL, [
                    'q' => $query,
                    'lat' => self::BOGOR_LATITUDE,
                    'lon' => self::BOGOR_LONGITUDE,
                    'limit' => 5,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Photon geocoding fallback request failed.', [
                'reason' => $exception->getMessage(),
            ]);

            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $payload = $response->json();

        if (! is_array($payload) || ! is_array($payload['features'] ?? null)) {
            return [];
        }

        $mapped = [];

        foreach ($payload['features'] as $feature) {
            if (! is_array($feature)) {
                continue;
            }

            $normalizedFeature = $this->normalizePhotonFeature($feature);

            if ($normalizedFeature !== null) {
                $mapped[] = $normalizedFeature;
            }
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $feature
     * @return array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }|null
     */
    private function normalizePhotonFeature(array $feature): ?array
    {
        $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : [];
        $coordinates = is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [];

        if (! is_numeric($coordinates[0] ?? null) || ! is_numeric($coordinates[1] ?? null)) {
            return null;
        }

        $longitude = (float) $coordinates[0];
        $latitude = (float) $coordinates[1];

        $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $countryCode = strtoupper($this->firstNonEmpty($properties, ['countrycode']));

        if ($countryCode !== '' && $countryCode !== 'ID') {
            return null;
        }

        $name = $this->firstNonEmpty($properties, ['name']);
        $street = $this->firstNonEmpty($properties, ['street']);
        $houseNumber = $this->firstNonEmpty($properties, ['housenumber']);
        $district = $this->firstNonEmpty($properties, ['district', 'locality']);
        $rawCity = $this->firstNonEmpty($properties, ['city', 'county']);
        $cityName = $this->formatCityName($this->firstNonEmpty($properties, ['city']), $this->firstNonEmpty($properties, ['county']));
        $provinceName = $this->firstNonEmpty($properties, ['state']);
        $postalCode = preg_replace('/[^0-9]/', '', $this->firstNonEmpty($properties, ['postcode'])) ?? '';

        $streetLine = $street !== '' && $houseNumber !== ''
            ? "{$street} No. {$houseNumber}"
            : ($street !== '' ? $street : $name);

        $fullAddressParts = array_values(array_filter(
            [$name !== '' && $name !== $streetLine ? $name : '', $streetLine],
            static fn (string $part): bool => $part !== '',
        ));

        $displayParts = array_values(array_filter(
            array_unique([$name, $street, $district, $cityName !== '' ? $cityName : $rawCity, $provinceName, $postalCode]),
            static fn (string $part): bool => $part !== '',
        ));

        $displayName = implode(', ', $displayParts);
        $fullAddress = $fullAddressParts !== [] ? implode(', ', array_unique($fullAddressParts)) : $displayName;

        return [
            'displayName' => $displayName !== '' ? $displayName : $fullAddress,
            'latitude' => round($latitude, 7),
            'longitude' => round($longitude, 7),
            'provinceName' => $provinceName,
            'cityName' => $cityName,
            'districtName' => $district,
            'postalCode' => mb_substr($postalCode, 0, 10),
            'fullAddress' => mb_substr($fullAddress, 0, 480),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }|null
     */
    private function normalizeRow(array $row, ?float $fallbackLat = null, ?float $fallbackLng = null): ?array
    {
        $lat = is_numeric($row['lat'] ?? null) ? (float) $row['lat'] : $fallbackLat;
        $lng = is_numeric($row['lon'] ?? null) ? (float) $row['lon'] : $fallbackLng;

        if ($lat === null || $lng === null) {
            return null;
        }

        $displayName = is_string($row['display_name'] ?? null) ? trim($row['display_name']) : '';
        $address = is_array($row['address'] ?? null) ? $row['address'] : [];

        $provinceName = $this->firstNonEmpty($address, ['state', 'region']);
        $rawCity = $this->firstNonEmpty($address, ['city', 'town']);
        $rawCounty = $this->firstNonEmpty($address, ['county', 'state_district']);
        $cityName = $this->formatCityName($rawCity, $rawCounty);

        $excludedCityValues = array_values(array_filter(
            [mb_strtolower($rawCity), mb_strtolower($rawCounty), mb_strtolower($cityName)],
            static fn (string $value): bool => $value !== '',
        ));

        $districtName = $this->firstNonEmptyExcluding(
            $address,
            ['city_district', 'district', 'municipality', 'suburb', 'village', 'neighbourhood'],
            $excludedCityValues,
        );

        $postalCode = preg_replace('/[^0-9]/', '', $this->firstNonEmpty($address, ['postcode'])) ?? '';

        $road = $this->firstNonEmpty($address, ['road', 'pedestrian', 'residential']);
        $houseNumber = $this->firstNonEmpty($address, ['house_number']);
        $streetLine = $road !== '' && $houseNumber !== ''
            ? "{$road} No. {$houseNumber}"
            : ($road !== '' ? $road : $houseNumber);

        $kelurahan = $this->firstNonEmpty($address, ['suburb', 'village', 'hamlet', 'neighbourhood']);
        $streetParts = array_values(array_filter([
            $streetLine,
            $kelurahan !== '' && mb_strtolower($kelurahan) !== mb_strtolower($districtName) ? $kelurahan : '',
        ], static fn (string $part): bool => $part !== ''));

        $fullAddress = $streetParts !== []
            ? implode(', ', array_unique($streetParts))
            : $displayName;

        return [
            'displayName' => $displayName !== '' ? $displayName : $fullAddress,
            'latitude' => round($lat, 7),
            'longitude' => round($lng, 7),
            'provinceName' => $provinceName,
            'cityName' => $cityName,
            'districtName' => $districtName,
            'postalCode' => mb_substr($postalCode, 0, 10),
            'fullAddress' => mb_substr($fullAddress, 0, 480),
        ];
    }

    private function formatCityName(string $city, string $county): string
    {
        if ($city !== '') {
            return $city;
        }

        if ($county === '') {
            return '';
        }

        if (preg_match('/^(kota|kabupaten|kab\.)\s+/i', $county) === 1) {
            return $county;
        }

        return "Kabupaten {$county}";
    }

    private function isAllowedMapUrl(string $url): bool
    {
        $parsed = parse_url($url);

        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = (string) ($parsed['path'] ?? '');

        if ($scheme !== 'https' || ! in_array($host, self::ALLOWED_MAP_HOSTS, true)) {
            return false;
        }

        if ($host === 'goo.gl' && ! str_starts_with($path, '/maps/')) {
            return false;
        }

        return true;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function followMapRedirectsForCoordinates(string $url): ?array
    {
        $currentUrl = $url;

        for ($hop = 0; $hop < 3; $hop++) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'KossumaBogor/1.0 ('.config('app.url').')',
                ])
                    ->withoutRedirecting()
                    ->connectTimeout(4)
                    ->timeout(6)
                    ->get($currentUrl);
            } catch (ConnectionException $exception) {
                Log::warning('Google Maps shortlink resolve request failed.', [
                    'reason' => $exception->getMessage(),
                ]);

                return null;
            }

            $locationHeader = $response->header('Location');

            if ($locationHeader === '') {
                return $this->extractCoordinatesFromUrl($response->body());
            }

            $nextUrl = $this->resolveRedirectTarget($currentUrl, $locationHeader);

            if ($nextUrl === null || ! $this->isAllowedMapUrl($nextUrl)) {
                return null;
            }

            $coordinates = $this->extractCoordinatesFromUrl($nextUrl);

            if ($coordinates !== null) {
                return $coordinates;
            }

            $currentUrl = $nextUrl;
        }

        return null;
    }

    private function resolveRedirectTarget(string $baseUrl, string $location): ?string
    {
        $trimmed = trim($location);

        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        if (! str_starts_with($trimmed, '/')) {
            return null;
        }

        $parsed = parse_url($baseUrl);

        if (! is_array($parsed) || ! isset($parsed['host'])) {
            return null;
        }

        return 'https://'.$parsed['host'].$trimmed;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function extractCoordinatesFromUrl(string $text): ?array
    {
        $decoded = urldecode($text);

        $patterns = [
            '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',
            '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',
            '/[?&](?:q|ll|center|query)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $decoded, $matches) !== 1) {
                continue;
            }

            $latitude = (float) $matches[1];
            $longitude = (float) $matches[2];

            if ($latitude >= -90.0 && $latitude <= 90.0 && $longitude >= -180.0 && $longitude <= 180.0) {
                return [$latitude, $longitude];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<string>  $keys
     */
    private function firstNonEmpty(array $source, array $keys): string
    {
        foreach ($keys as $key) {
            $value = $source[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<string>  $keys
     * @param  list<string>  $excludedLowercase
     */
    private function firstNonEmptyExcluding(array $source, array $keys, array $excludedLowercase): string
    {
        foreach ($keys as $key) {
            $value = $source[$key] ?? null;

            if (! is_string($value)) {
                continue;
            }

            $trimmed = trim($value);

            if ($trimmed !== '' && ! in_array(mb_strtolower($trimmed), $excludedLowercase, true)) {
                return $trimmed;
            }
        }

        return '';
    }
}
