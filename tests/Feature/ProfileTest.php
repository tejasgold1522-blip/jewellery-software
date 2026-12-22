<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->user->update(['password' => 'old-secret-1']);
        $this->actingAs($this->user);
    }

    public function test_profile_needs_sign_in_and_is_linked_from_every_page(): void
    {
        $this->get(route('settings.index'))->assertOk()->assertSee(route('profile.edit'), false);
        $this->get(route('profile.edit'))->assertOk()->assertSee('My Profile')->assertSee('admin@jewelerp.in');
        auth()->logout();
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_details_change_and_email_needs_the_password(): void
    {
        $role = $this->user->role;
        $this->put(route('profile.update'), ['name' => 'New Name', 'email' => 'Admin@JewelERP.in', 'phone' => '9000000001', 'role' => 'artisan', 'salary' => 999999])
            ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->user->refresh();
        $this->assertSame(['New Name', '9000000001', $role], [$this->user->name, $this->user->phone, $this->user->role]);
        $this->assertNotEquals(999999, (float) $this->user->salary);

        $new = ['name' => 'New Name', 'email' => 'owner@example.test'];
        $this->put(route('profile.update'), $new)->assertSessionHasErrors('email_password');
        $this->assertSame('admin@jewelerp.in', $this->user->fresh()->email);
        $this->put(route('profile.update'), $new + ['email_password' => 'old-secret-1'])->assertSessionHasNoErrors();
        $this->assertSame('owner@example.test', $this->user->fresh()->email);

        $other = User::whereKeyNot($this->user->id)->firstOrFail();
        $this->put(route('profile.update'), ['name' => 'X', 'email' => $other->email, 'email_password' => 'old-secret-1'])->assertSessionHasErrors('email');
    }

    public function test_password_change(): void
    {
        $send = fn ($current, $new, $again = null) => $this->put(route('profile.password'), ['current_password' => $current, 'password' => $new, 'password_confirmation' => $again ?? $new]);
        $send('wrong', 'new-secret-1')->assertSessionHasErrors('current_password');
        $send('old-secret-1', 'short')->assertSessionHasErrors('password');
        $send('old-secret-1', 'new-secret-1', 'different-1')->assertSessionHasErrors('password');
        $send('old-secret-1', 'old-secret-1')->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('old-secret-1', $this->user->fresh()->password));

        // Signed-in sessions of this user elsewhere end; other users' sessions stay
        config(['session.driver' => 'database']);
        $other = User::whereKeyNot($this->user->id)->firstOrFail();
        foreach (['mine' => $this->user->id, 'theirs' => $other->id] as $id => $uid) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $uid, 'payload' => '', 'last_activity' => time()]);
        }
        $send('old-secret-1', 'new-secret-1')->assertRedirect(route('profile.edit'));
        $this->assertTrue(Hash::check('new-secret-1', $this->user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'mine']);
        $this->assertDatabaseHas('sessions', ['id' => 'theirs']);
    }
}
