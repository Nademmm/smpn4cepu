<?php

namespace App\Providers\Filament;

use App\Filament\GlobalSearch\SmartGlobalSearchProvider;
use App\Http\Middleware\FilamentAuthenticate;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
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
            ->profile()
            ->homeUrl('/')
            ->brandName('SMP Negeri 4 Cepu')
            ->favicon(asset('images/logo.png'))
            ->spa()
            ->spaUrlExceptions(fn (): array => [
                url('/'),
                url('/login'),
                url('/belajar/*'),
                url('/berita*'),
                url('/profil*'),
                url('/kontak*'),
                url('/unduhan*'),
                url('/pilketos*'),
                url('/admin/books/barcode-print*'),
                url('/admin/books/*/barcode-svg'),
                url('/admin/book-copies/*/barcode-svg'),
            ])
            ->sidebarCollapsibleOnDesktop()
            ->navigationItems([
                NavigationItem::make('Lihat Website')
                    ->url('/', shouldOpenInNewTab: false)
                    ->icon('heroicon-o-globe-alt')
                    ->sort(-1),
            ])
            ->userMenuItems([
                MenuItem::make()
                    ->label('Lihat Website Utama')
                    ->url('/')
                    ->icon('heroicon-o-globe-alt'),
            ])
            ->globalSearch(SmartGlobalSearchProvider::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix('Ctrl+K')
            ->globalSearchDebounce('300ms')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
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
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
            ])
            ->renderHook(
                \Filament\View\PanelsRenderHook::STYLES_AFTER,
                fn () => view('filament.custom-styles'),
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn () => view('filament.topbar-home-button'),
            )
            ->renderHook(
                \Filament\View\PanelsRenderHook::BODY_END,
                fn () => view('filament.circulation-scanner-scripts'),
            )
            ->authMiddleware([
                FilamentAuthenticate::class,
            ]);
    }
}
