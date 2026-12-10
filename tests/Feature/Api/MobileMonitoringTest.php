<?php

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Psr\Log\LoggerInterface;

test('el reporte de errores moviles requiere autenticacion', function () {
    $this->postJson('/api/v1/mobile-errors', [
        'event_type' => 'http_error',
    ])->assertUnauthorized();
});

test('un usuario autenticado puede reportar un error sin enviar datos sensibles', function () {
    $logger = Mockery::mock(LoggerInterface::class);

    $logger->shouldReceive('error')
        ->once()
        ->with(
            'Mobile application reported an error',
            Mockery::on(function (array $context) {
                expect($context)->toBe([
                    'event_type' => 'http_error',
                    'method' => 'GET',
                    'status' => 503,
                    'app_version' => '1.0.0',
                    'platform' => 'android',
                ]);

                return true;
            })
        );

    Log::shouldReceive('channel')
        ->once()
        ->with('stack')
        ->andReturn($logger);

    Sanctum::actingAs(User::factory()->create(['role' => 'reader']));

    $this->postJson('/api/v1/mobile-errors', [
        'event_type' => 'http_error',
        'method' => 'GET',
        'status' => 503,
        'app_version' => '1.0.0',
        'platform' => 'android',
        'password' => 'no-debe-registrarse',
        'token' => 'no-debe-registrarse',
    ])->assertStatus(202)
      ->assertJson(['message' => 'Event received.']);
});

test('el reporte rechaza tipos de error y codigos de respuesta invalidos', function () {
    Sanctum::actingAs(User::factory()->create(['role' => 'reader']));

    $this->postJson('/api/v1/mobile-errors', [
        'event_type' => 'invalid_event',
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('event_type');

    $this->postJson('/api/v1/mobile-errors', [
        'event_type' => 'http_error',
        'status' => 404,
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('status');
});