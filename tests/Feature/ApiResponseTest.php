<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_login_form_posts_to_the_versioned_api(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('/api/v1/login');
    }

    public function test_redirect_responses_from_api_routes_are_returned_as_json(): void
    {
        Route::middleware(['web', 'api.response'])->get('/_test/api-redirect', fn () => redirect('/dashboard')->with('success', 'Saved.'));

        $this->get('/_test/api-redirect')
            ->assertOk()
            ->assertJson([
                'message' => 'Saved.',
                'redirect' => url('/dashboard'),
            ]);
    }

    public function test_protected_api_routes_return_json_for_unauthenticated_requests(): void
    {
        $this->getJson(route('api.v1.ont-inspector.data'))
            ->assertUnauthorized();
    }
}
