<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        // Вход один – сразу на auth.his.kz. Страница остается для dev-входа и для
        // ошибки входа: при ошибке редирект снова на SSO дал бы цикл.
        if (self::ssoOnly() && ! session()->has('error')) {
            return redirect()->route('sso.redirect');
        }

        return view('auth.login', [
            'ssoEnabled' => self::ssoEnabled(),
            'devUsers' => self::devLoginAllowed() ? User::where('is_active', true)->orderBy('name')->get() : collect(),
        ]);
    }

    /** Вход без SSO – только в локальной разработке. */
    public function dev(Request $request): RedirectResponse
    {
        abort_unless(self::devLoginAllowed(), 404);

        $user = User::where('is_active', true)->findOrFail($request->integer('user_id'));
        SsoController::login($request, $user);

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::auth('logout', Auth::id());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Выход и на auth.his.kz: при нескольких системах он закроет только эту и покажет
        // список систем, при одной – выйдет совсем. Свой /login вернул бы человека обратно.
        if (self::ssoOnly()) {
            return redirect()->away(config('services.sso.auth_url').'/logout?'.http_build_query([
                'client_id' => config('services.sso.client_id'),
            ]));
        }

        return redirect()->route('login');
    }

    public static function ssoEnabled(): bool
    {
        return config('services.sso.enabled') && config('services.sso.client_id');
    }

    /** Боевой режим: вход только через auth.his.kz. */
    public static function ssoOnly(): bool
    {
        return self::ssoEnabled() && ! self::devLoginAllowed();
    }

    public static function devLoginAllowed(): bool
    {
        return app()->environment('local', 'testing');
    }
}
