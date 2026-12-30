<?php

namespace Tests\Feature;

use App\Models\BcEvent;
use App\Models\User;
use App\Support\BrandLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 10:00:00');
        config([
            'app.name' => 'Poyraz',
            'branding.slogan' => 'Rüzgâr seninle',
            'branding.admin_name' => 'Poyraz Yönetim',
            'branding.admin_slogan' => 'Etkinlik merkezi',
            'branding.challenge_title' => 'Kış Kupası',
            'branding.countdown_label' => 'Finale kalan süre',
            'branding.logo' => null,
        ]);
    }

    public function test_public_page_and_existing_rules_follow_the_current_brand(): void
    {
        $this->get('/challenge')->assertOk()
            ->assertSee('<title>Poyraz · Kış Kupası</title>', false)
            ->assertSee('Rüzgâr seninle')->assertSee('Finale kalan süre')
            ->assertSee('Poyraz genel bonus')->assertSee('🏁 Kış Kupası')
            ->assertDontSee('MilliBahis')->assertDontSee('Poyraz Yönetim')
            ->assertDontSee('storage/logos/');

        config(['app.name' => 'Liman & Deniz']);
        $this->get('/challenge')->assertSee('Liman & Deniz genel bonus')->assertDontSee('Poyraz');
    }

    public function test_login_password_reset_and_panel_use_admin_branding(): void
    {
        foreach (['/login', '/password/reset', '/password/reset/example'] as $url) {
            $this->get($url)->assertOk()->assertSee('<title>Poyraz Yönetim</title>', false)
                ->assertSee('Etkinlik merkezi')->assertDontSee('UnitTree');
        }

        $this->actingAs(User::find(1))->get('/admin')->assertOk()
            ->assertSee('Poyraz Yönetim')->assertSee('Etkinlik merkezi');
        $this->get('/admin/bc-events/1/rules')->assertSee('[site_adi]')->assertDontSee('MilliBahis');
    }

    public function test_rule_variables_are_escaped_and_not_written_back_to_the_event(): void
    {
        $event = BcEvent::first();
        $event->update(['rules' => '<p>[site_adi] ve [yarisma_adi]</p>']);
        config(['app.name' => '<em>Test</em>', 'branding.challenge_title' => 'A & B']);
        $this->get('/challenge')->assertSee('<p>&lt;em&gt;Test&lt;/em&gt; ve A &amp; B</p>', false);
        $this->assertSame('<p>[site_adi] ve [yarisma_adi]</p>', $event->refresh()->rules);
    }

    public function test_logo_is_loaded_by_filename_from_public_storage(): void
    {
        $public = Storage::fake('branding');
        $public->put('css/challenge.css', '');
        $public->put('css/custom.css', '');
        $file = 'logo_23445125123.png';
        $relative = 'storage/logos/'.$file;
        // Her kurulumun kendi logosundan bağımsız, 1 piksellik PNG.
        $public->put($relative, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $this->app->usePublicPath($public->path(''));
        config(['branding.logo' => $file]);

        $url = asset($relative).'?v='.$public->lastModified($relative);
        $this->assertSame($url, BrandLogo::url());
        $this->get('/challenge')->assertOk()->assertSee($url);
        $this->get('/login')->assertOk()->assertSee($url);
        $this->actingAs(User::find(1))->get('/admin')->assertOk()->assertSee($url);

        $public->put($relative, 'invalid');
        $this->assertNull(BrandLogo::url());
    }

    public function test_missing_or_invalid_logo_falls_back_to_text(): void
    {
        foreach (['missing-image.png', public_path('images/logo.png'), '../../images/logo.png', 'https://example.org/logo.png'] as $file) {
            config(['branding.logo' => $file]);
            $this->get('/challenge')->assertSee('<strong>Poyraz</strong>', false)->assertDontSee('storage/logos/');
        }
    }
}
