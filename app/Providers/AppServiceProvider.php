<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        View::composer('*', function ($view) {
            // Looked up once per request (the composer also runs for every partial)
            $attrs = request()->attributes;
            if (!$attrs->has('branding')) {
                $branding = ['businessName' => 'JewelERP', 'businessTagline' => 'Jewellery Suite', 'businessLogo' => null];
                try {
                    if (Schema::hasTable('settings')) {
                        $branding['businessName'] = Setting::get('business_name', 'JewelERP') ?: 'JewelERP';
                        $branding['businessTagline'] = Setting::get('tagline', 'Jewellery Suite') ?: 'Jewellery Suite';
                        $branding['businessLogo'] = \App\Http\Controllers\SettingsController::logoUrl();
                    }
                } catch (\Throwable) {
                    // fallback to defaults
                }
                $attrs->set('branding', $branding);
            }

            $view->with($attrs->get('branding'));
        });
    }
}
