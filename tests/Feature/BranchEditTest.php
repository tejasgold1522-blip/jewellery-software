<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_branch_can_be_edited(): void
    {
        $b = Branch::where('is_head_office', false)->firstOrFail();

        $this->put(route('admin.branches.update', $b), [
            'name' => 'Khoneti Andheri', 'code' => 'and-01', 'phone' => '9000000000', 'city' => 'Mumbai',
            'state' => 'Maharashtra', 'gstin' => '27abcde1234f1z5', 'address' => 'Shop 4, Andheri West', 'is_active' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $b->refresh();
        $this->assertSame('Khoneti Andheri', $b->name);
        $this->assertSame('AND-01', $b->code);
        $this->assertSame('27ABCDE1234F1Z5', $b->gstin);
        $this->assertFalse($b->is_head_office);

        $this->get(route('admin.branches'))->assertOk()->assertSee('Khoneti Andheri')->assertSee('Edit')->assertSee('Make head office');
    }

    public function test_code_must_stay_unique(): void
    {
        [$a, $b] = Branch::orderBy('id')->take(2)->get();
        $this->put(route('admin.branches.update', $b), ['name' => $b->name, 'code' => $a->code, 'is_active' => 1])
            ->assertSessionHasErrors('code');
    }

    public function test_head_office_can_be_changed_and_only_one_exists(): void
    {
        $old = Branch::where('is_head_office', true)->firstOrFail();
        $new = Branch::where('is_head_office', false)->firstOrFail();

        $this->post(route('admin.branches.headoffice', $new))->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($new->fresh()->is_head_office);
        $this->assertFalse($old->fresh()->is_head_office);
        $this->assertSame(1, Branch::where('is_head_office', true)->count());
        $this->assertSame($new->id, Branch::main()->id);

        // Old head office can now be deleted; the new one can't, nor be made inactive
        $this->put(route('admin.branches.update', $new), ['name' => $new->name, 'code' => $new->code, 'is_active' => 0])
            ->assertSessionHasErrors('branch');
        $this->delete(route('admin.branches.destroy', $new))->assertSessionHasErrors('branch');

        // Edit form can also switch it back
        $this->put(route('admin.branches.update', $old), ['name' => $old->name, 'code' => $old->code, 'is_active' => 1, 'make_head_office' => 1]);
        $this->assertTrue($old->fresh()->is_head_office);
        $this->assertSame(1, Branch::where('is_head_office', true)->count());
    }
    public function test_branch_with_bills_or_stock_cannot_be_deleted(): void
    {
        $hq = Branch::where('is_head_office', true)->firstOrFail();
        $other = Branch::where('is_head_office', false)->firstOrFail();
        // Move head office away so the old one (which holds the seeded bills and stock) becomes deletable in principle
        $this->post(route('admin.branches.headoffice', $other));
        $invoices = \App\Models\Invoice::allBooks()->where('branch_id', $hq->id)->count();
        $this->assertGreaterThan(0, $invoices);

        $this->delete(route('admin.branches.destroy', $hq))->assertSessionHasErrors('branch');
        $this->assertNotNull($hq->fresh());
        $this->assertSame($invoices, \App\Models\Invoice::allBooks()->where('branch_id', $hq->id)->count());
    }

    public function test_empty_branch_deletes_and_its_staff_move_to_head_office(): void
    {
        $empty = Branch::create(['name' => 'Pop-up stall', 'code' => 'POP-1', 'state' => 'Maharashtra']);
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $admin->update(['branch_id' => $empty->id]);
        $this->actingAs($admin->fresh());

        $this->delete(route('admin.branches.destroy', $empty))->assertRedirect()->assertSessionHas('success');
        $this->assertNull(Branch::find($empty->id));
        $this->assertSame(Branch::main()->id, $admin->fresh()->branch_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'delete', 'description' => 'Deleted branch Pop-up stall', 'branch_id' => null]);
    }
}
