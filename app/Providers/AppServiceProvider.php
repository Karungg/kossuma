<?php

namespace App\Providers;

use App\Contracts\Blog\BlogServiceInterface;
use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Category\CategoryServiceInterface;
use App\Contracts\Chat\ChatServiceInterface;
use App\Contracts\Customer\CustomerAddressServiceInterface;
use App\Contracts\Customer\CustomerProfileServiceInterface;
use App\Contracts\Dashboard\AdminDashboardServiceInterface;
use App\Contracts\Location\GeocodingServiceInterface;
use App\Contracts\Notification\NotificationServiceInterface;
use App\Contracts\OfficeSetting\OfficeSettingServiceInterface;
use App\Contracts\Order\AdminOrderServiceInterface;
use App\Contracts\Order\CustomerOrderServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Contracts\Product\ProductServiceInterface;
use App\Contracts\Promotion\PricingEngineServiceInterface;
use App\Contracts\Promotion\ScheduledDiscountServiceInterface;
use App\Contracts\Promotion\VoucherServiceInterface;
use App\Contracts\Report\AdminReportServiceInterface;
use App\Contracts\ReturnOrder\ReturnOrderServiceInterface;
use App\Contracts\Review\AdminReviewServiceInterface;
use App\Contracts\Shipping\ShippingServiceInterface;
use App\Listeners\Cart\MergeGuestCartOnLogin;
use App\Services\Blog\BlogService;
use App\Services\Cart\CartService;
use App\Services\Category\CategoryService;
use App\Services\Chat\ChatService;
use App\Services\Customer\CustomerAddressService;
use App\Services\Customer\CustomerProfileService;
use App\Services\Dashboard\AdminDashboardService;
use App\Services\Location\NominatimGeocodingService;
use App\Services\Notification\NotificationService;
use App\Services\OfficeSetting\OfficeSettingService;
use App\Services\Order\AdminOrderService;
use App\Services\Order\CustomerOrderService;
use App\Services\Payment\CheckoutService;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Product\ProductService;
use App\Services\Promotion\PricingEngineService;
use App\Services\Promotion\ScheduledDiscountService;
use App\Services\Promotion\VoucherService;
use App\Services\Report\AdminReportService;
use App\Services\ReturnOrder\ReturnOrderService;
use App\Services\Review\AdminReviewService;
use App\Services\Shipping\ShippingGatewayManager;
use App\Services\Shipping\ShippingService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AdminDashboardServiceInterface::class, AdminDashboardService::class);
        $this->app->bind(AdminOrderServiceInterface::class, AdminOrderService::class);
        $this->app->bind(AdminReportServiceInterface::class, AdminReportService::class);
        $this->app->bind(AdminReviewServiceInterface::class, AdminReviewService::class);
        $this->app->bind(BlogServiceInterface::class, BlogService::class);
        $this->app->bind(CartServiceInterface::class, CartService::class);
        $this->app->bind(CategoryServiceInterface::class, CategoryService::class);
        $this->app->bind(ChatServiceInterface::class, ChatService::class);
        $this->app->bind(CustomerAddressServiceInterface::class, CustomerAddressService::class);
        $this->app->bind(CustomerOrderServiceInterface::class, CustomerOrderService::class);
        $this->app->bind(CustomerProfileServiceInterface::class, CustomerProfileService::class);
        $this->app->bind(CheckoutServiceInterface::class, CheckoutService::class);
        $this->app->singleton(PaymentGatewayManager::class);
        $this->app->bind(GeocodingServiceInterface::class, NominatimGeocodingService::class);
        $this->app->bind(NotificationServiceInterface::class, NotificationService::class);
        $this->app->bind(OfficeSettingServiceInterface::class, OfficeSettingService::class);
        $this->app->bind(PricingEngineServiceInterface::class, PricingEngineService::class);
        $this->app->bind(ProductServiceInterface::class, ProductService::class);
        $this->app->bind(ReturnOrderServiceInterface::class, ReturnOrderService::class);
        $this->app->bind(ScheduledDiscountServiceInterface::class, ScheduledDiscountService::class);
        $this->app->singleton(ShippingGatewayManager::class);
        $this->app->bind(ShippingServiceInterface::class, ShippingService::class);
        $this->app->bind(VoucherServiceInterface::class, VoucherService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $this->configureDefaults();
        Event::listen(Login::class, MergeGuestCartOnLogin::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
