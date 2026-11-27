<?php

use App\Models\User;

test('authenticated user can list their tokens and identify the current token', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $currentToken = $user->createToken('desktop');
    $secondaryToken = $user->createToken('mobile');
    $otherUser->createToken('stranger-device');

    $response = $this->withToken($currentToken->plainTextToken)
        ->getJson(route('api.auth.tokens.index'));

    $response->assertOk()
        ->assertJsonCount(2, 'tokens');

    $tokens = collect($response->json('tokens'))->keyBy('id');

    expect($tokens->get($currentToken->accessToken->id)['is_current'])->toBeTrue();
    expect($tokens->get($currentToken->accessToken->id)['name'])->toBe('desktop');
    expect($tokens->get($secondaryToken->accessToken->id)['is_current'])->toBeFalse();
    expect($tokens->get($secondaryToken->accessToken->id)['name'])->toBe('mobile');
});

test('authenticated user can revoke one of their tokens by id', function () {
    $user = User::factory()->create();
    $currentToken = $user->createToken('desktop');
    $tokenToRevoke = $user->createToken('old-tablet');

    $this->withToken($currentToken->plainTextToken)
        ->deleteJson(route('api.auth.tokens.destroy', ['tokenId' => $tokenToRevoke->accessToken->id]))
        ->assertOk();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $tokenToRevoke->accessToken->id,
    ]);
    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $currentToken->accessToken->id,
    ]);
});

test('authenticated user cannot revoke another users token', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $userToken = $user->createToken('desktop');
    $otherToken = $otherUser->createToken('private-device');

    $this->withToken($userToken->plainTextToken)
        ->deleteJson(route('api.auth.tokens.destroy', ['tokenId' => $otherToken->accessToken->id]))
        ->assertNotFound();

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $otherToken->accessToken->id,
    ]);
});
