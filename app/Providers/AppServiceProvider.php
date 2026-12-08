<?php

namespace App\Providers;

use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Distribution;
use App\Models\Expense;
use App\Models\Fabric;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionStage;
use App\Models\Purchase;
use App\Models\Recovery;
use App\Models\Representative;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Settlement;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Models\Village;
use App\Observers\AuditObserver;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: a fresh, empty tenant context for every request and queued job.
        $this->app->scoped(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 5 login attempts per minute for the same login name from the same address.
        // A steady ceiling per signed-in person (or address) so one runaway
        // client cannot slow the service down for everyone else.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(240)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->input('login')).'|'.$request->ip(),
            );
        });

        // Same limit for the platform dashboard's sign-in page.
        RateLimiter::for('platform-login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->input('login')).'|'.$request->ip(),
            );
        });

        // The platform super admin is a flag on the user, not a role: it has no
        // business, so there is no team to hold a role in. Returning null for
        // everyone else lets the normal permission and policy checks decide.
        Gate::before(fn (User $user): ?bool => $user->is_super_admin ? true : null);

        // Audit trail for business records (only written when the business has it on).
        foreach ([
            Sale::class,
            SaleReturn::class,
            Recovery::class,
            Settlement::class,
            Expense::class,
            Distribution::class,
            Purchase::class,
            SupplierPayment::class,
            SupplierReturn::class,
            ProductionBatch::class,
            ProductionStage::class,
            Customer::class,
            Representative::class,
            Product::class,
            Supplier::class,
            Fabric::class,
            Village::class,
            CommissionRule::class,
            StockMovement::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }

        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }
}
