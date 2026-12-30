<?php

use App\Models\Users\User;
use Laravel\Passport\Passport;

test('mcp endpoint rejects unauthenticated requests with 401 and www-authenticate header', function (): void {
    $response = $this->postJson('/mcp/store', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-11-25',
            'capabilities' => [],
            'clientInfo' => [
                'name' => 'test-client',
                'version' => '1.0.0',
            ],
        ],
    ]);

    $response->assertUnauthorized();
    expect($response->headers->get('WWW-Authenticate'))->not->toBeNull();
});

test('oauth discovery endpoints expose protected resource and authorization server metadata', function (): void {
    $this->getJson('/.well-known/oauth-protected-resource')
        ->assertOk()
        ->assertJsonStructure([
            'resource',
            'authorization_servers',
            'scopes_supported',
        ])
        ->assertJsonPath('scopes_supported', ['mcp:use']);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonStructure([
            'issuer',
            'authorization_endpoint',
            'token_endpoint',
            'registration_endpoint',
            'response_types_supported',
            'code_challenge_methods_supported',
            'scopes_supported',
            'grant_types_supported',
            'token_endpoint_auth_methods_supported',
        ])
        ->assertJsonPath('code_challenge_methods_supported', ['S256'])
        ->assertJsonPath('scopes_supported', ['mcp:use']);
});

test('dynamic client registration creates a public pkce client with mcp scope', function (): void {
    $response = $this->postJson('/oauth/register', [
        'client_name' => 'MCP Test Assistant',
        'redirect_uris' => ['http://localhost:6274/oauth/callback'],
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'client_id',
            'grant_types',
            'response_types',
            'redirect_uris',
            'scope',
            'token_endpoint_auth_method',
        ])
        ->assertJsonPath('scope', 'mcp:use')
        ->assertJsonPath('token_endpoint_auth_method', 'none');
});

test('authenticated oauth user can initialize the saporo store mcp server', function (): void {
    $user = User::factory()->create();

    Passport::actingAs($user, ['mcp:use']);

    $response = $this->postJson('/mcp/store', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-11-25',
            'capabilities' => [],
            'clientInfo' => [
                'name' => 'test-client',
                'version' => '1.0.0',
            ],
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('jsonrpc', '2.0')
        ->assertJsonPath('id', 1)
        ->assertJsonPath('result.serverInfo.name', 'Saporo Store MCP')
        ->assertJsonPath('result.serverInfo.version', '1.0.0');

    $instructions = (string) $response->json('result.instructions');
    expect($instructions)
        ->toContain('get_store_context')
        ->toContain('dry_run: true');
});

test('oauth authorization consent screen renders store branding and active user details', function (): void {
    $user = User::factory()->create([
        'name' => 'Mauro Admin',
        'email' => 'mauro@saporo.test',
    ]);

    $registration = $this->postJson('/oauth/register', [
        'client_name' => 'Claude Desktop',
        'redirect_uris' => ['http://localhost:6274/oauth/callback'],
    ])->assertCreated();

    $clientId = $registration->json('client_id');
    $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', 'test-code-verifier-123456789012345678901234567890', true)), '+/', '-_'), '=');

    $response = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => 'http://localhost:6274/oauth/callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'state-xyz',
        'code_challenge' => $codeChallenge,
        'code_challenge_method' => 'S256',
    ]));

    $response->assertOk()
        ->assertSee('Autorizar a Claude Desktop')
        ->assertSee('Mauro Admin')
        ->assertSee('mauro@saporo.test')
        ->assertSee('Autorizar');
});
