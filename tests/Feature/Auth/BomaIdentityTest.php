<?php

use App\Models\User;
use Boma\Laravel\Identity\IdentityClient;

beforeEach(function () {
    config([
        'boma.identity.enabled' => true,
        'boma.identity.client_id' => 'test-client-id',
        'boma.identity.redirect' => 'https://example.test/auth/boma/callback',
    ]);
});

test('login redirects to boma identity', function () {
    $this->get('/login')->assertRedirect(route('boma.identity.redirect'));
});

test('local username/password login is disabled', function () {
    $this->post('/login')->assertNotFound();
});

test('local registration and password routes are not available', function () {
    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password/test-token')->assertNotFound();
});

test('logout works for authenticated users', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('logout'))->assertRedirect(route('home'));
});

test('identity routes 404 when sso is disabled', function () {
    config(['boma.identity.enabled' => false]);

    $this->get(route('boma.identity.redirect'))->assertNotFound();
    $this->get(route('boma.identity.callback'))->assertNotFound();
});

test('callback without a login transaction redirects safely home', function () {
    $this->get(route('boma.identity.callback'))->assertRedirect(route('home'));
});

test('parallel login attempts keep separate transactions', function () {
    $identity = Mockery::mock(IdentityClient::class);
    $identity->shouldReceive('authorizationUrl')->twice()
        ->andReturnUsing(fn (string $state) => 'https://auth.test/oauth/authorize?'.http_build_query(['state' => $state]));
    app()->instance(IdentityClient::class, $identity);

    $first = $this->get(route('boma.identity.redirect'));
    $second = $this->get(route('boma.identity.redirect'));
    parse_str((string) parse_url($first->headers->get('Location'), PHP_URL_QUERY), $firstQuery);
    parse_str((string) parse_url($second->headers->get('Location'), PHP_URL_QUERY), $secondQuery);

    expect($firstQuery['state'])->not->toBe($secondQuery['state'])
        ->and(session('boma_identity_transactions'))->toHaveKeys([
            $firstQuery['state'],
            $secondQuery['state'],
        ]);
});

test('callback signs in a new teacher linked by sub', function () {
    fakeIdentityLogin($this, [
        'sub' => 'sub-teacher',
        'email' => 'teacher@example.test',
        'email_verified' => true,
        'name' => 'Lärare',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
    $user = User::query()->sole();
    expect($user->auth_subject)->toBe('sub-teacher')
        ->and($user->remember_token)->not->toBeNull();
});

test('login binds the session to the identity version', function () {
    User::factory()->create([
        'auth_subject' => 'sub-versioned',
        'email' => 'versioned@example.test',
        'identity_session_version' => 3,
    ]);

    fakeIdentityLogin($this, [
        'sub' => 'sub-versioned',
        'email' => 'versioned@example.test',
        'email_verified' => true,
        'name' => 'Versionerad',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
    expect(session('boma_identity_session_version'))->toBe(3);
});

test('existing basen-era account links by verified email once', function () {
    $existing = User::factory()->create([
        'email' => 'legacy@example.test',
        'basen_subject' => 'old-basen-id',
    ]);

    fakeIdentityLogin($this, [
        'sub' => 'sub-legacy',
        'email' => 'legacy@example.test',
        'email_verified' => true,
        'name' => 'Legacy',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('dashboard'));

    expect($existing->refresh()->auth_subject)->toBe('sub-legacy')
        ->and(User::query()->count())->toBe(1);
});

test('banned users are rejected after identity verification', function () {
    User::factory()->create([
        'email' => 'banned@example.test',
        'is_banned' => true,
        'ban_reason' => 'Test',
    ]);

    fakeIdentityLogin($this, [
        'sub' => 'sub-banned',
        'email' => 'banned@example.test',
        'email_verified' => true,
        'name' => 'Avstängd',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});

test('callback rejects an unverified email without creating a user', function () {
    fakeIdentityLogin($this, [
        'sub' => 'sub-unverified',
        'email' => 'unverified@example.test',
        'email_verified' => false,
        'name' => 'Overifierad',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

test('blocked identity data is not changed during a rejected login', function () {
    $disabledAt = now()->subDay()->startOfSecond();
    $user = User::factory()->create([
        'auth_subject' => 'sub-disabled',
        'name' => 'Oförändrad',
        'email' => 'old@example.test',
        'identity_disabled_at' => $disabledAt,
    ]);

    fakeIdentityLogin($this, [
        'sub' => 'sub-disabled',
        'email' => 'new@example.test',
        'email_verified' => true,
        'name' => 'Nytt namn',
    ]);

    $this->get(route('boma.identity.callback', ['state' => 'state-ok', 'code' => 'x']))
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->refresh()->name)->toBe('Oförändrad')
        ->and($user->email)->toBe('old@example.test')
        ->and($user->identity_disabled_at?->equalTo($disabledAt))->toBeTrue();
});
