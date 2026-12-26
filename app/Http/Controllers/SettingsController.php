<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    public function index()
    {
        $settings = [
            'business_name' => Setting::get('business_name', 'JewelERP Showroom'),
            'community_link' => Setting::get('community_link', ''),
            'tagline' => Setting::get('tagline', 'Fine Jewellery & Bullion Suite'),
            'phone' => Setting::get('phone', '+91 22 2345 6789'),
            'email' => Setting::get('email', 'contact@jewelerp.in'),
            'address' => Setting::get('address', '142 Sheikh Memon Street, Zaveri Bazaar, Mumbai'),
            'gstin' => Setting::get('gstin', '27AABCS1429B1Z5'),
            'pan_number' => Setting::get('pan_number', 'ABCPS1234D'),
            'hallmark_center' => Setting::get('hallmark_center', 'BIS Mumbai Assaying & Hallmarking Center'),
            'default_rate_city' => Setting::get('default_rate_city', 'guwahati'),
            'default_making_type' => Setting::get('default_making_type', 'per_gram'),
            'default_making_rate' => Setting::get('default_making_rate', '650'),
            'default_wastage_pct' => Setting::get('default_wastage_pct', '2.0'),
            'default_gst_rate' => Setting::get('default_gst_rate', '3.0'),
            'currency_symbol' => Setting::get('currency_symbol', '₹'),
        ];

        $logoUrl = self::logoUrl();

        return view('settings.index', compact('settings', 'logoUrl'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:120',
            'community_link' => 'nullable|url:https|max:255',
            'tagline' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'gstin' => 'nullable|string|max:30',
            'pan_number' => 'nullable|string|max:30',
            'hallmark_center' => 'nullable|string|max:120',
            'default_rate_city' => 'nullable|string|max:50',
            'default_making_type' => 'nullable|string',
            'default_making_rate' => 'nullable|numeric|min:0',
            'default_wastage_pct' => 'nullable|numeric|min:0',
            'default_gst_rate' => 'nullable|numeric|min:0',
            'currency_symbol' => 'nullable|string|max:10',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_logo' => 'nullable|boolean',
        ], [
            'logo.image' => 'The logo must be a picture (PNG, JPG or WebP).',
            'logo.max' => 'The logo must be smaller than 2 MB.',
        ]);

        $newLogo = $request->file('logo');
        $removeLogo = $request->boolean('remove_logo');
        unset($data['logo'], $data['remove_logo']);

        foreach ($data as $key => $value) {
            Setting::set($key, (string) ($value ?? ''));
        }

        // Business logo: a new upload replaces the old file; "remove" clears it
        if ($newLogo || $removeLogo) {
            $old = Setting::get('logo_path');
            if ($old) {
                Storage::disk('public')->delete($old);
            }
            Setting::set('logo_path', $newLogo ? $newLogo->store('branding', 'public') : '', 'branding');
        }

        AuditService::log('Settings', 'update', "Updated showroom settings, Business Name: {$data['business_name']}");

        return back()->with('success', 'Showroom settings & business profile updated successfully!');
    }

    /** Public URL of the uploaded business logo, or null when none is set. */
    public static function logoUrl(): ?string
    {
        $path = Setting::get('logo_path');
        if (!$path || !Storage::disk('public')->exists($path)) {
            return null;
        }
        // Version by file time so a new logo shows straight away
        return asset('storage/' . $path) . '?v=' . Storage::disk('public')->lastModified($path);
    }
}

