<?php

use App\Models\Admin;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

it('returns the unauthenticated code for a protected admin endpoint', function (): void {
    $this->getJson('/api/admin/session')
        ->assertUnauthorized()
        ->assertExactJson(['code' => 'unauthenticated', 'message' => 'Authentication is required.']);
});

it('returns the forbidden code when a policy denies the action', function (): void {
    $user = User::factory()->blocked()->create();

    $this->postJson("/api/users/{$user->id}/todo-lists", ['title' => 'Blocked'])
        ->assertForbidden()
        ->assertExactJson(['code' => 'forbidden', 'message' => 'This action is not allowed.']);
});

it('returns the not_found code for a missing model and an unknown route', function (string $url): void {
    $this->getJson($url)
        ->assertNotFound()
        ->assertExactJson(['code' => 'not_found', 'message' => 'The requested resource was not found.']);
})->with([
    'missing model' => ['/api/users/999999'],
    'unknown route' => ['/api/unknown-endpoint'],
]);

it('returns the method_not_allowed code with the Allow header', function (): void {
    $response = $this->deleteJson('/api/users')
        ->assertMethodNotAllowed()
        ->assertExactJson(['code' => 'method_not_allowed', 'message' => 'The HTTP method is not allowed.']);

    expect($response->headers->get('Allow'))->toContain('GET')->toContain('POST');
});

it('returns the csrf_token_mismatch code', function (): void {
    // CSRF verification is skipped while running tests, so the exception goes straight to the handler.
    $response = TestResponse::fromBaseResponse(
        app(ExceptionHandler::class)->render(
            Request::create('/api/admin/session', 'DELETE'),
            new TokenMismatchException('CSRF token mismatch.'),
        ),
    );

    $response
        ->assertStatus(419)
        ->assertExactJson(['code' => 'csrf_token_mismatch', 'message' => 'The CSRF token is invalid.']);
});

it('keeps the validation error format without a code', function (): void {
    $this->postJson('/api/users', [])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['name']])
        ->assertJsonMissingPath('code');
});

it('returns the too_many_requests code with retry headers', function (): void {
    Admin::factory()->create(['email' => 'admin@example.test', 'password' => 'correct-password']);
    $credentials = ['email' => 'admin@example.test', 'password' => 'wrong-password'];

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/admin/login', $credentials)->assertUnprocessable();
    }

    $response = $this->postJson('/api/admin/login', $credentials)
        ->assertTooManyRequests()
        ->assertExactJson(['code' => 'too_many_requests', 'message' => 'Too many requests.'])
        ->assertHeader('X-RateLimit-Limit', '5')
        ->assertHeader('X-RateLimit-Remaining', '0');

    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
});

it('exposes the Retry-After header to the frontend origin', function (): void {
    $this->getJson('/api/users', ['Origin' => config('cors.allowed_origins.0')])
        ->assertOk()
        ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
});

it('returns the server_error code without internal details', function (): void {
    config(['app.debug' => false]);
    Exceptions::fake();
    Route::get('api/_test/failure', fn () => throw new RuntimeException('secret internal detail'));

    $this->getJson('/api/_test/failure')
        ->assertInternalServerError()
        ->assertExactJson(['code' => 'server_error', 'message' => 'The server could not process the request.']);

    Exceptions::assertReported(RuntimeException::class);
});

it('adds exception details to server_error only in debug mode', function (): void {
    config(['app.debug' => true]);
    Exceptions::fake();
    Route::get('api/_test/failure', fn () => throw new RuntimeException('secret internal detail'));

    $this->getJson('/api/_test/failure')
        ->assertInternalServerError()
        ->assertJsonPath('code', 'server_error')
        ->assertJsonPath('debug.exception', RuntimeException::class)
        ->assertJsonPath('debug.message', 'secret internal detail')
        ->assertJsonStructure(['code', 'message', 'debug' => ['exception', 'message', 'file', 'line']]);
});

it('falls back to the http_error code for other HTTP statuses', function (): void {
    Route::get('api/_test/teapot', fn () => abort(418));

    $this->getJson('/api/_test/teapot')
        ->assertStatus(418)
        ->assertExactJson(['code' => 'http_error', 'message' => 'The request could not be completed.']);
});

it('does not replace a ready response carried by an exception', function (): void {
    Route::get('api/_test/ready', fn () => throw new HttpResponseException(
        response()->json(['custom' => true], 409),
    ));

    $this->getJson('/api/_test/ready')
        ->assertConflict()
        ->assertExactJson(['custom' => true]);
});
