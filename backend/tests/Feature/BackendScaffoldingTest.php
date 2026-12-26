<?php

namespace Tests\Feature;

use Tests\TestCase;

class BackendScaffoldingTest extends TestCase
{
    public function test_health_endpoint_returns_200_without_database(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }

    public function test_api_returns_401_json_without_a_session(): void
    {
        $response = $this->get('/api/v1/user');

        $response->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_frontend_origin_can_request_api_with_credentials(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/user');

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_does_not_reflect_an_untrusted_origin(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://other.example.test',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/user');

        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }
}
