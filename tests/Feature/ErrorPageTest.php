<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_every_error_page_renders_with_a_way_back(): void
    {
        foreach ([401, 403, 404, 419, 429, 500, 503, 405, 502] as $status) {
            \Illuminate\Support\Facades\Route::get("error-check/{$status}", fn () => abort($status));

            $this->get("/error-check/{$status}")
                ->assertStatus($status)
                ->assertSee("Error {$status}")
                ->assertSee('Go back');
        }
    }

    public function test_an_unknown_address_shows_the_custom_page(): void
    {
        $this->get('/no/such/page/at/all')->assertNotFound()->assertSee('Page not found')->assertSee('Go to home');
    }
}
