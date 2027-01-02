<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WageVoucher;
use App\Models\WageWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DailyWageTest extends TestCase
{
    use RefreshDatabase;

    private WageWorker $one;
    private WageWorker $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->travelTo('2027-01-02 12:00:00');     // a Saturday
        foreach (['Employee One', 'Employee Two'] as $name) {
            $this->post(route('wages.workers.store'), ['name' => $name, 'daily_rate' => 500])->assertSessionHasNoErrors();
        }
        [$this->one, $this->two] = WageWorker::orderBy('id')->get()->all();
    }

    /** Monday onwards, e.g. "PPAPPP" */
    private function row(string $marks, string $monday = '2026-12-28', array $extra = []): array
    {
        $out = [];
        foreach (str_split($marks) as $i => $m) {
            $out[date('Y-m-d', strtotime("$monday +$i day"))] = $m === '-' ? null : $m;
        }

        return $extra + ['rate' => 500, 'marks' => $out];
    }

    private function saveWeek(array $rows, array $extra = [], string $week = '2026-12-30')
    {
        return $this->from(route('wages.index'))->post(route('wages.save'), $extra + ['week' => $week, 'rows' => $rows, 'paid_on' => '2027-01-02', 'method' => 'cash']);
    }

    public function test_week_is_marked_paid_and_printed_as_in_the_register(): void
    {
        $rows = [$this->one->id => $this->row('PPPPPP'), $this->two->id => $this->row('PPAPPP')];
        $this->saveWeek($rows)->assertRedirect(route('wages.index', ['week' => '2026-12-28']))->assertSessionHasNoErrors();
        $this->assertSame(0, WageVoucher::count());

        $res = $this->saveWeek($rows, ['pay' => 'all']);
        [$a, $b] = WageVoucher::orderBy('id')->get()->all();
        $res->assertRedirect(route('wages.print', ['ids' => "{$a->id},{$b->id}", 'autoprint' => 1]));
        $this->assertSame([6.0, 3000.0, 5.0, 2500.0], [$a->days, $a->amount, $b->days, $b->amount]);
        $this->assertSame(['WV-2027-0001', 'WV-2027-0002'], [$a->voucher_no, $b->voucher_no]);

        $this->get(route('wages.print', ['ids' => "{$a->id},{$b->id}"]))->assertOk()->assertSee('WAGE PAYMENT VOUCHER')->assertSee('3,000.00')->assertSee('2,500.00')
            ->assertSee('02-01-2027')->assertSee('Employee signature')->assertSee('Authorised signature')->assertSee('Shop seal');
        $this->get(route('wages.register', ['week' => '2026-12-30']))->assertOk()->assertSee('size: A5 landscape', false)->assertSee('Employee One')->assertSee('5,500')->assertDontSee('Sun<', false);
        $this->get(route('wages.index'))->assertOk()->assertSee('WV-2027-0001');

        // Paid days can't be changed or paid twice
        $this->saveWeek([$this->one->id => $this->row('AAAAAA')]);
        $this->assertSame(6, $this->one->days()->where('mark', 'P')->count());
        $this->saveWeek($rows, ['pay' => (string) $this->one->id])->assertSessionHasErrors('pay');
        $this->assertSame(2, WageVoucher::count());
    }

    public function test_backdating_half_day_extra_and_deduction(): void
    {
        // A week in November at the old rate, paid on that Saturday
        $row = $this->row('PHP', '2026-11-09', ['rate' => 450, 'extra' => 100, 'deduction' => 200, 'note' => 'Diwali work']);
        $this->saveWeek([$this->one->id => $row], ['pay' => (string) $this->one->id, 'paid_on' => '2026-11-14', 'method' => 'upi'], '2026-11-09')->assertSessionHasNoErrors();
        $v = WageVoucher::firstOrFail();
        $this->assertSame([2.5, 1025.0, '2026-11-14', 'WV-2026-0001'], [$v->days, $v->amount, $v->paid_on->toDateString(), $v->voucher_no]);
        $this->assertSame('2027-01-02', $v->created_at->toDateString());
        $this->get(route('wages.vouchers', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('WV-2026-0001')->assertSee('entered 02-01-2027');
        $this->get(route('wages.print', ['ids' => $v->id]))->assertSee('14-11-2026')->assertSee('Half')->assertSee('Diwali work');

        // Not before the work was done, not in the future, not below zero
        $now = [$this->two->id => $this->row('PPPPPP')];
        $pay = ['pay' => (string) $this->two->id];
        $this->saveWeek($now, $pay + ['paid_on' => '2026-12-30'])->assertSessionHasErrors('paid_on');
        $this->saveWeek($now, $pay + ['paid_on' => '2027-01-03'])->assertSessionHasErrors('paid_on');
        $this->saveWeek([$this->two->id => $this->row('P', '2026-12-28', ['deduction' => 500])], $pay)->assertSessionHasErrors('pay');
        $this->assertSame([1, 0], [WageVoucher::count(), $this->two->days()->count()]);

        // Sunday is still to come: ignored
        $this->saveWeek([$this->two->id => $this->row('------P')]);
        $this->assertSame(0, $this->two->days()->count());

        // Unpaid days of an earlier week are pointed out
        $this->saveWeek([$this->two->id => $this->row('PP', '2026-12-21')], [], '2026-12-21');
        $this->get(route('wages.index'))->assertSee('1,000 unpaid from earlier');
    }

    public function test_cancelled_voucher_is_kept_and_days_can_be_paid_again(): void
    {
        $rows = [$this->one->id => $this->row('PPPPPP')];
        $pay = ['pay' => (string) $this->one->id];
        $this->saveWeek($rows, $pay);
        $first = WageVoucher::firstOrFail();
        $this->post(route('wages.cancel', $first->id))->assertRedirect();
        $this->post(route('wages.cancel', $first->id))->assertStatus(422);
        $this->get(route('wages.print', ['ids' => $first->id]))->assertSee('CANCELLED');

        $this->saveWeek([$this->one->id => $this->row('PPPPPA')], $pay)->assertSessionHasNoErrors();
        $second = WageVoucher::latest('id')->first();
        $this->assertSame(['WV-2027-0002', 2500.0], [$second->voucher_no, $second->amount]);
        $this->get(route('wages.vouchers'))->assertOk()->assertSee('WV-2027-0001')->assertSee('1 vouchers, total paid')->assertSee('2,500.00');
    }

    public function test_calendar_ticks_mark_attendance_and_are_paid_from_the_week(): void
    {
        $save = fn (array $tick, array $half = [], string $month = '2026-12') => $this->post(route('wages.calendar.save', $this->one->id),
            ['month' => $month, 'tick' => array_fill_keys($tick, 1), 'half' => array_fill_keys($half, 1)])->assertSessionHasNoErrors();
        $marks = fn () => $this->one->days()->orderBy('date')->get()->mapWithKeys(fn ($d) => [$d->date->toDateString() => $d->mark])->all();

        $save(['2026-12-28', '2026-12-29', '2026-12-31', '2027-01-01'], ['2026-12-31', '2026-12-30']);      // another month's date is ignored
        $this->assertSame(['2026-12-28' => 'P', '2026-12-29' => 'P', '2026-12-31' => 'H'], $marks());
        $this->get(route('wages.calendar', ['worker' => $this->one->id, 'month' => '2026-12']))->assertOk()->assertSee('December 2026')->assertSee('tick[2026-12-28]', false);
        $this->get(route('wages.calendar', ['month' => '2031-05']))->assertOk()->assertSee('January 2027')->assertSee('Employee One');

        // Absent on the week page stays; removing a tick clears the day; the week's own rate is kept
        $this->saveWeek([$this->one->id => $this->row('PPAH', '2026-12-28', ['rate' => 450])]);
        $save(['2026-12-28', '2026-12-31']);
        $this->assertSame(['2026-12-28' => 'P', '2026-12-30' => 'A', '2026-12-31' => 'P'], $marks());
        $save(['2027-01-01', '2027-01-03'], [], '2027-01');                                                 // the 3rd is still to come
        $this->assertEquals(450, $this->one->days()->whereDate('date', '2027-01-01')->value('rate'));
        $this->assertSame(0, $this->one->days()->whereDate('date', '2027-01-03')->count());

        // Paid days are locked
        $this->saveWeek([$this->one->id => ['rate' => 450]], ['pay' => (string) $this->one->id])->assertSessionHasNoErrors();
        $this->assertSame([3.0, 1350.0], [WageVoucher::firstOrFail()->days, WageVoucher::firstOrFail()->amount]);
        $save([]);
        $this->assertCount(4, $marks());
        $this->get(route('wages.calendar', ['worker' => $this->one->id, 'month' => '2026-12']))->assertSee('WV-2027-0001');
    }

    public function test_signed_copy_is_kept_and_employees_are_edited(): void
    {
        Storage::fake('local');
        $this->saveWeek([$this->one->id => $this->row('P')], ['pay' => (string) $this->one->id]);
        $v = WageVoucher::firstOrFail();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->get(route('wages.signed', $v->id))->assertNotFound();
        $this->post(route('wages.signed.store', $v->id), ['signed' => UploadedFile::fake()->createWithContent('v.php', '<?php')])->assertSessionHasErrors('signed');
        $this->post(route('wages.signed.store', $v->id), ['signed' => UploadedFile::fake()->createWithContent('v.png', $png)])->assertSessionHasNoErrors();
        $this->get(route('wages.signed', $v->id))->assertOk();

        // Left work: gone from the next week, still in the week worked
        $this->put(route('wages.workers.update', $this->one->id), ['name' => 'Employee One', 'daily_rate' => 600])->assertSessionHasNoErrors();
        $this->assertFalse($this->one->fresh()->is_active);
        $this->get(route('wages.register', ['week' => '2026-12-28']))->assertSee('Employee One');
        $this->post(route('wages.workers.store'), ['name' => 'X', 'phone' => '123', 'daily_rate' => 500])->assertSessionHasErrors('phone');
        auth()->logout();
        $this->get(route('wages.index'))->assertRedirect(route('login'));
    }
}
