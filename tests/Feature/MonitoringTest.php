<?php

use App\Enums\Auth\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeaders;

uses(RefreshDatabase::class);

test('health endpoint returns ok status and component checks', function () {
    $response = getJson('/api/health');

    $response->assertOk()
        ->assertJsonStructure([
            'status',
            'checks' => ['database', 'cache', 'storage'],
            'timestamp',
        ])
        ->assertJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'cache' => 'ok',
                'storage' => 'ok',
            ],
        ]);
});

test('health endpoint returns 404 when disabled via config', function () {
    config()->set('monitoring.health.enabled', false);

    getJson('/api/health')
        ->assertNotFound()
        ->assertJson([
            'message' => __('http-statuses.404'),
            'errors' => [],
        ]);
});

test('api requests generate a request id header when missing', function () {
    $response = getJson('/api/health');

    $headerName = config('monitoring.request_tracing.header', 'X-Request-Id');
    $requestId = $response->headers->get($headerName);

    expect($requestId)->not->toBeNull();
    expect(Str::isUuid($requestId))->toBeTrue();
});

test('api requests propagate a valid incoming request id header', function () {
    $headerName = config('monitoring.request_tracing.header', 'X-Request-Id');
    $incomingId = 'req-trace-12345';

    $response = withHeaders([
        $headerName => $incomingId,
    ])->getJson('/api/health');

    $response->assertHeader($headerName, $incomingId);
});

test('api requests replace invalid incoming request id headers', function () {
    $headerName = config('monitoring.request_tracing.header', 'X-Request-Id');

    $response = withHeaders([
        $headerName => 'invalid header with spaces!',
    ])->getJson('/api/health');

    $requestId = $response->headers->get($headerName);

    expect($requestId)->not->toBe('invalid header with spaces!');
    expect(Str::isUuid($requestId))->toBeTrue();
});

test('api requests do not attach request id when monitoring is disabled', function () {
    config()->set('monitoring.enabled', false);
    $headerName = config('monitoring.request_tracing.header', 'X-Request-Id');

    $response = getJson('/api/health');

    expect($response->headers->has($headerName))->toBeFalse();
});

test('slow requests log a warning when exceeding threshold', function () {
    config()->set('monitoring.slow_requests.enabled', true);
    config()->set('monitoring.slow_requests.threshold_ms', 0);

    $logger = Mockery::mock();
    $logger->shouldReceive('warning')
        ->once()
        ->with('Slow HTTP request detected', Mockery::on(function (array $context): bool {
            return $context['method'] === 'GET'
                && $context['path'] === 'api/health'
                && $context['status'] === 200
                && $context['threshold_ms'] === 0
                && isset($context['duration_ms']);
        }));

    Log::shouldReceive('shareContext')->once();
    Log::shouldReceive('channel')->andReturn($logger);

    getJson('/api/health')->assertOk();
});

test('viewPulse gate allows super admin users and denies non-super-admin users and guests', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $owner = User::factory()->owner()->create();
    $nonAdmin = User::factory()->create(['role' => UserRole::USER->value]);

    expect(Gate::forUser($superAdmin)->allows('viewPulse'))->toBeTrue();
    expect(Gate::forUser($owner)->allows('viewPulse'))->toBeFalse();
    expect(Gate::forUser($nonAdmin)->allows('viewPulse'))->toBeFalse();
    expect(Gate::allows('viewPulse'))->toBeFalse();
});

test('cache store unserializes Pulse query payload objects', function () {
    $payload = [
        (object) ['hits' => 10, 'misses' => 2],
        collect([(object) ['key' => 'sample', 'updated_at' => CarbonImmutable::now()]]),
    ];

    Cache::store('database')->put('pulse_test_payload', $payload, 60);

    $cached = Cache::store('database')->get('pulse_test_payload');

    expect($cached[0])->toBeInstanceOf(stdClass::class);
    expect($cached[0]->hits)->toBe(10);
    expect($cached[1])->toHaveCount(1);
    expect($cached[1]->first()->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});
