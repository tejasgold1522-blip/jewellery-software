<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds customers from the old software's customer list (.csv: Customer Name, Customer Mobile, Customer Email,
 * Customer Address). Rows without a real mobile number and numbers already saved are skipped. Bills brought in
 * from the old software that carry only the buyer's name are then linked to the matching new customer.
 */
class ImportCustomersCsv extends Command
{
    protected $signature = 'customers:import-csv {file : Path to the customer list .csv} {--dry-run : Only show what would be added}';

    protected $description = 'Import customers from the old software\'s customer list';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (!is_file($path) || ($fh = fopen($path, 'r')) === false) {
            $this->error("File not found: {$path}");
            return self::FAILURE;
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF\"")), (array) fgetcsv($fh, 0, ',', '"', ''));
        $col = fn (string $word) => collect($header)->search(fn ($h) => str_contains($h, $word));
        [$iName, $iPhone, $iEmail, $iAddr] = [$col('name'), $col('mobile') !== false ? $col('mobile') : $col('phone'), $col('email'), $col('address')];
        if ($iName === false || $iPhone === false) {
            fclose($fh);
            $this->error('The file needs "Customer Name" and "Customer Mobile" columns.');
            return self::FAILURE;
        }

        $add = $skipped = $odd = [];
        $seen = Customer::pluck('name', 'phone')->all();
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $name = trim(preg_replace('/\s+/', ' ', (string) ($r[$iName] ?? '')));
            $phone = preg_replace('/\D/', '', (string) ($r[$iPhone] ?? ''));
            if ($name === '') {
                continue;
            }
            if (strlen($phone) < 10 || trim($phone, '0') === '') {
                $skipped[] = [$name, $r[$iPhone] ?? '', 'no mobile number'];
                continue;
            }
            if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
                $phone = substr($phone, 2);
            }
            if (isset($seen[$phone])) {
                $skipped[] = [$name, $phone, 'already saved as ' . $seen[$phone]];
                continue;
            }
            if (strlen($phone) !== 10) {
                $odd[] = [$name, $phone];
            }
            $seen[$phone] = $name;
            $email = $iEmail !== false ? trim((string) ($r[$iEmail] ?? '')) : '';
            $addr = $iAddr !== false ? trim((string) ($r[$iAddr] ?? '')) : '';
            $add[] = ['name' => $name, 'phone' => $phone, 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null, 'address' => $addr ?: null];
        }
        fclose($fh);

        $this->info(count($add) . ' customers to add.');
        if ($skipped) {
            $this->warn(count($skipped) . ' skipped:');
            $this->table(['Name', 'Mobile', 'Why'], $skipped);
        }
        if ($odd) {
            $this->warn('Added, but the number is not 10 digits — please check:');
            $this->table(['Name', 'Mobile'], $odd);
        }

        // Old-software bills that only carry the buyer's name: link when exactly one new customer has that name
        // (same spelling first, then ignoring capitals)
        $exact = collect($add)->groupBy('name')->filter(fn ($g) => $g->count() === 1)->map->first();
        $loose = collect($add)->groupBy(fn ($c) => mb_strtolower($c['name']))->filter(fn ($g) => $g->count() === 1)->map->first();
        $match = fn (string $n) => $exact->get(trim($n)) ?? $loose->get(mb_strtolower(trim($n)));
        $links = Invoice::allBooks()->whereNull('customer_id')->whereNotNull('customer_name')
            ->where('notes', 'like', 'Imported from old software%')->get(['id', 'invoice_no', 'customer_name'])
            ->mapWithKeys(fn ($b) => [$b->id => $match($b->customer_name)])->filter();
        $this->info($links->count() . ' imported bills will be linked to their customer.');

        if ($this->option('dry-run') || (!$add && $links->isEmpty())) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($add, $links) {
            $phoneToId = [];
            $next = (Customer::max('id') ?? 0) + 1;
            foreach ($add as $c) {
                do {
                    $code = 'CUST-' . str_pad($next++, 4, '0', STR_PAD_LEFT);
                } while (Customer::where('customer_code', $code)->exists());
                $phoneToId[$c['phone']] = Customer::create($c + ['customer_code' => $code])->id;
            }
            foreach ($links as $billId => $c) {
                Invoice::allBooks()->whereKey($billId)->update(['customer_id' => $phoneToId[$c['phone']]]);
            }
        });

        AuditService::log('Customers', 'import_customers', count($add) . ' customers imported from the old software; ' . $links->count() . ' imported bills linked');
        $this->info('Added ' . count($add) . ' customers and linked ' . $links->count() . ' bills.');

        return self::SUCCESS;
    }
}
