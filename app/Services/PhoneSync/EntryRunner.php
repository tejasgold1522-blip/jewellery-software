<?php

namespace App\Services\PhoneSync;

use App\Http\Controllers\CustomOrderController;
use App\Http\Controllers\QuickBillingController;
use App\Models\CustomOrder;
use App\Models\Invoice;
use App\Models\Phone;
use App\Models\PhoneEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Puts one entry made on a phone into the books. It goes through the same controllers as the PC
 * screens, so every rule, number series and audit note is the same. Sending an entry again never adds it twice.
 */
class EntryRunner
{
    private const MAX_PHOTOS = 8;

    /** @return array{uuid: string, status: string, result?: array, error?: string} */
    public function run(Phone $phone, array $entry): array
    {
        $uuid = (string) ($entry['uuid'] ?? '');
        $type = (string) ($entry['type'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $uuid) || !isset(PhoneEntry::TYPES[$type])) {
            return ['uuid' => $uuid, 'status' => 'failed', 'error' => 'This entry is not understood. Update the app.'];
        }
        $saved = PhoneEntry::where('uuid', $uuid)->first();
        if ($saved && $saved->phone_id !== $phone->id) {
            return ['uuid' => $uuid, 'status' => 'failed', 'error' => 'This entry belongs to another phone.'];
        }
        if ($saved?->status === 'done') {
            return ['uuid' => $uuid, 'status' => 'done', 'result' => $saved->result];
        }

        $payload = (array) ($entry['payload'] ?? []);
        $madeAt = $this->madeAt($entry['at'] ?? null);
        $row = [
            'phone_id' => $phone->id, 'type' => $type, 'local_ref' => isset($entry['local']) ? substr((string) $entry['local'], 0, 64) : null,
            'payload' => array_diff_key($payload, ['photos' => 1]), 'made_at' => $madeAt,
        ];

        $files = [];
        try {
            $result = DB::transaction(function () use ($phone, $uuid, $type, $payload, $madeAt, $row, &$files) {
                // Dated when it happened on the phone, not when it was synced
                $result = Carbon::withTestNow($madeAt, function () use ($phone, $type, $payload, $madeAt, &$files) {
                    return $this->handle($phone, $type, $payload, $madeAt, $files);
                });
                PhoneEntry::updateOrCreate(['uuid' => $uuid], $row + ['status' => 'done', 'result' => $result, 'error' => null]);

                return $result;
            });

            return ['uuid' => $uuid, 'status' => 'done', 'result' => $result];
        } catch (WaitingFor $e) {
            return ['uuid' => $uuid, 'status' => 'blocked', 'error' => $e->getMessage()];
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        } catch (ModelNotFoundException) {
            $error = 'This order is no longer on the PC.';
        } catch (HttpExceptionInterface $e) {
            $error = $e->getMessage() ?: 'The PC refused this entry.';
        } finally {
            foreach ($files as $path) {
                @unlink($path);
            }
        }
        PhoneEntry::updateOrCreate(['uuid' => $uuid], $row + ['status' => 'failed', 'error' => $error]);

        return ['uuid' => $uuid, 'status' => 'failed', 'error' => $error];
    }

    private function handle(Phone $phone, string $type, array $p, Carbon $madeAt, array &$files): array
    {
        $orders = CustomOrderController::class;
        switch ($type) {
            case 'karigar.create':
                // Same mobile number already on the PC: it is the same karigar
                $found = User::where('role', 'artisan')->where('phone', trim((string) ($p['phone'] ?? '')) ?: '-')->first();
                if (!$found) {
                    $this->call($orders, 'storeKarigar', $p);
                    $found = User::where('role', 'artisan')->where('phone', $p['phone'])->firstOrFail();
                }

                return ['id' => $found->id, 'name' => $found->name];

            case 'order.create':
                unset($p['existing'], $p['old_bill_no'], $p['booked_on']);
                $photos = $this->photos($p['photos'] ?? [], $files);
                unset($p['photos']);
                $id = $this->idFrom($this->call($orders, 'store', $p, [], $photos));
                $order = CustomOrder::findOrFail($id);

                return ['id' => $id, 'no' => $order->order_no];

            case 'bill.create':
                // The day in the shop (the server clock may be set to another time zone)
                $p['billed_at'] = min($madeAt->copy()->setTimezone('Asia/Kolkata')->toDateString(), date('Y-m-d'));
                $id = $this->idFrom($this->call(QuickBillingController::class, 'store', $p));
                $inv = Invoice::allBooks()->findOrFail($id);

                return ['id' => $id, 'no' => $inv->invoice_no, 'total' => (float) $inv->grand_total, 'balance' => (float) $inv->balance_due,
                    'cgst' => (float) $inv->cgst_amount, 'sgst' => (float) $inv->sgst_amount, 'igst' => (float) $inv->igst_amount, 'round' => (float) $inv->round_off];
        }

        // Everything else is about one order
        $id = $this->resolve($phone, 'order.create', $p['order'] ?? null, 'The order is not on the PC yet.');
        foreach (['karigar' => 'karigar_id', 'move_karigar' => 'move_karigar_id'] as $ref => $field) {
            if (isset($p[$ref])) {
                $p[$field] = $this->resolve($phone, 'karigar.create', $p[$ref], 'The karigar is not on the PC yet.');
            }
        }
        unset($p['order'], $p['karigar'], $p['move_karigar']);

        $this->call($orders, match ($type) {
            'order.pay' => 'pay', 'order.assign' => 'assign', 'order.metal' => 'metal', 'order.status' => 'status',
            'order.hallmark' => 'sendToHallmark', 'order.hallmark_back' => 'hallmarkBack',
        }, $p, ['order' => $id]);
        $order = CustomOrder::with(['payments', 'metalMoves'])->findOrFail($id);

        return ['id' => $id, 'no' => $order->order_no] + match ($type) {
            'order.pay' => ['receipt' => $order->payments->sortByDesc('id')->first()?->receipt_no],
            'order.metal' => ['voucher' => $order->metalMoves->sortByDesc('id')->first()?->voucher_no],
            default => [],
        };
    }

    /** PC id of something that may have been created on the phone: a number, or the phone's own reference. */
    private function resolve(Phone $phone, string $type, mixed $ref, string $waiting): int
    {
        if (is_int($ref) || (is_string($ref) && ctype_digit($ref))) {
            return (int) $ref;
        }
        $made = is_string($ref) ? PhoneEntry::where('phone_id', $phone->id)->where('type', $type)->where('local_ref', $ref)->where('status', 'done')->first() : null;

        return (int) ($made->result['id'] ?? throw new WaitingFor($waiting));
    }

    private function call(string $controller, string $method, array $input, array $route = [], array $files = []): RedirectResponse
    {
        $outer = request();
        $request = Request::create('/phone-entry', 'POST', $input, [], $files ? ['photos' => $files] : []);
        $request->setLaravelSession(app('session')->driver('array'));
        $request->setUserResolver(fn () => Auth::user());
        app()->instance('request', $request);
        try {
            $response = app()->call([app($controller), $method], ['request' => $request] + $route);
        } finally {
            app()->instance('request', $outer);
        }

        // The screens report a refused entry by going back with messages
        $errors = $response->getSession()?->get('errors');
        if ($errors && $errors->any()) {
            $message = $errors->first();
            $response->getSession()->forget('errors');
            throw ValidationException::withMessages(['entry' => $message]);
        }

        return $response;
    }

    /** The screens go to the page of the record just made; its number is in the address. */
    private function idFrom(RedirectResponse $response): int
    {
        if (!preg_match('~/(\d+)(?:/|\?|$)~', (string) parse_url($response->getTargetUrl(), PHP_URL_PATH), $m)) {
            throw new \RuntimeException('No record number in ' . $response->getTargetUrl());
        }

        return (int) $m[1];
    }

    /** @return UploadedFile[] */
    private function photos(mixed $photos, array &$files): array
    {
        $out = [];
        foreach (array_slice((array) $photos, 0, self::MAX_PHOTOS) as $i => $b64) {
            $raw = is_string($b64) ? base64_decode(preg_replace('~^data:[^,]*,~', '', $b64), true) : false;
            if ($raw === false || $raw === '') {
                throw ValidationException::withMessages(['photos' => 'Photo ' . ($i + 1) . ' did not arrive properly.']);
            }
            $files[] = $path = tempnam(sys_get_temp_dir(), 'phn');
            file_put_contents($path, $raw);
            $out[] = new UploadedFile($path, 'photo' . ($i + 1) . '.jpg', null, null, true);
        }

        return $out;
    }

    /** Time of the entry on the phone; a wrong phone clock (future, or months ago) falls back to now. */
    private function madeAt(mixed $at): Carbon
    {
        $now = Carbon::now();
        $made = is_numeric($at) ? Carbon::createFromTimestampMs((int) $at, config('app.timezone')) : $now->copy();

        return $made->gt($now) || $made->lt($now->copy()->subDays(60)) ? $now->copy() : $made;
    }
}
