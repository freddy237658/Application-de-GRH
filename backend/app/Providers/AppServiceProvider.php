<?php

namespace App\Providers;

use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(3)->by('email:'.mb_strtolower((string) $request->input('email'))));

        // Le lien de réinitialisation pointe vers l'interface React.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]));
    }
}
