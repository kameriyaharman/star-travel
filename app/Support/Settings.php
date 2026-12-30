<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Settings
{
    public const MODULES = [
        'dashboard_all', 'leads', 'all_trips', 'assign', 'communication', 'quotes', 'masters',
        'operations', 'finance', 'reports', 'organization',
    ];

    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'org' => [
                'name' => 'Star Travels', 'tagline' => 'Your Believable Travel Partner', 'phone' => '', 'email' => '',
                'address' => 'Ujjain, Madhya Pradesh', 'gstin' => '', 'website' => '', 'prefix' => 'ST-', 'min_markup' => 10,
                'default_markup' => 15, 'gst' => 5, 'bank' => '',
            ],
            'distribution' => [
                'enabled' => true, 'start' => '09:00', 'end' => '18:00', 'days' => [1, 2, 3, 4, 5, 6, 0],
                'brand_only' => false,
            ],
            'permissions' => [
                'finance_manager' => ['dashboard_all', 'leads', 'all_trips', 'assign', 'operations', 'finance', 'reports', 'masters'],
                'business_manager' => ['dashboard_all', 'leads', 'all_trips', 'assign', 'communication', 'quotes', 'masters', 'operations', 'reports'],
                'ops_manager' => ['all_trips', 'leads', 'operations', 'masters'],
                'sales_exec' => ['leads', 'communication', 'quotes'],
                'data_operator' => ['masters'],
            ],
            'sources' => ['Website', 'Google Ads', 'Meta Ads', 'WhatsApp', 'Direct call', 'B2B agent', 'Email', 'Excel import', 'LinkedIn', 'Booking website', 'Walk-in', 'Referral'],
            'tags' => ['Family', 'Honeymoon', 'Group', 'Pilgrimage', 'Senior citizen', 'Corporate', 'VIP'],
            'cab_types' => ['Dzire', 'Ertiga', 'Innova Crysta', 'Tempo Traveller', 'Traveller', 'Mini Bus', 'Auto'],
            'expense_categories' => ['Guide', 'Toll & parking', 'Refreshments', 'Office', 'Marketing', 'Other'],
            'banks' => ['Current account', 'Savings account', 'Cash'],
            'terms' => "Rates are subject to availability at the time of booking.\n50% advance is required to confirm the booking. The balance is due 7 days before travel.\nHotel check-in is 12 noon and check-out is 10 AM unless stated otherwise.\nTemple darshan timings may change without notice as per temple administration.\nCancellation charges apply as per the policy of the hotel and transporter.",
            'presets' => [
                ['name' => 'Ujjain Darshan', 'inclusions' => "Hotel stay with breakfast\nPrivate cab for all transfers and sightseeing\nDriver allowance, toll and parking\nAll applicable taxes", 'exclusions' => "Train or flight tickets\nVIP darshan and Bhasma Aarti tickets\nLunch and dinner\nPersonal expenses"],
                ['name' => 'Kashmir 3 star', 'inclusions' => "Hotels with breakfast and dinner\nInnova Crysta for all sightseeing\nShikara ride\nGondola Phase 1\nAll taxes", 'exclusions' => "Flights\nPahalgam local union cab\nPony rides\nLunch\nPersonal expenses"],
            ],
            'templates' => [
                'whatsapp_quote' => "Namaste {name} ji 🙏\nAapka {destination} {duration} itinerary taiyar hai.\n{price}\nPoora plan yahan dekhein: {link}\n\n{brand}",
                'followup' => "Namaste {name} ji, {brand} se baat kar rahe hain. Aapke {destination} trip ke baare me follow-up karna tha. Kab baat karna theek rahega?",
                'email_subject' => '{destination} {duration} itinerary from {brand}',
                'email_body' => "Dear {name},\n\nThank you for your enquiry. Your {destination} {duration} itinerary is ready.\n{price}\n\nView the full plan and accept it online: {link}\n\nRegards,\n{brand}",
            ],
        ];
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = DB::table('settings')->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all();
            $all = self::defaults();
            foreach ($stored as $k => $v) {
                $all[$k] = in_array($k, ['org', 'distribution', 'templates', 'permissions'], true) ? array_merge($all[$k] ?? [], $v) : $v;
            }
            self::$cache = $all;
        }

        return self::$cache;
    }

    public static function get(string $key, $default = null)
    {
        return data_get(self::all(), $key, $default);
    }

    public static function put(string $key, $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Keep the last ten digits so +91, 0 and spaces never hide a duplicate. */
    public static function phone(?string $raw): string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if (strlen($d) === 12 && str_starts_with($d, '91')) {
            return substr($d, 2);
        }
        if (strlen($d) === 11 && $d[0] === '0') {
            return substr($d, 1);
        }

        return $d;
    }

    public static function inr($n): string
    {
        $neg = $n < 0 ? '-' : '';
        $n = (string) round(abs((float) $n));
        $last = substr($n, -3);
        $rest = substr($n, 0, -3);
        if ($rest !== '') {
            $last = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last;
        }

        return $neg.'₹'.$last;
    }

    /** Fill {tokens} in a message template. */
    public static function fill(string $template, array $vars): string
    {
        return strtr($template, array_combine(array_map(fn ($k) => '{'.$k.'}', array_keys($vars)), array_values($vars)));
    }
}
