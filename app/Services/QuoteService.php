<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Quote;
use App\Models\Trip;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuoteService
{
    /** Price maths. resources/js/lib/pricing.js mirrors this for the live preview; this one is authoritative. */
    public static function price(array $d): array
    {
        $n = fn ($v) => max(0, (float) $v);
        $part = [
            'hotels' => collect($d['hotels'] ?? [])->sum(fn ($h) => self::hotelTotal($h)),
            'transport' => collect($d['transport'] ?? [])->sum(fn ($t) => $n($t['cost'] ?? 0) * $n($t['qty'] ?? 1)),
            'activities' => collect($d['activities'] ?? [])->sum(fn ($a) => $n($a['price'] ?? 0) * $n($a['qty'] ?? 1)),
            'others' => collect($d['others'] ?? [])->sum(fn ($o) => $n($o['cost'] ?? 0)),
        ];
        $cost = array_sum($part);
        $p = $d['pricing'] ?? [];
        $pax = max(1, (int) ($d['adults'] ?? 1) + (int) ($d['children'] ?? 0) - (int) ($d['foc'] ?? 0));
        $value = $n($p['markup_value'] ?? 0);
        $percent = ($p['markup_type'] ?? 'percent') === 'percent';

        $markup = match ($p['strategy'] ?? 'overall') {
            'component' => collect($part)->map(fn ($c, $k) => $percent ? $c * $n($p['component'][$k] ?? 0) / 100 : $n($p['component'][$k] ?? 0))->sum(),
            'person' => $percent ? $cost * $value / 100 : $value * $pax,
            default => $percent ? $cost * $value / 100 : $value,
        };
        $markup = round($markup, 2);
        $discount = min($n($p['discount'] ?? 0), $cost + $markup);
        $net = $cost + $markup - $discount;
        $base = ($p['tax_on'] ?? 'total') === 'markup' ? max(0, $markup - $discount) : $net;
        $tax = round($base * $n($p['gst'] ?? 0) / 100, 2);
        $before = $net + $tax;
        $r = max(1, (int) ($p['rounding'] ?? 1));
        $selling = ceil(round($before, 2) / $r) * $r;

        return compact('part', 'cost', 'markup', 'discount', 'net', 'tax', 'before', 'selling', 'pax') + [
            'profit' => round($selling - $tax - $cost, 2),
            'markup_percent' => $cost > 0 ? round(($markup - $discount) / $cost * 100, 2) : 0,
        ];
    }

    public static function hotelTotal(array $h): float
    {
        $n = fn ($k, $def = 0) => max(0, (float) ($h[$k] ?? $def));
        $night = $n('rooms', 1) * $n('double') + $n('aweb_qty') * $n('aweb') + $n('cweb_qty') * $n('cweb') + $n('cwoeb_qty') * $n('cwoeb');

        return $night * $n('nights', 1) + $n('special_cost');
    }

    public function blank(Trip $trip): array
    {
        $days = [];
        for ($i = 0; $i <= $trip->nights; $i++) {
            $days[] = [
                'title' => $i === 0 ? "Arrive {$trip->destination}" : ($i === $trip->nights ? "Departure from {$trip->destination}" : 'Sightseeing day'),
                'description' => '', 'city' => $i === $trip->nights ? '' : trim(explode(',', $trip->cities ?: (string) $trip->destination)[0]),
                'photo' => '', 'meals' => $i === 0 ? 'D' : 'B', 'transfer' => '', 'activity' => '',
            ];
        }

        return $this->basics($trip) + ['days' => $days, 'hotels' => [], 'transport' => [], 'activities' => [], 'others' => []] + $this->defaults($trip);
    }

    public function basics(Trip $trip): array
    {
        return [
            'destination' => $trip->destination, 'cities' => $trip->cities, 'start_date' => $trip->start_date?->toDateString(), 'nights' => $trip->nights,
            'adults' => $trip->adults, 'children' => $trip->children, 'child_ages' => $trip->child_ages, 'foc' => $trip->foc,
        ];
    }

    public function defaults(Trip $trip): array
    {
        return [
            'pricing' => [
                'strategy' => 'overall', 'markup_type' => 'percent',
                'markup_value' => $trip->agent?->markup_percent ?? Settings::get('org.default_markup'),
                'tax_on' => 'total', 'gst' => Settings::get('org.gst'), 'rounding' => 100, 'discount' => 0, 'component' => [], 'show_per_person' => true,
                'remarks' => '', 'internal' => '',
            ],
            'inclusions' => '', 'exclusions' => '',
            'options' => ['prices' => true, 'branding' => $trip->segment !== 'b2b', 'days' => true, 'photos' => true, 'inclusions' => true, 'terms' => true],
        ];
    }

    public function create(Trip $trip, array $data): Quote
    {
        return DB::transaction(function () use ($trip, $data) {
            Trip::whereKey($trip->id)->lockForUpdate()->first();
            $trip->quotes()->whereIn('status', ['sent'])->update(['status' => 'revised']);
            $quote = $trip->quotes()->create([
                'user_id' => auth()->id(), 'version' => (int) $trip->quotes()->max('version') + 1, 'token' => Str::random(32), 'data' => $data,
            ] + $this->totals($data));
            if ($trip->stage === 'new') {
                $trip->update(['stage' => 'in_progress', 'contacted_at' => $trip->contacted_at ?? now()]);
            }
            $trip->log('quote', "Quote Q{$quote->version} created");

            return $quote;
        });
    }

    public function totals(array $data): array
    {
        $p = self::price($data);

        return ['cost' => $p['cost'], 'markup' => $p['markup'], 'discount' => $p['discount'], 'tax' => $p['tax'], 'selling' => $p['selling']];
    }

    /**
     * Customer said yes. Creates every downstream record once, however many times it is triggered.
     */
    public function convert(Quote $quote): Trip
    {
        return DB::transaction(function () use ($quote) {
            $trip = Trip::whereKey($quote->trip_id)->lockForUpdate()->first();
            if ($trip->converted_at) {
                abort_if($quote->fresh()->status !== 'accepted', 409, 'This trip is already confirmed with another quotation. Use an amendment to change it.');

                return $trip;
            }
            $quote->refresh();
            $d = $quote->data;
            abort_if(empty($d['start_date']), 422, 'Add the travel start date before confirming this quotation.');

            $quote->update(['status' => 'accepted', 'accepted_at' => now()]);
            $trip->quotes()->where('id', '!=', $quote->id)->whereIn('status', ['draft', 'sent'])->update(['status' => 'revised']);

            $commission = $trip->agent ? round(($quote->selling - $quote->tax) * $trip->agent->commission_percent / 100, 2) : 0;
            $trip->update([
                'stage' => 'converted', 'converted_at' => now(), 'contacted_at' => $trip->contacted_at ?? now(), 'drop_reason' => null,
                'package_amount' => $quote->selling, 'tax_amount' => $quote->tax, 'estimated_cost' => $quote->cost, 'commission' => $commission,
                'destination' => $d['destination'] ?? $trip->destination, 'cities' => $d['cities'] ?? $trip->cities, 'start_date' => $d['start_date'],
                'nights' => (int) $d['nights'], 'adults' => (int) $d['adults'], 'children' => (int) $d['children'],
            ]);

            $this->createBookings($trip, $quote);

            $start = Carbon::parse($d['start_date']);
            $credit = $trip->agent?->credit_days ?? 0;
            if ($credit > 0) {
                $trip->instalments()->create(['label' => "Agent credit ({$credit} days)", 'amount' => $quote->selling, 'due_date' => now()->addDays($credit)]);
            } else {
                $advance = round($quote->selling / 2);
                $final = $start->copy()->subDays(7);
                $trip->instalments()->create(['label' => 'Advance', 'amount' => $advance, 'due_date' => today()]);
                $trip->instalments()->create(['label' => 'Balance', 'amount' => $quote->selling - $advance, 'due_date' => $final->isPast() ? today() : $final]);
            }

            $trip->log('converted', "Quote Q{$quote->version} accepted. Trip confirmed at ".Settings::inr($quote->selling));
            $lead = app(LeadService::class);
            $lead->alertModule('operations', 'New confirmed trip', "{$trip->code} · {$trip->customer->name} · {$trip->destination}", "/trips/{$trip->id}?tab=bookings");
            $lead->alert($trip->user_id, 'Trip confirmed', "{$trip->code} · {$trip->customer->name}", "/trips/{$trip->id}");

            return $trip->refresh();
        });
    }

    private function createBookings(Trip $trip, Quote $quote): void
    {
        $d = $quote->data;
        $start = Carbon::parse($d['start_date']);
        $pax = (int) $d['adults'] + (int) $d['children'];
        $day = fn ($n) => $start->copy()->addDays(max(1, (int) $n) - 1);
        $make = fn (string $key, array $a) => Booking::firstOrCreate(
            ['source_key' => "q{$quote->id}-{$key}"], $a + ['trip_id' => $trip->id, 'quote_id' => $quote->id, 'pax' => $pax]
        );

        $night = 1;
        foreach ($d['hotels'] ?? [] as $i => $h) {
            $from = $day($h['from_night'] ?? $night);
            $nights = max(1, (int) ($h['nights'] ?? 1));
            $night = (int) ($h['from_night'] ?? $night) + $nights;
            $hotel = ! empty($h['hotel_id']) ? Hotel::find($h['hotel_id']) : null;
            $make("h$i", [
                'type' => 'hotel', 'title' => $h['hotel'] ?? 'Hotel to be decided', 'city' => $h['city'] ?? null, 'hotel_id' => $hotel?->id, 'supplier_id' => $hotel?->supplier_id,
                'start_date' => $from, 'end_date' => $from->copy()->addDays($nights), 'nights' => $nights, 'qty' => max(1, (int) ($h['rooms'] ?? 1)),
                'room' => $h['room'] ?? null, 'meal' => $h['meal'] ?? null, 'quoted_cost' => self::hotelTotal($h),
                'details' => ['special' => $h['special'] ?? '', 'extra_beds' => (int) ($h['aweb_qty'] ?? 0) + (int) ($h['cweb_qty'] ?? 0)],
            ]);
        }

        // One vehicle for several days is one booking with the vendor.
        foreach (collect($d['transport'] ?? [])->groupBy(fn ($t) => $t['cab_type'] ?? 'Cab')->values() as $i => $rows) {
            $first = $rows->first();
            $make("t$i", [
                'type' => 'transport', 'title' => $first['cab_type'] ?? 'Cab', 'start_date' => $day($rows->min('day')), 'end_date' => $day($rows->max('day')),
                'qty' => max(1, (int) $rows->max('qty')), 'nights' => max(1, $rows->max('day') - $rows->min('day') + 1),
                'quoted_cost' => $rows->sum(fn ($t) => (float) ($t['cost'] ?? 0) * (float) ($t['qty'] ?? 1)),
                'details' => ['route' => $rows->pluck('service')->filter()->implode(', ')],
            ]);
        }

        foreach ($d['activities'] ?? [] as $i => $a) {
            $make("a$i", [
                'type' => 'activity', 'title' => $a['name'] ?? 'Activity', 'supplier_id' => $a['supplier_id'] ?? null, 'start_date' => $day($a['day'] ?? 1),
                'end_date' => $day($a['day'] ?? 1), 'qty' => max(1, (int) ($a['qty'] ?? 1)), 'quoted_cost' => (float) ($a['price'] ?? 0) * (float) ($a['qty'] ?? 1),
            ]);
        }

        foreach ($d['others'] ?? [] as $i => $o) {
            $make("o$i", [
                'type' => in_array($o['type'] ?? '', ['flight', 'visa', 'service']) ? $o['type'] : 'service', 'title' => $o['name'] ?? 'Service',
                'start_date' => $start, 'end_date' => $start, 'quoted_cost' => (float) ($o['cost'] ?? 0),
            ]);
        }
    }

    public static function message(string $template, Quote $quote): string
    {
        $t = $quote->trip;
        $n = (int) ($quote->data['nights'] ?? $t->nights);

        return Settings::fill(Settings::get("templates.$template"), [
            'name' => $t->customer->name, 'destination' => $quote->data['destination'] ?? $t->destination, 'duration' => $n.'N/'.($n + 1).'D',
            'price' => ($quote->data['options']['prices'] ?? true) ? 'Package price: '.Settings::inr($quote->selling) : '',
            'link' => url('/q/'.$quote->token), 'brand' => ($quote->data['options']['branding'] ?? true) ? ($t->brand?->name ?? Settings::get('org.name')) : ($t->agent?->agency_name ?? ''),
        ]);
    }
}
