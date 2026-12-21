<?php

namespace Tests\Feature\Api;

use Tests\ServiceTestCase;

class ApiHelloTest extends ServiceTestCase
{
    public function test_hello_endpoint_returns_greeting_message(): void
    {
        $response = $this->getJson('/api/hello');

        $response->assertStatus(200);
        $response->assertJson(['message' => 'Hello from Laravel!']);
    }
}
