<?php

namespace App\Providers;

use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Une seule organisation courante par requête (ou par job).
        $this->app->scoped(CurrentOrganization::class);
    }

    public function boot(): void
    {
        // Limites de l'étude architecturale (section Sécurité).
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('email:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(5)->by('ip:'.$request->ip()),
        ]);
        // Espace INNOVTECH : plus strict, et un plafond horaire par adresse IP.
        RateLimiter::for('platform-login', fn (Request $request) => [
            Limit::perMinute(5)->by('platform-email:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(5)->by('platform-ip:'.$request->ip()),
            Limit::perHour(20)->by('platform-ip-hour:'.$request->ip()),
        ]);
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(3)->by('email:'.mb_strtolower((string) $request->input('email'))));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(5)->by('ip:'.$request->ip()));
        RateLimiter::for('demo-request', fn (Request $request) => Limit::perHour(5)->by('ip:'.$request->ip()));
        RateLimiter::for('account-token', fn (Request $request) => Limit::perMinute(10)->by('ip:'.$request->ip()));
        RateLimiter::for('verification-email', fn (Request $request) => Limit::perMinutes(10, 3)->by('user:'.$request->user()?->getAuthIdentifier()));

        // L'administration n'utilise que la session Sanctum : aucun jeton « Bearer » n'est accepté
        // (le kiosque a son propre jeton d'appareil, sur ses propres routes).
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);

        // Kiosques : jumelage 5 essais par minute par adresse IP ; trafic normal par appareil.
        RateLimiter::for('kiosk-pair', fn (Request $request) => Limit::perMinute(5)->by('ip:'.$request->ip()));
        RateLimiter::for('kiosk', fn (Request $request) => Limit::perMinute(240)->by('device:'.$request->attributes->get('device')?->getKey()));

        // Règle unique de mot de passe pour toute l'application.
        Password::defaults(fn () => Password::min(10)->letters()->numbers()->max(255));

        // Le lien de réinitialisation pointe vers l'interface React.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]));
    }
}
