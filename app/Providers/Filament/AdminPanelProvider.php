<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Navigation\MenuItem;
use Filament\Enums\ThemeMode;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\CrmKanban;
use App\Filament\Pages\LanguagePreferences;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(\App\Filament\Pages\Auth\Login::class)
            ->colors([
                // The gold of the QAWAMIX mark (#F6D08A to #B58A41); 600 and up are dark enough for white text.
                'primary' => [
                    50 => '252, 248, 239', 100 => '249, 238, 216', 200 => '246, 223, 175', 300 => '246, 208, 138',
                    400 => '229, 190, 118', 500 => '213, 173, 102', 600 => '138, 101, 39', 700 => '117, 85, 31',
                    800 => '94, 68, 27', 900 => '77, 56, 24', 950 => '43, 30, 11',
                ],
                // Zinc is a true graphite; Slate tinted every dark surface navy.
                'gray' => Color::Zinc,
            ])
            ->defaultThemeMode(ThemeMode::Dark)
            ->font('Inter')
            ->brandName(fn (): string => __('auth_login.brand'))
            ->brandLogo(fn () => view('filament.admin-brand'))
            ->favicon(fn (): string => asset('qawamix-favicon.svg'))
            ->databaseNotifications()
            ->userMenuItems([
                MenuItem::make()
                    ->label(__('settings.language'))
                    ->icon('heroicon-o-language')
                    ->url(fn (): string => LanguagePreferences::getUrl()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
                CrmKanban::class,
                LanguagePreferences::class,
            ])
            ->plugins([
                \BezhanSalleh\FilamentShield\FilamentShieldPlugin::make()
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                \App\Http\Middleware\SetApplicationLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\SetUserLocale::class,
                \App\Http\Middleware\CheckSubscription::class,
            ])
            ->renderHook(
                'panels::head.end',
                fn() => view('filament.arabic-font'),
            )
            ->renderHook(
                'panels::head.end',
                fn() => view('filament.admin-chrome'),
            )
            ->renderHook(
                'panels::body.end',
                fn() => view('filament.payment-notification-listener'),
            )
            ->renderHook(
                'panels::page.start',
                fn() => view('filament.subscription-banner'),
            );
    }
}
