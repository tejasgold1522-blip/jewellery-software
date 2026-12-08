<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\GoldScheme;
use App\Models\User;
use App\Support\Barcode128;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoldSchemeCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    private function enroll(array $extra = [])
    {
        return $this->post(route('schemes.store'), $extra + [
            'branch_id' => Branch::first()->id,
            'new_customer_name' => 'Scheme Member',
            'new_customer_phone' => '9777700001',
            'scheme_name' => 'Jewel Dhan 11+1 Plan',
            'monthly_amount' => 2000,
            'duration_months' => 11,
            'bonus_amount' => 2000,
            'start_date' => '2026-12-08',
            'collect_first' => 1,
            'method' => 'cash',
        ]);
    }

    public function test_code128_table_is_complete_and_valid(): void
    {
        $this->assertCount(107, Barcode128::PATTERNS);
        $this->assertCount(107, array_unique(Barcode128::PATTERNS));
        foreach (Barcode128::PATTERNS as $i => $p) {
            $this->assertSame($i === 106 ? 13 : 11, array_sum(str_split($p)), "pattern {$i}");
        }
        // "PJJ123C": (104 + 48·1 + 42·2 + 42·3 + 17·4 + 18·5 + 19·6 + 35·7) mod 103 = 879 mod 103 = 55
        $codes = Barcode128::codes('PJJ123C');
        $this->assertSame([104, 48, 42, 42, 17, 18, 19, 35, 55, 106], $codes);
    }

    public function test_enrolling_a_new_customer_prints_a_barcode_card(): void
    {
        $response = $this->enroll();

        $scheme = GoldScheme::latest('id')->firstOrFail();
        $response->assertRedirect(route('schemes.label', ['scheme' => $scheme, 'autoprint' => 1]));

        // Sticker: barcode + number only, sized for the label printer
        $this->get(route('schemes.label', $scheme))->assertOk()
            ->assertSee('size: 50mm 25mm', false)
            ->assertSee('aria-label="' . $scheme->scheme_no . '"', false)
            ->assertDontSee('Scheme Member')
            ->assertDontSee('FULL BENEFIT');
        $this->get(route('schemes.label', ['scheme' => $scheme, 'size' => '38x25']))->assertSee('size: 38mm 25mm', false);
        $this->get(route('schemes.label', ['scheme' => $scheme, 'size' => 'junk']))->assertSee('size: 50mm 25mm', false);
        $this->assertMatchesRegularExpression('/^SCH-2026-\d{4}$/', $scheme->scheme_no);
        $this->assertSame('Scheme Member', Customer::where('phone', '9777700001')->value('name'));
        $this->assertEquals(2000, $scheme->total_paid);
        $this->assertSame('2027-11-08', $scheme->maturity_date->toDateString());

        $this->get(route('schemes.card', $scheme))->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('aria-label="' . $scheme->scheme_no . '"', false)
            ->assertSee('FULL BENEFIT AFTER 11 MONTHS')
            ->assertSee('08-11-2027');
    }

    public function test_scanning_the_card_opens_the_scheme(): void
    {
        $this->enroll();
        $scheme = GoldScheme::latest('id')->firstOrFail();

        $this->get(route('schemes.scan', ['code' => strtolower($scheme->scheme_no)]))->assertRedirect(route('schemes.show', $scheme));
        $this->get(route('schemes.scan', ['code' => '9777700001']))->assertRedirect(route('schemes.show', $scheme));
        $this->get(route('schemes.scan', ['code' => 'NOPE']))->assertRedirect(route('schemes.index', ['q' => 'NOPE']));

        $this->get(route('schemes.show', $scheme))->assertOk()->assertSee('#2 of 11')->assertSee('Collect ₹2,000', false);
    }

    public function test_each_collection_prints_receipt_with_paid_remaining_and_maturity(): void
    {
        $this->enroll();
        $scheme = GoldScheme::latest('id')->firstOrFail();

        $response = $this->post(route('schemes.collect', $scheme), ['method' => 'upi']);
        $inst = $scheme->installments()->where('installment_no', 2)->firstOrFail();
        $response->assertRedirect(route('schemes.receipt', ['installment' => $inst, 'autoprint' => 1]));
        $this->assertSame('paid', $inst->status);
        $this->assertSame('upi', $inst->method);
        $this->assertStringStartsWith('SR-', $inst->receipt_no);

        $this->get(route('schemes.receipt', $inst))->assertOk()
            ->assertSee('AMOUNT RECEIVED - SUCCESSFULLY')
            ->assertSee('2 of 11')
            ->assertSee('₹4,000.00', false)   // total paid
            ->assertSee('₹18,000.00', false)  // remaining 9 × 2,000
            ->assertSee('08-11-2027');

        for ($i = 3; $i <= 11; $i++) {
            $this->post(route('schemes.collect', $scheme))->assertRedirect();
        }
        $scheme->refresh();
        $this->assertSame('matured', $scheme->status);
        $this->assertEquals(22000, $scheme->total_paid);
        $last = $scheme->installments()->where('installment_no', 11)->firstOrFail();
        $this->get(route('schemes.receipt', $last))->assertOk()->assertSee('ALL 11 MONTHS PAID')->assertSee('₹24,000.00', false);

        // Nothing left to collect
        $this->post(route('schemes.collect', $scheme))->assertSessionHas('info');
    }
}
