<?php

namespace Tests\Feature\Tenancy;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Throwaway model used only to prove the tenancy rules.
 */
class TenantNote extends Model
{
    use BelongsToBusiness;

    protected $table = 'tenant_notes';

    protected $guarded = [];
}

class BusinessScopeTest extends TestCase
{
    use RefreshDatabase;

    private Business $a;

    private Business $b;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenant_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->string('body');
            $table->timestamps();
        });

        $this->a = Business::create(['name' => 'A', 'slug' => 'a', 'status' => BusinessStatus::Active]);
        $this->b = Business::create(['name' => 'B', 'slug' => 'b', 'status' => BusinessStatus::Active]);

        $context = app(TenantContext::class);
        $context->runAs($this->a, fn () => TenantNote::create(['body' => 'note of A']));
        $context->runAs($this->b, fn () => TenantNote::create(['body' => 'note of B']));
    }

    public function test_queries_only_return_the_current_business_rows(): void
    {
        $context = app(TenantContext::class);

        $this->assertSame(
            ['note of A'],
            $context->runAs($this->a, fn () => TenantNote::pluck('body')->all()),
        );
        $this->assertSame(
            ['note of B'],
            $context->runAs($this->b, fn () => TenantNote::pluck('body')->all()),
        );
    }

    public function test_business_id_is_set_automatically_on_create(): void
    {
        $note = app(TenantContext::class)->runAs(
            $this->a,
            fn () => TenantNote::create(['body' => 'another']),
        );

        $this->assertSame($this->a->id, $note->business_id);
    }

    public function test_without_a_tenant_nothing_is_returned(): void
    {
        $this->assertSame(0, TenantNote::count());
    }

    public function test_without_tenancy_sees_every_business(): void
    {
        $count = app(TenantContext::class)->withoutTenancy(fn () => TenantNote::count());

        $this->assertSame(2, $count);
    }

    public function test_creating_without_a_tenant_is_refused(): void
    {
        $this->expectException(TenantViolationException::class);

        TenantNote::create(['body' => 'orphan']);
    }

    public function test_writing_into_another_business_is_refused(): void
    {
        $this->expectException(TenantViolationException::class);

        app(TenantContext::class)->runAs(
            $this->a,
            fn () => TenantNote::create(['body' => 'sneaky', 'business_id' => $this->b->id]),
        );
    }
}
