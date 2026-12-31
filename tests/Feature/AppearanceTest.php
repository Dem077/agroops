<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_registration_have_accessible_password_eye_controls_and_theme_switches(): void
    {
        foreach (['/login', '/register'] as $path) {
            $response = $this->get($path)->assertOk()->assertSee('data-theme-toggle', false)->assertSee("localStorage.getItem('agronat-theme')", false);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $controls = $xpath->query('//*[@data-password-toggle]');
            $this->assertCount($path === '/login' ? 1 : 2, $controls);
            foreach ($controls as $control) {
                $this->assertSame('Show password', $control->getAttribute('aria-label'));
                $this->assertSame('false', $control->getAttribute('aria-pressed'));
                $this->assertSame('button', $control->getAttribute('type'));
                $this->assertCount(1, $xpath->query('.//*[local-name()="svg"]', $control));
                $target = $control->getAttribute('aria-controls');
                $this->assertSame('password', $xpath->query('//*[@id="'.$target.'"]')->item(0)->getAttribute('type'));
            }
        }
    }

    public function test_authenticated_pages_offer_theme_switch_in_account_menu(): void
    {
        $this->actingAs(User::factory()->create())->get('/?department=sales')->assertOk()->assertSee('data-theme-toggle', false)->assertSee('data-sales-analytics', false);
    }

    public function test_profile_password_fields_each_have_an_accessible_eye_control(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/profile')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $controls = $xpath->query('//*[@data-password-toggle]');
        $this->assertCount(3, $controls);
        foreach ($controls as $control) {
            $target = $control->getAttribute('aria-controls');
            $this->assertSame('Show password', $control->getAttribute('aria-label'));
            $this->assertSame('password', $xpath->query('//*[@id="'.$target.'"]')->item(0)->getAttribute('type'));
        }
    }
}
