<?php

use Illuminate\Support\Facades\App;

use function Pest\Laravel\postJson;

it('resolves supported locales from config app.supported_locales', function (): void {
    config()->set('app.supported_locales', ['en', 'ar']);

    postJson('/api/auth/password/forgot', ['email' => 'invalid'], ['Accept-Language' => 'ar'])
        ->assertUnprocessable();

    expect(App::getLocale())->toBe('ar');

    config()->set('app.supported_locales', ['en']);

    postJson('/api/auth/password/forgot', ['email' => 'invalid'], ['Accept-Language' => 'ar'])
        ->assertUnprocessable();

    expect(App::getLocale())->toBe('en');
});
