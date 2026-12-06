<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $host = request()->getHost();

        if (
            app()->environment('production')
            || str_contains($host, 'poliwangi.ac.id')
            || str_contains($host, 'ngrok')
            || request()->header('x-forwarded-proto') === 'https'
        ) {
            URL::forceScheme('https');
        }

        if (app()->environment('production') || str_contains($host, 'poliwangi.ac.id')) {
            URL::forceRootUrl(config('app.url'));
        }

        // Fallback baca token dari header X-Auth-Token jika Authorization di-strip oleh proxy/Apache
        Sanctum::getAccessTokenFromRequestUsing(function (Request $request): ?string {
            $token = $request->bearerToken();

            if (!is_string($token) || $token === '') {
                $fallback = $request->header('X-Auth-Token');
                if (is_string($fallback) && $fallback !== '') {
                    $token = str_starts_with(strtolower($fallback), 'bearer ')
                        ? trim(substr($fallback, 7))
                        : trim($fallback);
                }
            }

            if (!is_string($token) || $token === '') {
                return null;
            }

            if (str_contains($token, '|')) {
                [$id, $plainTextToken] = explode('|', $token, 2);

                return ctype_digit($id) && $plainTextToken !== '' ? $token : null;
            }

            return $token;
        });
    }
}
