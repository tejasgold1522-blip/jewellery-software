<?php

namespace App\Http\Controllers;

use App\Models\CustomOrder;
use App\Models\Phone;
use App\Models\PhoneEntry;
use App\Services\AuditService;
use App\Services\PhoneSync\EntryRunner;
use App\Services\PhoneSync\Envelope;
use App\Services\PhoneSync\Snapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Android app: pairing and sync. Messages are encrypted; the phone proves itself by knowing the key. */
class PhoneSyncController extends Controller
{
    public const PORT = 8010;
    private const PAIRING = 'phone_pairing';
    private const PAIRING_MINUTES = 10;
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    // ---- Page on the PC -------------------------------------------------------------------

    public function index()
    {
        abort_unless(Auth::user()->role === 'admin', 403);

        return view('settings.phone', [
            'online' => \App\Services\PhoneSync\PhoneServer::ensure(),
            'pairing' => $this->pairing(),
            'phones' => Phone::with('user')->withCount(['entries as done_count' => fn ($q) => $q->where('status', 'done')])->whereNull('revoked_at')->latest('last_seen_at')->get(),
            'failed' => PhoneEntry::with('phone')->where('status', 'failed')->latest('updated_at')->take(20)->get(),
            'addresses' => $this->addresses(),
            'port' => self::PORT,
            'hasApp' => is_file(storage_path('app/phone/jewelerp.apk')),
        ]);
    }

    public function startPairing()
    {
        abort_unless(Auth::user()->role === 'admin', 403);
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        Cache::put(self::PAIRING, ['code' => $code, 'user_id' => Auth::id(), 'until' => now()->addMinutes(self::PAIRING_MINUTES)->timestamp, 'tries' => 0], now()->addMinutes(self::PAIRING_MINUTES));

        return redirect()->route('phone.index');
    }

    public function revoke(Phone $phone)
    {
        abort_unless(Auth::user()->role === 'admin', 403);
        $phone->update(['revoked_at' => now()]);
        AuditService::log('Phone', 'remove', "Phone {$phone->name} can no longer sync", $phone);

        return redirect()->route('phone.index')->with('success', "{$phone->name} removed. It can't sync any more.");
    }

    private function pairing(): ?array
    {
        $p = Cache::get(self::PAIRING);

        return is_array($p) && $p['until'] > now()->timestamp ? $p : null;
    }

    private function addresses(): array
    {
        $all = function_exists('gethostbynamel') ? (gethostbynamel((string) gethostname()) ?: []) : [];

        return array_values(array_filter($all, fn ($ip) => preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2\d|3[01])\.)/', $ip)));
    }

    // ---- Called by the phone --------------------------------------------------------------

    public function pair(Request $request)
    {
        [$uuid, $iv, $ct] = $this->message($request);
        $pairing = $this->pairing();
        abort_unless($pairing, 403);

        try {
            $key = Envelope::pairingKey($pairing['code'], $uuid);
            $hello = Envelope::open($iv, $ct, $key, "pair|>|{$uuid}");
        } catch (\RuntimeException) {
            // A few wrong codes end the pairing; a new code is then needed
            $pairing['tries']++;
            $pairing['tries'] >= 5 ? Cache::forget(self::PAIRING) : Cache::put(self::PAIRING, $pairing, max(1, $pairing['until'] - now()->timestamp));
            abort(403);
        }
        Cache::forget(self::PAIRING);

        $secret = base64_encode(random_bytes(32));
        $phone = Phone::updateOrCreate(['uuid' => $uuid], [
            'name' => mb_substr(trim((string) ($hello['name'] ?? '')) ?: 'Android phone', 0, 80), 'user_id' => $pairing['user_id'],
            'secret' => $secret, 'app_version' => mb_substr((string) ($hello['version'] ?? ''), 0, 20), 'last_seen_at' => now(), 'revoked_at' => null,
        ]);
        AuditService::log('Phone', 'pair', "Phone {$phone->name} paired", $phone);

        return response()->json(Envelope::seal(['secret' => $secret], $key, "pair|<|{$uuid}|{$iv}"));
    }

    public function sync(Request $request, EntryRunner $runner)
    {
        [$uuid, $iv, $ct] = $this->message($request);
        $phone = Phone::where('uuid', $uuid)->whereNull('revoked_at')->first();
        abort_unless($phone, 403);
        $key = base64_decode($phone->secret);
        try {
            $data = Envelope::open($iv, $ct, $key, "sync|>|{$uuid}");
        } catch (\RuntimeException) {
            abort(403);
        }
        $user = $phone->user;
        abort_unless($user && $user->is_active, 403);
        Auth::setUser($user);
        $phone->update(['last_seen_at' => now(), 'app_version' => mb_substr((string) ($data['version'] ?? ''), 0, 20)]);

        $reply = [];
        if (!empty($data['entries'])) {
            // One at a time, so a repeated send cannot run beside the first
            $reply['results'] = Cache::lock('phone_sync', 120)->block(60, fn () => array_map(fn ($e) => $runner->run($phone, (array) $e), array_values((array) $data['entries'])));
        }
        if (isset($data['photo'])) {
            $order = CustomOrder::find((int) ($data['photo']['order'] ?? 0));
            $path = ((array) $order?->photos)[(int) ($data['photo']['index'] ?? 0)] ?? null;
            $disk = Storage::disk('local');
            if (!empty($data['photo']['logo'])) {
                [$disk, $path] = [Storage::disk('public'), \App\Models\Setting::get('logo_path')];
            }
            $reply['photo'] = $path && $disk->exists($path) ? base64_encode($disk->get($path)) : null;
            $reply['mime'] = $reply['photo'] ? $disk->mimeType($path) : null;
        }
        if (!empty($data['snapshot'])) {
            $reply['snapshot'] = Snapshot::build($user);
        }

        return response()->json(Envelope::seal($reply, $key, "sync|<|{$uuid}|{$iv}"));
    }

    /** @return array{string, string, string} */
    private function message(Request $request): array
    {
        $m = json_decode($request->getContent(), true);
        abort_unless(is_array($m) && is_string($m['d'] ?? null) && is_string($m['iv'] ?? null) && is_string($m['ct'] ?? null) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $m['d']), 400);

        return [$m['d'], $m['iv'], $m['ct']];
    }
}
