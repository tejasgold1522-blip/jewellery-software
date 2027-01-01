<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomOrder;
use App\Models\Invoice;
use App\Models\Phone;
use App\Models\PhoneEntry;
use App\Models\User;
use App\Services\PhoneSync\Envelope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PhoneSyncTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = 'test-device-0000-0001';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private string $key = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function raw(string $url, array $body)
    {
        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
    }

    private function pairPhone(): void
    {
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->post(route('phone.pairing'))->assertRedirect();
        $code = Cache::get('phone_pairing')['code'];
        $this->get(route('phone.index'))->assertOk()->assertSee(substr($code, 0, 5) . '-' . substr($code, 5));
        Auth::logout();

        $k = Envelope::pairingKey(strtolower(substr($code, 0, 5)) . ' ' . substr($code, 5), self::DEVICE);
        $m = Envelope::seal(['name' => 'Shop phone', 'version' => '1.0'], $k, 'pair|>|' . self::DEVICE);
        $r = $this->raw('/phone/pair', ['d' => self::DEVICE] + $m)->assertOk()->json();
        $this->key = base64_decode(Envelope::open($r['iv'], $r['ct'], $k, 'pair|<|' . self::DEVICE . '|' . $m['iv'])['secret']);
        $this->assertSame(32, strlen($this->key));
    }

    private function sync(array $data): array
    {
        $m = Envelope::seal($data, $this->key, 'sync|>|' . self::DEVICE);
        $r = $this->raw('/phone/sync', ['d' => self::DEVICE] + $m)->assertOk()->json();

        return Envelope::open($r['iv'], $r['ct'], $this->key, 'sync|<|' . self::DEVICE . '|' . $m['iv']);
    }

    private function entry(string $type, array $payload, ?string $local = null, ?int $at = null): array
    {
        return ['uuid' => (string) Str::uuid(), 'type' => $type, 'local' => $local, 'at' => $at ?? now()->getTimestampMs(), 'payload' => $payload];
    }

    private function send(array $entry): array
    {
        return $this->sync(['entries' => [$entry]])['results'][0];
    }

    private function orderPayload(array $extra = []): array
    {
        return $extra + ['customer_phone' => '9888811111', 'customer_name' => 'Phone Customer', 'metal_type' => 'Gold', 'purity' => '22K',
            'items' => [['name' => 'Ring', 'weight' => 5], ['name' => 'Chain', 'weight' => 10, 'notes' => 'Rope']], 'locked_rate' => 7000, 'rate_type' => 'fixed',
            'wastage_type' => 'pct', 'wastage_pct' => 8, 'making_charge_type' => 'fixed', 'making_charge' => 500, 'estimated_amount' => 113900, 'advance' => 20000, 'method' => 'upi'];
    }

    public function test_full_order_and_karigar_flow_from_the_phone(): void
    {
        $this->pairPhone();
        $at = now()->subDays(2);
        $create = $this->entry('order.create', $this->orderPayload(['photos' => ['data:image/png;base64,' . self::PNG]]), 'local-order-1', $at->getTimestampMs());
        $res = $this->sync(['entries' => [
            $create,
            $this->entry('karigar.create', ['name' => 'Phone Karigar', 'phone' => '9777711111', 'specialization' => 'Chain making'], 'local-kar-1'),
            $this->entry('order.pay', ['order' => 'local-order-1', 'amount' => 5000, 'method' => 'cash']),
            $this->entry('order.assign', ['order' => 'local-order-1', 'karigar' => 'local-kar-1', 'item' => 'all']),
            $this->entry('order.metal', ['order' => 'local-order-1', 'move_karigar' => 'local-kar-1', 'type' => 'issue', 'move_metal' => 'Gold', 'move_weight' => 15, 'move_purity' => 91.6]),
            $this->entry('order.metal', ['order' => 'local-order-1', 'move_karigar' => 'local-kar-1', 'type' => 'receive', 'move_metal' => 'Gold', 'move_weight' => 14.5, 'move_purity' => 91.6, 'move_wastage_type' => 'fixed', 'move_wastage_g' => 0.5, 'move_labour' => 300]),
            $this->entry('order.hallmark', ['order' => 'local-order-1']),
            $this->entry('order.hallmark_back', ['order' => 'local-order-1', 'huid' => 'AB12CD']),
        ], 'snapshot' => true]);
        $this->assertSame(array_fill(0, 8, 'done'), array_column($res['results'], 'status'), json_encode($res['results']));

        $order = CustomOrder::with(['payments', 'metalMoves'])->findOrFail($res['results'][0]['result']['id']);
        $this->assertSame($order->order_no, $res['results'][0]['result']['no']);
        $this->assertEquals([25000, 'ready', 'AB12CD', 15], [$order->advance_paid, $order->status, $order->huid, $order->estimated_weight]);
        $this->assertSame($at->toDateString(), $order->created_at->toDateString());
        $this->assertSame($at->toDateString(), $order->payments->first()->paid_at->toDateString());
        $this->assertTrue(now()->isToday() && abs(now()->diffInSeconds(new \DateTime())) < 5);
        $karigar = User::where('phone', '9777711111')->firstOrFail();
        $this->assertSame([$karigar->id], $order->karigarIds());
        $this->assertEquals(0, $order->karigarBalanceFor($karigar->id)['Gold']);
        Storage::disk('local')->assertExists($order->photos[0]);

        // The phone gets it back, with the photo on request
        $snap = collect($res['snapshot']['orders'])->firstWhere('id', $order->id);
        $this->assertSame([$order->order_no, 'ready', 1, 2, 2], [$snap['no'], $snap['status'], $snap['photos'], count($snap['items']), count($snap['payments'])]);
        $this->assertContains('Phone Karigar', array_column($res['snapshot']['karigars'], 'name'));
        $this->assertSame(self::PNG, $this->sync(['photo' => ['order' => $order->id, 'index' => 0]])['photo']);
        $this->assertSame([true, false], array_column($snap['payments'], 'booking'));     // first on the A5 sheet, later one on thermal

        // Shop logo for the phone's A5 print
        Storage::fake('public');
        $this->assertNull($this->sync(['photo' => ['logo' => true]])['photo']);
        Storage::disk('public')->put('branding/l.png', base64_decode(self::PNG));
        \App\Models\Setting::set('logo_path', 'branding/l.png');
        $this->assertNotSame('', $this->sync(['snapshot' => true])['snapshot']['shop']['logo']);
        $this->assertSame(self::PNG, $this->sync(['photo' => ['logo' => true]])['photo']);

        // Sending the same entry again (reply lost on the way) adds nothing
        $count = CustomOrder::count();
        $again = $this->send($create);
        $this->assertSame(['done', $order->id], [$again['status'], $again['result']['id']]);
        $this->assertSame($count, CustomOrder::count());
        $this->assertArrayNotHasKey('photos', PhoneEntry::where('uuid', $create['uuid'])->first()->payload);
    }

    public function test_fast_bills_with_and_without_gst(): void
    {
        $this->pairPhone();
        $line = ['product_name' => 'Chain', 'metal_type' => 'Gold', 'purity' => '22K', 'weight' => 10, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 500];
        $at = now()->subDay();
        $gst = $this->send($this->entry('bill.create', ['is_gst' => 1, 'gst_type' => 'intra', 'customer_phone' => '9888822222', 'customer_name' => 'Bill Customer', 'payment_method' => 'split', 'paid_amount' => 77250,
            'payments' => [['method' => 'cash', 'amount' => 7250], ['method' => 'upi', 'amount' => 70000]], 'items' => [$line]], null, $at->getTimestampMs()));
        $this->assertSame('done', $gst['status'], json_encode($gst));
        $this->assertEquals([77250, 1125, 0], [$gst['result']['total'], $gst['result']['cgst'], $gst['result']['balance']]);
        $inv = Invoice::findOrFail($gst['result']['id']);
        $this->assertSame($at->copy()->setTimezone('Asia/Kolkata')->min(now())->toDateString(), $inv->billed_at->toDateString());

        $est = $this->send($this->entry('bill.create', ['is_gst' => 0, 'payment_method' => 'cash', 'paid_amount' => 65000, 'items' => [$line],
            'exchange' => [['metal_type' => 'Gold', 'weight' => 2, 'rate' => 5000]]]));
        $this->assertSame('done', $est['status'], json_encode($est));
        $this->assertNull(Invoice::find($est['result']['id']));
        $this->assertEquals(65000, Invoice::allBooks()->find($est['result']['id'])->grand_total);
    }

    public function test_refused_and_waiting_entries_change_nothing(): void
    {
        $this->pairPhone();
        $orders = CustomOrder::count();
        $customers = Customer::count();
        $bad = $this->entry('order.create', $this->orderPayload(['estimated_amount' => 0]), 'local-x');
        $r = $this->send($bad);
        $this->assertSame(['failed', 'Enter the estimated amount of the order.'], [$r['status'], $r['error']]);
        $this->assertSame('blocked', $this->send($this->entry('order.pay', ['order' => 'local-x', 'amount' => 10, 'method' => 'cash']))['status']);
        $this->assertSame('failed', $this->send($this->entry('order.pay', ['order' => 999999, 'amount' => 10, 'method' => 'cash']))['status']);
        $this->assertSame('failed', $this->send($this->entry('order.delete', ['order' => 1]))['status']);
        $this->assertSame([$orders, $customers], [CustomOrder::count(), Customer::count()]);

        // Corrected and sent again under the same id
        $bad['payload']['estimated_amount'] = 100000;
        $ok = $this->send($bad);
        $this->assertSame('done', $ok['status']);
        // A rule of the screens that answers by going back (hallmark before the piece is received)
        $h = $this->send($this->entry('order.hallmark', ['order' => $ok['result']['id']]));
        $this->assertSame(['failed', 'Receive the piece from the karigar first.'], [$h['status'], $h['error']]);
        $this->assertSame('pending_approval', CustomOrder::find($ok['result']['id'])->status);
        // and a good one straight after is not spoiled by it
        $this->assertSame('done', $this->send($this->entry('order.pay', ['order' => 'local-x', 'amount' => 10, 'method' => 'cash']))['status']);
    }

    public function test_only_a_paired_phone_gets_in(): void
    {
        $this->pairPhone();
        $m = Envelope::seal(['snapshot' => true], random_bytes(32), 'sync|>|' . self::DEVICE);
        $this->raw('/phone/sync', ['d' => self::DEVICE] + $m)->assertForbidden();
        $this->raw('/phone/sync', ['d' => 'another-device-000001'] + $m)->assertForbidden();
        $this->raw('/phone/sync', ['x' => 1])->assertStatus(400);
        // A pairing message cannot be passed off as a sync message, and no code is open any more
        $this->raw('/phone/pair', ['d' => self::DEVICE] + Envelope::seal([], $this->key, 'sync|>|' . self::DEVICE))->assertForbidden();
        $this->assertStringNotContainsString(base64_encode($this->key), \DB::table('phones')->value('secret'));

        // Five wrong codes end the pairing
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->post(route('phone.pairing'));
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotNull(Cache::get('phone_pairing'));
            $this->raw('/phone/pair', ['d' => self::DEVICE] + Envelope::seal([], Envelope::pairingKey('WRONG22222', self::DEVICE), 'pair|>|' . self::DEVICE))->assertForbidden();
        }
        $this->assertNull(Cache::get('phone_pairing'));

        $this->delete(route('phone.revoke', Phone::firstOrFail()))->assertRedirect();
        $this->raw('/phone/sync', ['d' => self::DEVICE] + Envelope::seal(['snapshot' => true], $this->key, 'sync|>|' . self::DEVICE))->assertForbidden();
    }
}
