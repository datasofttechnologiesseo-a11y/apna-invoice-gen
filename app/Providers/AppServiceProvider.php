<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\PlanService::class);
        // One bank matcher per request: it keeps what is already matched in
        // memory, and the bill settler works from the same copy.
        $this->app->scoped(\App\Services\BankReconciler::class);
        $this->app->scoped(\App\Services\BankSettlement::class);
        // Every email is written down for Admin, Emails.
        $this->app->extend('mail.manager', fn ($manager, $app) => new \App\Mail\Recording\RecordedMailManager($app));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // For every new password: sign-up, reset, change, website and app.
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(8)->rules([new \App\Rules\HardToGuess()]));

        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Support\OnePlace::class, 'signedIn']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, [\App\Support\OnePlace::class, 'signedOut']);

        // Search boxes: what the user types is matched literally. A plain
        // LIKE '%{$s}%' treated % and _ as wildcards, so searching "%" listed
        // every record. '!' is the escape character: unlike a backslash it
        // reads the same on MySQL (any SQL mode) and SQLite.
        \Illuminate\Database\Query\Builder::macro('whereLiteralLike', function (string $column, ?string $value, string $boolean = 'and') {
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $value) . '%';

            return $this->whereRaw($this->getGrammar()->wrap($column) . " LIKE ? ESCAPE '!'", [$pattern], $boolean);
        });
        \Illuminate\Database\Query\Builder::macro('orWhereLiteralLike', function (string $column, ?string $value) {
            return $this->whereLiteralLike($column, $value, 'or');
        });

        // Date rules name the other date the way the screens do: "Payment date
        // cannot be before 05 Dec 2026", not "before 2026-12-05". Another field
        // is named by its label, and "today" stays as it is.
        foreach (['after', 'after_or_equal', 'before', 'before_or_equal'] as $dateRule) {
            \Illuminate\Support\Facades\Validator::replacer($dateRule, function ($message, $attribute, $rule, $parameters, $validator) {
                $other = (string) ($parameters[0] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $other)) {
                    $other = \Illuminate\Support\Carbon::parse($other)->format('d M Y');
                } elseif (strtotime($other) === false) {
                    $other = lcfirst($validator->getDisplayableAttribute($other));
                }

                return str_replace(':date', $other, $message);
            });
        }

        // In production, pin every generated URL (route(), url(), signed links,
        // sitemap, canonicals) to the configured APP_URL origin regardless of
        // the incoming Host header. The request host is
        // chosen by the visitor or a CDN, so without this a request to www./apex/an IP
        // vhost would emit self-referencing canonicals on the wrong host and
        // split indexing signals. Left untouched in local/testing so dev on
        // :8123 and the test suite keep using the request host.
        if ($this->app->isProduction()) {
            URL::forceRootUrl(config('app.url'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }
    }
}
