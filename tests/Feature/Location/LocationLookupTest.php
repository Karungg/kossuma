<?php

use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;

test('guests are redirected from location lookup endpoints', function () {
    $this->get(route('locations.search', ['q' => 'Botani Square']))
        ->assertRedirect(route('login'));

    $this->get(route('locations.reverse', ['latitude' => -6.5971469, 'longitude' => 106.7918890]))
        ->assertRedirect(route('login'));

    $this->get(route('locations.resolve-link', ['url' => 'https://maps.app.goo.gl/example']))
        ->assertRedirect(route('login'));
});

test('authenticated user can search locations with bogor viewbox bias via nominatim proxy', function () {
    Http::fake([
        'nominatim.openstreetmap.org/search*' => Http::response([
            [
                'display_name' => 'Jl. Raya Pajajaran, Baranangsiang, Bogor Timur, Kota Bogor, Jawa Barat, 16143, Indonesia',
                'lat' => '-6.6012345',
                'lon' => '106.8063218',
                'address' => [
                    'road' => 'Jl. Raya Pajajaran',
                    'house_number' => '45',
                    'village' => 'Baranangsiang',
                    'city_district' => 'Bogor Timur',
                    'city' => 'Kota Bogor',
                    'state' => 'Jawa Barat',
                    'postcode' => '16143',
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.search', ['q' => 'Pajajaran Bogor']))
        ->assertOk()
        ->assertJsonPath('results.0.provinceName', 'Jawa Barat')
        ->assertJsonPath('results.0.cityName', 'Kota Bogor')
        ->assertJsonPath('results.0.districtName', 'Bogor Timur')
        ->assertJsonPath('results.0.postalCode', '16143')
        ->assertJsonPath('results.0.fullAddress', 'Jl. Raya Pajajaran No. 45, Baranangsiang');

    Http::assertSent(fn (HttpClientRequest $request): bool => str_contains($request->url(), 'nominatim.openstreetmap.org/search')
        && $request['viewbox'] === '106.50,-6.85,107.15,-6.30'
        && $request['countrycodes'] === 'id');
});

test('location search falls back to photon when nominatim returns empty results', function () {
    Http::fake([
        'nominatim.openstreetmap.org/search*' => Http::response([], 200),
        'photon.komoot.io/api*' => Http::response([
            'features' => [
                [
                    'geometry' => [
                        'coordinates' => [106.726512, -6.558214],
                    ],
                    'properties' => [
                        'countrycode' => 'ID',
                        'name' => 'Perumahan Dramaga Pratama',
                        'street' => 'Jl. Raya Dramaga',
                        'district' => 'Dramaga',
                        'county' => 'Bogor',
                        'state' => 'Jawa Barat',
                        'postcode' => '16680',
                    ],
                ],
                [
                    'geometry' => [
                        'coordinates' => [10.0, 50.0],
                    ],
                    'properties' => [
                        'countrycode' => 'DE',
                        'name' => 'Non Indonesia Result',
                    ],
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.search', ['q' => 'Dramaga Pratama']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.cityName', 'Kabupaten Bogor')
        ->assertJsonPath('results.0.districtName', 'Dramaga')
        ->assertJsonPath('results.0.postalCode', '16680')
        ->assertJsonPath('results.0.latitude', -6.558214)
        ->assertJsonPath('results.0.longitude', 106.726512);
});

test('authenticated user can reverse geocode kabupaten bogor dramaga coordinates accurately', function () {
    Http::fake([
        'nominatim.openstreetmap.org/reverse*' => Http::response([
            'display_name' => 'Jl. Raya Dramaga, Babakan, Dramaga, Kabupaten Bogor, Jawa Barat, 16680, Indonesia',
            'lat' => '-6.558214',
            'lon' => '106.726512',
            'address' => [
                'road' => 'Jl. Raya Dramaga',
                'village' => 'Babakan',
                'municipality' => 'Dramaga',
                'county' => 'Bogor',
                'state' => 'Jawa Barat',
                'postcode' => '16680',
            ],
        ], 200),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.reverse', [
            'latitude' => -6.558214,
            'longitude' => 106.726512,
        ]))
        ->assertOk()
        ->assertJsonPath('location.provinceName', 'Jawa Barat')
        ->assertJsonPath('location.cityName', 'Kabupaten Bogor')
        ->assertJsonPath('location.districtName', 'Dramaga')
        ->assertJsonPath('location.postalCode', '16680')
        ->assertJsonPath('location.fullAddress', 'Jl. Raya Dramaga, Babakan');
});

test('authenticated user can resolve full and shortened google maps links safely', function () {
    Http::fake([
        'maps.app.goo.gl/dramaga123' => Http::response('', 302, [
            'Location' => 'https://www.google.com/maps/place/IPB+Dramaga/@-6.557000,106.725000,16z/data=!3m1!1e3!4m6!3m5!1s0x0:0x0!8m2!3d-6.558214!4d106.726512',
        ]),
        'nominatim.openstreetmap.org/reverse*' => Http::response([
            'display_name' => 'Jl. Raya Dramaga, Babakan, Dramaga, Kabupaten Bogor, Jawa Barat, 16680, Indonesia',
            'lat' => '-6.558200',
            'lon' => '106.726500',
            'address' => [
                'road' => 'Jl. Raya Dramaga',
                'village' => 'Babakan',
                'municipality' => 'Dramaga',
                'county' => 'Bogor',
                'state' => 'Jawa Barat',
                'postcode' => '16680',
            ],
        ], 200),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.resolve-link', [
            'url' => 'https://maps.app.goo.gl/dramaga123',
        ]))
        ->assertOk()
        ->assertJsonPath('location.latitude', -6.558214)
        ->assertJsonPath('location.longitude', 106.726512)
        ->assertJsonPath('location.cityName', 'Kabupaten Bogor')
        ->assertJsonPath('location.districtName', 'Dramaga');
});

test('location link resolver blocks non google maps domains and insecure schemes', function () {
    Http::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.resolve-link', [
            'url' => 'https://evil.example.com/@-6.558214,106.726512',
        ]))
        ->assertOk()
        ->assertExactJson(['location' => null]);

    $this->actingAs($user)
        ->getJson(route('locations.resolve-link', [
            'url' => 'http://127.0.0.1/internal',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url']);

    Http::assertNothingSent();
});

test('location lookup falls back gracefully when upstream services fail', function () {
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response([], 503),
        'photon.komoot.io/*' => Http::response([], 503),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.search', ['q' => 'Cimanggu Bogor']))
        ->assertOk()
        ->assertExactJson(['results' => []]);

    $this->actingAs($user)
        ->getJson(route('locations.reverse', [
            'latitude' => -6.5653412,
            'longitude' => 106.7918456,
        ]))
        ->assertOk()
        ->assertExactJson(['location' => null]);
});

test('location lookup validates query length and coordinate bounds', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('locations.search', ['q' => 'ab']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['q']);

    $this->actingAs($user)
        ->getJson(route('locations.reverse', [
            'latitude' => 100,
            'longitude' => -200,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude', 'longitude']);
});
