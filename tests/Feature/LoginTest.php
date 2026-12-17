<?php

namespace Tests\Feature;

use App\Models\User;
use His\Audit\Models\AuditLog;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function enableSso(): void
    {
        config([
            'sso.enabled' => true, 'sso.auth_url' => 'https://auth.test', 'sso.client_id' => 'plan',
            'sso.client_secret' => 'secret', 'sso.redirect_uri' => 'https://plan.test/auth/sso/callback', 'sso.system_code' => 'plan',
        ]);
    }

    public function test_sso_login_is_audited_and_stamps_last_login(): void
    {
        $this->enableSso();
        Http::fake([
            'auth.test/api/sync/*' => Http::response(['success' => true]),
            'auth.test/oauth/token' => Http::response(['access_token' => 'tok']),
            'auth.test/oauth/userinfo' => Http::response(['sub' => 7, 'iin' => '900101300123']),
            'auth.test/api/mappings' => Http::response(['success' => true]),
        ]);
        $user = User::factory()->create(['iin' => '900101300123']);

        $this->withSession(['sso_state' => 'rp.abc', 'sso_verifier' => 'v'])
            ->get('/auth/sso/callback?code=c&state=rp.abc')->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditLog::where(['subject_type' => 'auth', 'action' => 'login', 'user_id' => $user->id])->exists());
    }

    public function test_denied_login_is_audited(): void
    {
        $this->enableSso();
        Http::fake([
            'auth.test/oauth/token' => Http::response(['access_token' => 'tok']),
            'auth.test/oauth/userinfo' => Http::response(['sub' => 7, 'iin' => '900101300999']),
        ]);

        $this->withSession(['sso_state' => 'rp.abc'])
            ->get('/auth/sso/callback?code=c&state=rp.abc')
            ->assertRedirect(route('login'))->assertSessionHas('error', 'Доступа к '.config('app.name').' нет. Обратитесь к администратору системы.');

        $this->assertGuest();
        $log = AuditLog::where(['subject_type' => 'auth', 'action' => 'login_denied'])->first();
        // ИИН в журнал – только маской (his/audit).
        $this->assertSame('***', $log->changes['iin']);
    }

    public function test_dev_login_shows_roles_and_is_audited(): void
    {
        $user = User::factory()->create(['name' => 'Петров П.П.']);

        $this->get('/login')->assertOk()->assertSee('Петров П.П. – '.$user->role->label());
        $this->post('/login/dev', ['user_id' => $user->id])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditLog::where(['action' => 'login', 'user_id' => $user->id])->exists());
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

        config(['sso.enabled' => false]);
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
