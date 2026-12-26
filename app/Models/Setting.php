<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = ['id'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, ?string $value, string $group = 'general'): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
    }

    /** Community invitation added to WhatsApp messages for customers; empty when no link is set. */
    public static function communityInvite(): string
    {
        $link = trim((string) static::get('community_link'));

        return $link === '' ? '' : "\n\nJoin our WhatsApp community to get updates:\n{$link}";
    }
}

