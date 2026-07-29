<?php

namespace App\Providers\Filament;

use App\Http\Middleware\SetLocale;
use App\Services\SettingsService;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->login()
            ->brandName(fn () => app(SettingsService::class)->get('brand.product_name'))
            ->brandLogo(fn () => app(SettingsService::class)->get('brand.logo_light'))
            ->darkModeBrandLogo(fn () => app(SettingsService::class)->get('brand.logo_dark'))
            ->favicon(fn () => app(SettingsService::class)->get('brand.favicon'))
            ->colors(fn () => [
                'primary' => app(SettingsService::class)->get('brand.color_primary'),
                'secondary' => app(SettingsService::class)->get('brand.color_secondary'),
            ])
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: ! app()->environment('testing'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->userMenuItems([
                Action::make('locale.en')
                    ->label('English')
                    ->icon('heroicon-o-language')
                    ->url(fn () => route('locale.switch', 'en'))
                    ->visible(fn () => app()->getLocale() !== 'en'),
                Action::make('locale.ta')
                    ->label('தமிழ்')
                    ->icon('heroicon-o-language')
                    ->url(fn () => route('locale.switch', 'ta'))
                    ->visible(fn () => app()->getLocale() !== 'ta'),
            ])
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn () => app()->environment('testing') ? '' : Blade::render("@vite('resources/js/app.js')"),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SetLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
