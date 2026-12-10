<?php

namespace App\Services;

/**
 * Works a silver bill backwards from the amount actually received:
 * weight = amount ÷ (rate + making/g) (3 decimals), then the making charge per gram is
 * fine-tuned so the bill total (with 3 % GST on tax invoices) comes to exactly that amount.
 * No wastage, no stone.
 */
class SilverBillGenerator
{
    public function __construct(private JewelleryPriceCalculator $calculator)
    {
    }

    /**
     * @return array{item: array, weight: float, mc_rate: float, making: float, taxable: float, gst: float, total: float}|null
     *         null when the amount is too small for the rate.
     */
    public function plan(float $amount, float $rate, float $mcPerGram, bool $isGst, string $purity = '925', string $itemName = 'Silver Ornament'): ?array
    {
        $amount = round($amount);
        if ($amount <= 0 || $rate <= 0) {
            return null;
        }
        $taxableTarget = $isGst ? $amount / 1.03 : $amount;
        $weight = floor($taxableTarget / ($rate + max(0, $mcPerGram)) * 1000) / 1000;
        if ($weight < 0.001) {
            return null;
        }

        $mcRate = max(0, round(($taxableTarget - $weight * $rate) / $weight, 2));
        $item = fn (float $mc) => [
            'product_name' => $itemName,
            'metal_type' => 'Silver',
            'purity' => $purity,
            'gross_weight' => $weight,
            'stone_weight' => 0,
            'net_weight' => $weight,
            'metal_rate' => $rate,
            'making_charge_type' => 'per_gram',
            'making_charge_rate' => $mc,
            'wastage_pct' => 0,
            'gst_rate' => $isGst ? 3 : 0,
        ];

        // Nudge the making rate a paisa at a time until the rounded bill equals the amount
        for ($i = 0; $i < 500; $i++) {
            $calc = $this->calculator->calculateInvoice([$item($mcRate)], ['gst_type' => 'intra']);
            $diff = $calc['grand_total'] - $amount;
            if (abs($diff) < 0.001) {
                $line = $calc['items'][0];
                return [
                    'item' => $item($mcRate),
                    'weight' => $weight,
                    'mc_rate' => $mcRate,
                    'making' => $line['making_charge_amount'],
                    'taxable' => $calc['subtotal'],
                    'gst' => round($calc['cgst_amount'] + $calc['sgst_amount'] + $calc['igst_amount'], 2),
                    'total' => $calc['grand_total'],
                ];
            }
            $mcRate = round($mcRate + ($diff > 0 ? -0.01 : 0.01), 2);
            if ($mcRate < 0) {
                return null;
            }
        }

        return null;
    }
}
