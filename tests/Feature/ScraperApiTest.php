<?php

namespace Tests\Feature;

use Tests\TestCase;

class ScraperApiTest extends TestCase
{
    public function test_scraper_api_requires_an_api_key(): void
    {
        $this->getJson('/api/v1/onts')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'missing_api_key');
    }
}
