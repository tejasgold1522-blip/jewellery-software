<?php

namespace App\Support;

/** GST number: 2-digit state code, 10-character PAN, entity number, a letter and a check character. */
class Gstin
{
    private const CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public const STATES = [
        '01' => 'Jammu & Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana',
        '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra & Nagar Haveli and Daman & Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep',
        '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman & Nicobar Islands', '36' => 'Telangana',
        '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory',
    ];

    public static function clean(?string $gstin): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $gstin));
    }

    /** Right shape, a real state code and a matching check character (catches typing mistakes, not fake numbers). */
    public static function valid(?string $gstin): bool
    {
        $g = self::clean($gstin);

        return preg_match('/^\d{2}[A-Z0-9]{13}$/', $g) && isset(self::STATES[substr($g, 0, 2)]) && self::checkChar($g) === $g[14];
    }

    public static function checkChar(string $gstin): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $v = strpos(self::CHARS, $gstin[$i]) * ($i % 2 ? 2 : 1);
            $sum += intdiv($v, 36) + $v % 36;
        }

        return self::CHARS[(36 - $sum % 36) % 36];
    }

    /** e.g. "Karnataka (29)"; empty for an unknown code. */
    public static function state(?string $gstin): string
    {
        $code = substr(self::clean($gstin), 0, 2);

        return isset(self::STATES[$code]) ? self::STATES[$code] . " ({$code})" : '';
    }
}
