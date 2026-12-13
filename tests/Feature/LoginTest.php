<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function enableSso(): void
    {
        config(['services.sso' => [
            'enabled' => true, 'auth_url' => 'https://auth.test', 'client_id' => 'plan',
            'client_secret' => 'secret', 'redirect_uri' => 'https://plan.test/auth/sso/callback', 'system_code' => 'plan',
        ]]);
    }

    public function test_login_goes_straight_to_sso_in_production(): void
    {
        $this->enableSso();
        $this->app['env'] = 'production';

        $this->get('/login')->assertRedirect(route('sso.redirect'));
    }

    public function test_login_page_stays_for_error_dev_and_unconfigured_sso(): void
    {
        $this->enableSso();
        $this->get('/login')->assertOk()->assertSee('Войти через auth.his.kz');

        $this->app['env'] = 'production';
        $this->withSession(['error' => 'Доступа к plan.his.kz нет.'])->get('/login')
            ->assertOk()->assertSee('Доступа к plan.his.kz нет.')->assertSee('Войти через auth.his.kz');

        config(['services.sso.enabled' => false]);
        $this->get('/login')->assertOk()->assertSee('не настроен');
    }

    public function test_logout_goes_to_auth_dashboard(): void
    {
        $this->enableSso();
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->actingAs(User::factory()->create())->post('/logout')
            ->assertRedirect('https://auth.test/logout?client_id=plan');
        $this->assertGuest();
    }

    public function test_logout_without_sso_returns_to_login(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
