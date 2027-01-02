<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KarigarQuickAddTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(\App\Models\NonGstAccount::firstOrFail(), 'nongst');     // the karigar page is in the private book
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_karigar_is_added_with_name_mobile_and_work_only(): void
    {
        $this->from(route('admin.staff'))
            ->post(route('orders.karigars.store'), ['name' => 'Mahesh Setter', 'phone' => '9000011111', 'specialization' => 'Stone setting'])
            ->assertRedirect(route('admin.staff'))->assertSessionHasNoErrors();

        $k = User::where('phone', '9000011111')->firstOrFail();
        $this->assertSame('artisan', $k->role);
        $this->assertSame('Stone setting', $k->specialization);

        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('Mahesh Setter')->assertSee('Stone setting')->assertSee('Add karigar');
        $this->get(route('workshop.index'))->assertOk()->assertSee('Add karigar')->assertSee('Mahesh Setter (Stone setting)');
        $this->get(route('admin.staff'))->assertOk()->assertSee('Add karigar');
    }

    public function test_mobile_is_checked_and_details_can_be_edited(): void
    {
        $this->post(route('orders.karigars.store'), ['name' => 'A', 'phone' => '12345'])->assertSessionHasErrorsIn('karigar', 'phone');
        $this->post(route('orders.karigars.store'), ['name' => '', 'phone' => '9000011111'])->assertSessionHasErrorsIn('karigar', 'name');

        $this->post(route('orders.karigars.store'), ['name' => 'Ravi', 'phone' => '9000022222']);
        $this->post(route('orders.karigars.store'), ['name' => 'Ravi 2', 'phone' => '9000022222'])->assertSessionHasErrorsIn('karigar', 'phone');
        $this->assertSame(1, User::where('phone', '9000022222')->count());

        $k = User::where('phone', '9000022222')->firstOrFail();
        $this->put(route('nongst.orders.karigars.update', $k->id), ['name' => 'Ravi Kumar', 'phone' => '9000022223', 'specialization' => 'Chain making'])
            ->assertSessionHasNoErrors();
        $k->refresh();
        $this->assertSame(['Ravi Kumar', '9000022223', 'Chain making'], [$k->name, $k->phone, $k->specialization]);

        // Only karigars can be edited here
        $admin = User::where('email', 'admin@jewelerp.in')->first();
        $this->put(route('nongst.orders.karigars.update', $admin->id), ['name' => 'X', 'phone' => '9000033333'])->assertNotFound();
    }
}
