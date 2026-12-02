<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;

pest()->use(DatabaseTransactions::class);

test('returns JSON 401 for missing or invalid tokens regardless of the Accept header', function (string $method, string $routeName, ?string $accept, ?string $token): void {
    $server = ['HTTP_ACCEPT' => $accept];

    if ($token !== null) {
        $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
    }

    $this->call($method, route($routeName), ['name' => 'No autorizado'], [], [], $server)
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    'GET profile' => ['GET', 'profile.show'],
    'GET personal reviews' => ['GET', 'profile.reviews.index'],
    'PATCH profile' => ['PATCH', 'profile.update'],
    'POST avatar' => ['POST', 'profile.avatar.store'],
    'DELETE avatar' => ['DELETE', 'profile.avatar.destroy'],
    'GET user' => ['GET', 'auth.user'],
    'POST logout' => ['POST', 'auth.logout'],
])->with([
    'without Accept' => [null],
    'HTML Accept' => ['text/html'],
    'JSON Accept' => ['application/json'],
])->with([
    'missing token' => [null],
    'invalid token' => ['invalid-profile-token'],
]);
