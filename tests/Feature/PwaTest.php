<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_is_available_to_guests_and_staff_with_both_phone_guides(): void
    {
        $this->get('/login')->assertOk()->assertSee('Install AgroNAT on this device')->assertSee('data-pwa-device="iphone"', false)
            ->assertSee('data-pwa-device="android"', false)->assertSee('Add to Home Screen')->assertSee('No app store needed.')->assertSee('data-pwa-update', false);
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('data-pwa-banner', false)->assertSee('data-pwa-entry', false)->assertSee('data-pwa-dialog', false);
    }

    public function test_manifest_icons_and_shortcuts_are_present_and_private_routes_stay_protected(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path($icon['src']));
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], $width.'x'.$height);
        }
        foreach ($manifest['shortcuts'] as $shortcut) {
            $this->get($shortcut['url'])->assertRedirect('/login');
        }
    }

    public function test_https_is_recognized_only_from_configured_reverse_proxy(): void
    {
        config(['trustedproxy.proxies' => ['10.0.0.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'staff.example', 'X-Forwarded-Port' => '443'])->get('/login')->assertOk()
            ->assertSee('action="https://staff.example/login"', false);
    }

    public function test_untrusted_reverse_proxy_cannot_supply_the_https_scheme_or_host(): void
    {
        config(['trustedproxy.proxies' => ['10.0.0.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.11'])->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'staff.example', 'X-Forwarded-Port' => '443'])->get('/login')->assertOk()->assertSee('action="'.rtrim(config('app.url'), '/').'/login"', false);
    }
}
