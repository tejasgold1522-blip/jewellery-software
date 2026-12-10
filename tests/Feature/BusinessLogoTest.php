<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessLogoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    /** A real 1×1 PNG (no GD needed). */
    private function png(string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));
    }

    private function save(array $extra = [])
    {
        return $this->post(route('settings.update'), $extra + ['business_name' => 'Shree Ganesh Jewels']);
    }

    public function test_logo_upload_shows_in_menu_login_and_gst_prints(): void
    {
        $this->save(['logo' => $this->png('logo.png')])->assertSessionHas('success');

        $path = Setting::get('logo_path');
        $this->assertStringStartsWith('branding/', $path);
        Storage::disk('public')->assertExists($path);

        $this->get(route('settings.index'))->assertOk()->assertSee('storage/' . $path, false)->assertSee('Remove logo');
        $this->get(route('dashboard'))->assertOk()->assertSee('storage/' . $path, false);

        // GST tax invoice from Fast Billing carries the logo
        $this->post(route('quick.store'), [
            'is_gst' => 1, 'gst_type' => 'intra', 'payment_method' => 'cash', 'paid_amount' => 0,
            'items' => [['metal_type' => 'Gold', 'purity' => '22K', 'weight' => 1, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 0]],
        ]);
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee('storage/' . $path, false);

        // Brand tagline under the shop name on both GST invoice layouts
        Setting::set('tagline', 'By. Test & Sons');
        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee('By. Test &amp; Sons', false);
        $this->get(route('pos.invoice', ['invoice' => $invoice->id, 'format' => 'a4']))->assertOk()
            ->assertSee('By. Test &amp; Sons', false)->assertSee('storage/' . $path, false);

        // Login page (signed out)
        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee('storage/' . $path, false);
    }

    public function test_estimates_never_show_the_logo(): void
    {
        $this->save(['logo' => $this->png('logo.png')]);
        $this->post(route('quick.store'), [
            'is_gst' => 0, 'payment_method' => 'cash', 'paid_amount' => 0,
            'items' => [['metal_type' => 'Gold', 'purity' => '22K', 'weight' => 1, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 0]],
        ]);
        $estimate = \App\Models\Invoice::allBooks()->latest('id')->firstOrFail();
        $this->get(route('quick.print', $estimate->id))->assertOk()->assertDontSee('storage/branding', false);
    }

    public function test_new_logo_replaces_old_and_remove_clears_it(): void
    {
        $this->save(['logo' => $this->png('one.png')]);
        $first = Setting::get('logo_path');
        $this->save(['logo' => $this->png('two.png')]);
        $second = Setting::get('logo_path');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);

        // Saving other settings keeps the logo
        $this->save();
        $this->assertSame($second, Setting::get('logo_path'));

        $this->save(['remove_logo' => 1]);
        $this->assertSame('', (string) Setting::get('logo_path'));
        Storage::disk('public')->assertMissing($second);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('storage/branding', false);
    }

    public function test_only_pictures_are_accepted(): void
    {
        $this->save(['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->save(['logo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHasErrors('logo');
        $this->save(['logo' => $this->png('huge.png')->size(3000)])->assertSessionHasErrors('logo');
        $this->assertNull(Setting::get('logo_path'));
    }
}
