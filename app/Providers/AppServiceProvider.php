<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\Ticket;
use App\Policies\AnnouncementPolicy;
use App\Policies\TicketPolicy;
use App\Services\TicketActivityService;
use App\Support\HelpdeskAuth;
use App\Support\LocaleManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('helpdesk-login', function (Request $request): array {
            $input = $request->input('username');
            $username = is_string($input) ? mb_strtolower(trim(substr($input, 0, 1024))) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(30)->by('ip:'.$ip),
                Limit::perMinute(5)->by('account:'.hash('sha256', $ip."\0".$username)),
            ];
        });

        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);

        View::composer('layouts.admin', function ($view): void {
            $currentUser = app(HelpdeskAuth::class)->user();
            $localeManager = app(LocaleManager::class);

            $view->with([
                'canManageAnnouncements' => app(AnnouncementPolicy::class)->manage($currentUser),
                'currentUser' => $currentUser,
                'currentLocale' => app()->getLocale(),
                'supportedLocales' => $localeManager->supportedLocales(),
                'unreadTicketActivityCount' => $currentUser !== null
                    ? app(TicketActivityService::class)->unreadActivityCountForUser($currentUser)
                    : 0,
            ]);
        });
    }
}
