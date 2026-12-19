<?php

use App\Http\Controllers\Api\V1\AccessTokenController;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'ana@example.com']);
});

function issueToken(array $overrides = []): TestResponse
{
    return test()->postJson(route('api.v1.tokens.store'), [
        'email' => 'ana@example.com',
        'password' => 'password',
        'device_name' => 'iPhone da Ana',
        ...$overrides,
    ]);
}

it('issues an expiring token for valid credentials', function () {
    Carbon::setTestNow('2026-11-29 12:00:00');

    $response = issueToken()
        ->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'ana@example.com')
        ->assertJsonPath('user.role', 'customer')
        ->assertJsonMissingPath('user.password');

    expect($response->json('token'))->toBeString()->toContain('|')
        ->and(Carbon::parse($response->json('expires_at'))->equalTo(now()->addDays(AccessTokenController::TOKEN_TTL_DAYS)))->toBeTrue();

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $this->user->id,
        'name' => 'iPhone da Ana',
    ]);
});

it('authenticates requests with the issued token', function () {
    $token = issueToken()->json('token');

    $this->withToken($token)
        ->getJson(route('api.v1.me'))
        ->assertOk()
        ->assertJsonPath('data.id', $this->user->id)
        ->assertJsonPath('data.email', 'ana@example.com');
});

it('rejects wrong credentials without issuing a token', function (array $credentials) {
    issueToken($credentials)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([
    'wrong password' => [['password' => 'wrong-password']],
    'unknown e-mail' => [['email' => 'nobody@example.com']],
]);

it('validates the payload', function () {
    $this->postJson(route('api.v1.tokens.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password', 'device_name']);
});

it('locks out after too many failed attempts, even with the right password', function () {
    foreach (range(1, IssueTokenRequest::MAX_ATTEMPTS) as $attempt) {
        issueToken(['password' => 'wrong-password'])->assertUnprocessable();
    }

    issueToken()
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('answers 401 in JSON when no token is sent, even without an Accept header', function () {
    $this->get(route('api.v1.me'))
        ->assertUnauthorized()
        ->assertJson(['message' => 'Token ausente, inválido ou expirado.']);
});

it('rejects expired tokens', function () {
    $token = $this->user->createToken('old device', ['*'], now()->subMinute())->plainTextToken;

    $this->withToken($token)->getJson(route('api.v1.me'))->assertUnauthorized();
});

it('revokes only the token used in the request', function () {
    $phone = $this->user->createToken('phone')->plainTextToken;
    $laptop = $this->user->createToken('laptop')->plainTextToken;

    $this->withToken($phone)
        ->deleteJson(route('api.v1.tokens.destroy'))
        ->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 1);
    $this->assertDatabaseHas('personal_access_tokens', ['name' => 'laptop']);

    $this->app['auth']->forgetGuards();
    $this->withToken($phone)->getJson(route('api.v1.me'))->assertUnauthorized();

    $this->app['auth']->forgetGuards();
    $this->withToken($laptop)->getJson(route('api.v1.me'))->assertOk();
});
