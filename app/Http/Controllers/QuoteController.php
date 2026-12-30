<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityRate;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelRate;
use App\Models\Package;
use App\Models\Quote;
use App\Models\Trip;
use App\Models\TransportRate;
use App\Services\LeadService;
use App\Services\QuoteService;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class QuoteController extends Controller
{
    public function __construct(private QuoteService $quotes) {}

    public function index(Request $r)
    {
        $like = $this->search($r->q);
        $q = Quote::with('trip:id,code,customer_id,destination,user_id,brand_id', 'trip.customer:id,name,phone', 'user:id,name')
            ->whereHas('trip', fn ($t) => $t->visibleTo($r->user())->when($like, fn ($t) => $t->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('destination', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)))));
        $counts = (clone $q)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return ['counts' => $counts, 'page' => $q->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))->latest('id')->paginate(min(200, (int) ($r->per_page ?: 10)))
            ->through(fn ($x) => collect($x->toArray())->except('data')->all() + ['nights' => $x->data['nights'] ?? 0])];
    }

    public function show(Quote $quote)
    {
        $this->guardTrip($quote->trip);
        $quote->load('trip.customer', 'trip.brand', 'trip.agent', 'trip.user:id,name');

        return ['quote' => $quote, 'price' => QuoteService::price($quote->data), 'whatsapp' => QuoteService::message('whatsapp_quote', $quote),
            'email' => ['subject' => QuoteService::message('email_subject', $quote), 'body' => QuoteService::message('email_body', $quote)],
            'link' => url('/q/'.$quote->token), 'versions' => $quote->trip->quotes()->orderBy('version')->get(['id', 'version', 'status', 'title'])];
    }

    /** From scratch, from an existing quotation or from a saved package. */
    public function store(Request $r, Trip $trip)
    {
        $this->guardTrip($trip);
        $d = $r->validate(['from_quote' => 'nullable|exists:quotes,id', 'package_id' => 'nullable|exists:packages,id']);
        abort_if($trip->converted_at, 422, 'This trip is already confirmed. Use an amendment to change it.');
        $data = $this->quotes->blank($trip);
        if (! empty($d['from_quote'])) {
            $src = Quote::with('trip')->find($d['from_quote']);
            $this->guardTrip($src->trip);
            $data = $src->trip_id === $trip->id ? $src->data : array_merge($src->data, collect($this->quotes->basics($trip))->only('start_date', 'adults', 'children', 'child_ages', 'foc')->all());
        } elseif (! empty($d['package_id'])) {
            $data = $this->fromPackage(Package::find($d['package_id']), $data);
        }

        return $this->quotes->create($trip, $data);
    }

    private function fromPackage(Package $p, array $data): array
    {
        $x = $p->data;
        foreach (['days', 'hotels', 'transport', 'activities', 'others', 'inclusions', 'exclusions'] as $k) {
            if (isset($x[$k])) {
                $data[$k] = $x[$k];
            }
        }

        return ['nights' => $p->nights, 'cities' => $p->cities, 'destination' => $p->destination?->name ?? $data['destination']] + $data;
    }

    public function update(Request $r, Quote $quote)
    {
        $this->guardTrip($quote->trip);
        abort_if($quote->status === 'accepted', 422, 'An accepted quotation is locked.');
        $d = $r->validate([
            'data' => 'required|array', 'data.nights' => 'required|integer|min:0|max:60', 'data.adults' => 'required|integer|min:1|max:500', 'data.children' => 'nullable|integer|min:0|max:200',
            'data.start_date' => 'nullable|date', 'data.days' => 'array|max:61', 'data.hotels' => 'array|max:100', 'data.transport' => 'array|max:200', 'data.activities' => 'array|max:200', 'data.others' => 'array|max:100',
            'data.hotels.*.hotel_id' => 'nullable|exists:hotels,id', 'title' => 'nullable|string|max:190',
        ]);
        $data = $r->input('data');
        $data['children'] = (int) ($data['children'] ?? 0);
        $quote->update(['data' => $data, 'title' => $d['title'] ?? $quote->title] + $this->quotes->totals($data));
        // One log line per editing session, not one per autosave.
        $recent = Activity::where(['trip_id' => $quote->trip_id, 'type' => 'itinerary', 'user_id' => $r->user()->id])->where('created_at', '>', now()->subMinutes(30))->exists();
        $recent || $quote->trip->log('itinerary', "Itinerary updated in Q{$quote->version}");

        return ['quote' => $quote, 'price' => QuoteService::price($data), 'whatsapp' => QuoteService::message('whatsapp_quote', $quote->load('trip.customer', 'trip.brand', 'trip.agent')),
            'email' => ['subject' => QuoteService::message('email_subject', $quote), 'body' => QuoteService::message('email_body', $quote)]];
    }

    private function checkMarkup(Quote $quote): void
    {
        $min = (float) Settings::get('org.min_markup');
        abort_if(QuoteService::price($quote->data)['markup_percent'] < $min && ! auth()->user()->allowed('all_trips'), 422, "Markup is below the minimum of {$min}%. Ask a manager to approve this price.");
    }

    public function send(Request $r, Quote $quote)
    {
        $trip = $this->guardTrip($quote->trip);
        $d = $r->validate(['via' => 'required|in:whatsapp,email,link', 'to' => 'nullable|email', 'subject' => 'nullable|string|max:190', 'body' => 'nullable|string|max:5000']);
        abort_if($quote->selling <= 0, 422, 'Add services and a price before sharing this quotation.');
        $this->checkMarkup($quote);
        if ($d['via'] === 'email') {
            abort_if(in_array(config('mail.default'), ['log', 'array']), 422, 'Email is not set up yet. Add the SMTP details, or share on WhatsApp.');
            abort_unless($d['to'] ?? $trip->customer->email, 422, 'Add the guest email first.');
            $pdf = $this->render($quote)->output();
            Mail::raw($d['body'] ?? QuoteService::message('email_body', $quote), fn ($m) => $m->to($d['to'] ?? $trip->customer->email)
                ->subject($d['subject'] ?? QuoteService::message('email_subject', $quote))->attachData($pdf, "{$trip->code}-Q{$quote->version}.pdf"));
        }
        if ($quote->status === 'draft') {
            $quote->update(['status' => 'sent', 'sent_at' => now()]);
        }
        if (in_array($trip->stage, ['new', 'in_progress'])) {
            $trip->update(['stage' => 'quote_sent', 'contacted_at' => $trip->contacted_at ?? now()]);
        }
        $trip->log('sent', "Quote Q{$quote->version} shared by ".['whatsapp' => 'WhatsApp', 'email' => 'email', 'link' => 'web link'][$d['via']]);

        return ['ok' => true];
    }

    public function convert(Quote $quote)
    {
        $this->guardTrip($quote->trip);
        $this->checkMarkup($quote);

        return $this->quotes->convert($quote);
    }

    public function savePackage(Request $r, Quote $quote)
    {
        $this->guardTrip($quote->trip);
        $d = $r->validate(['name' => 'required|string|max:120', 'category' => 'nullable|string|max:40']);
        $x = $quote->data;
        $dest = Destination::where('name', $x['destination'] ?? '')->first();

        return Package::create($d + ['destination_id' => $dest?->id, 'cities' => $x['cities'] ?? null, 'nights' => $x['nights'], 'photo' => $dest?->photo,
            'price_per_person' => round($quote->selling / QuoteService::price($x)['pax']), 'data' => collect($x)->only('days', 'hotels', 'transport', 'activities', 'others', 'inclusions', 'exclusions')->all()]);
    }

    // ---- rates ----

    /** Everything the builder needs to fill itself for one destination. */
    public function library(Request $r)
    {
        $dest = Destination::where('name', $r->destination)->first();
        $by = fn ($q) => $q->when($dest, fn ($q) => $q->where(fn ($w) => $w->where('destination_id', $dest->id)->orWhereNull('destination_id')));

        return [
            'photo' => $dest?->photo, 'tagline' => $dest?->tagline, 'cities' => $dest?->cities,
            'sightseeings' => $dest ? $dest->sightseeings()->orderBy('city')->get() : [],
            'hotels' => $by(Hotel::query())->with('rates')->orderBy('city')->orderBy('star')->get(),
            'transport' => $by(TransportRate::query())->orderBy('route')->get(), 'activities' => $by(ActivityRate::query())->orderBy('name')->get(),
            'packages' => Package::when($dest, fn ($q) => $q->where('destination_id', $dest->id))->get(['id', 'name', 'nights', 'price_per_person']),
        ];
    }

    /** Rate master price for each night-block: exact season, room and meal first, then the nearest match. */
    public function prices(Request $r)
    {
        $d = $r->validate(['start_date' => 'required|date', 'hotels' => 'required|array']);
        $start = \Illuminate\Support\Carbon::parse($d['start_date']);

        return collect($d['hotels'])->map(function ($h) use ($start) {
            if (empty($h['hotel_id'])) {
                return $h + ['rate_note' => 'Select a hotel from the master'];
            }
            $on = $start->copy()->addDays(max(1, (int) ($h['from_night'] ?? 1)) - 1)->toDateString();
            $rates = HotelRate::where('hotel_id', $h['hotel_id'])->where('from_date', '<=', $on)->where('to_date', '>=', $on)->get();
            $rate = $rates->sortByDesc(fn ($x) => ($x->room === ($h['room'] ?? '')) * 2 + ($x->meal === ($h['meal'] ?? '')))->first();
            if (! $rate) {
                return ['rate_note' => 'No rate for this date'] + $h;
            }

            return ['double' => $rate->double_rate, 'aweb' => $rate->aweb, 'cweb' => $rate->cweb, 'cwoeb' => $rate->cwoeb, 'room' => $rate->room, 'meal' => $rate->meal, 'rate_note' => ''] + $h;
        });
    }

    /** Build a full first draft from the destination's own sightseeing, hotels and rates. */
    public function draft(Request $r, Quote $quote)
    {
        $this->guardTrip($quote->trip);
        $d = $r->validate(['nights' => 'required|integer|min:0|max:30', 'stays' => 'array', 'stays.*.city' => 'required|string', 'stays.*.nights' => 'required|integer|min:1', 'star' => 'nullable|integer|min:1|max:5', 'cab_type' => 'nullable|string', 'adults' => 'required|integer|min:1', 'children' => 'nullable|integer|min:0', 'start_date' => 'nullable|date']);
        $dest = Destination::where('name', $r->input('destination'))->first();
        abort_unless($dest, 422, 'Select a destination from the master to generate a draft.');

        $nights = $d['nights'];
        $first = trim(explode(',', $dest->cities ?: $dest->name)[0]);
        $cityOf = collect($d['stays'] ?? [])->flatMap(fn ($s) => array_fill(0, $s['nights'], $s['city']))->pad($nights, $first)->take($nights)->values();
        $sights = $dest->sightseeings()->orderBy('id')->get()->groupBy('city');
        $used = [];
        $days = $transport = [];
        $cab = ($d['cab_type'] ?? null) ?: 'Innova Crysta';
        $rates = TransportRate::where('destination_id', $dest->id)->get();
        $cabRates = $rates->where('cab_type', $cab)->whenEmpty(fn () => $rates);
        for ($i = 0; $i <= $nights; $i++) {
            $city = $cityOf[$i] ?? $cityOf->last() ?? $first;
            $prev = $i > 0 ? $cityOf[$i - 1] : null;
            $last = $i === $nights && $nights > 0;
            $moved = $prev && ! $last && $prev !== $city;
            $here = $last ? [] : collect($sights[$city] ?? [])->reject(fn ($s) => in_array($s->id, $used))->take($i === 0 || $moved ? 1 : 2)->all();
            foreach ($here as $s) {
                $used[] = $s->id;
            }
            $names = collect($here)->pluck('name')->implode(', ');
            $title = match (true) {
                $i === 0 => "Arrive $city".($names ? " · $names" : ''), $last => "Departure from $city", $moved => "$prev → $city".($names ? " · $names" : ''), default => $names ?: "Day at leisure in $city"
            };
            $text = collect($here)->pluck('description')->filter()->implode(' ');
            $lead = $i === 0 ? 'Pick-up on arrival and hotel check-in. ' : ($last ? 'Breakfast, check-out and drop for your onward journey. Tour ends with sweet memories.' : ($moved ? "Check-out and drive to $city. " : ''));
            $days[] = ['title' => $title, 'description' => trim($lead.$text.($last ? '' : " Night in $city.")), 'city' => $last ? '' : $city, 'photo' => collect($here)->pluck('photo')->filter()->first() ?? $dest->photo,
                'meals' => $i === 0 ? 'D' : ($last ? 'B' : 'B, D'), 'transfer' => "$cab · ".($i === 0 ? 'pick-up' : ($last ? 'drop' : ($moved ? 'transfer' : 'sightseeing'))), 'activity' => ''];
            $route = $cabRates->first(fn ($t) => $moved ? str_contains($t->route, $prev) && str_contains($t->route, $city) : str_contains($t->route, $city)) ?? $cabRates->first();
            $transport[] = ['day' => $i + 1, 'service' => $title, 'cab_type' => $cab, 'qty' => 1, 'cost' => $route?->price ?? 0];
        }

        $hotels = [];
        $n = 1;
        $pax = $d['adults'];
        foreach ($cityOf->chunkWhile(fn ($c, $k, $chunk) => $c === $chunk->last()) as $block) {
            $h = Hotel::where('city', $block->first())->orderByRaw('abs(star - ?)', [$d['star'] ?? 3])->first();
            $hotels[] = ['city' => $block->first(), 'hotel_id' => $h?->id, 'hotel' => $h?->name ?? '', 'star' => $h?->star ?? ($d['star'] ?? 3), 'room' => 'Deluxe', 'meal' => 'CP', 'from_night' => $n, 'nights' => $block->count(),
                'rooms' => max(1, intdiv($pax, 2)), 'double' => 0, 'aweb_qty' => $pax > 2 ? $pax % 2 : 0, 'aweb' => 0, 'cweb_qty' => (int) ($d['children'] ?? 0), 'cweb' => 0, 'cwoeb_qty' => 0, 'cwoeb' => 0, 'special' => '', 'special_cost' => 0];
            $n += $block->count();
        }
        if (! empty($d['start_date']) && $hotels) {
            $hotels = $this->prices(new Request(['start_date' => $d['start_date'], 'hotels' => $hotels]));
        }

        return compact('days', 'transport', 'hotels');
    }

    // ---- guest view ----

    private function publicData(Quote $quote): array
    {
        $t = $quote->trip->load('customer', 'brand', 'agent');
        $x = $quote->data;
        $o = ($x['options'] ?? []) + ['prices' => true, 'branding' => true, 'days' => true, 'photos' => true, 'inclusions' => true, 'terms' => true];
        $price = QuoteService::price($x);
        $dest = Destination::where('name', $x['destination'] ?? '')->first();
        $org = Settings::get('org');

        return [
            'code' => $t->code, 'version' => $quote->version, 'status' => $quote->status, 'locked' => (bool) $t->converted_at, 'expired' => $quote->status === 'revised',
            'guest' => trim(($t->customer->salutation ? $t->customer->salutation.' ' : '').$t->customer->name),
            'brand' => $o['branding'] ? ['name' => $t->brand?->name ?? $org['name'], 'tagline' => $org['tagline'], 'phone' => $t->brand?->phone ?: $org['phone'], 'email' => $t->brand?->email ?: $org['email'], 'address' => $org['address'], 'gstin' => $org['gstin'],
                'logo' => $t->brand?->logo ?: '/img/logo.png'] : ($t->agent ? ['name' => $t->agent->agency_name, 'phone' => $t->agent->phone, 'email' => $t->agent->email, 'logo' => null, 'tagline' => '', 'address' => '', 'gstin' => ''] : null),
            'destination' => $x['destination'] ?? '', 'tagline' => $dest?->tagline, 'photo' => $dest?->photo ?? '/img/travel.jpg', 'cities' => $x['cities'] ?? '', 'start_date' => $x['start_date'] ?? null,
            'nights' => (int) ($x['nights'] ?? 0), 'adults' => (int) ($x['adults'] ?? 0), 'children' => (int) ($x['children'] ?? 0), 'options' => $o,
            'price' => $o['prices'] ? $quote->selling : null, 'per_person' => $o['prices'] && ($x['pricing']['show_per_person'] ?? false) ? round($quote->selling / $price['pax']) : null,
            'gst' => (float) ($x['pricing']['gst'] ?? 0),
            // Never expose internal cost, markup or notes to the guest.
            'days' => $o['days'] ? collect($x['days'] ?? [])->map(fn ($d) => collect($d)->only('title', 'description', 'city', 'photo', 'meals', 'transfer', 'activity'))->all() : [],
            'hotels' => collect($x['hotels'] ?? [])->map(fn ($h) => collect($h)->only('city', 'hotel', 'star', 'nights', 'room', 'meal', 'rooms', 'special'))->all(),
            'activities' => collect($x['activities'] ?? [])->map(fn ($a) => collect($a)->only('day', 'name', 'qty', 'unit'))->all(),
            'others' => collect($x['others'] ?? [])->pluck('name')->filter()->values(),
            'remarks' => $x['pricing']['remarks'] ?? '', 'inclusions' => $o['inclusions'] ? ($x['inclusions'] ?? '') : '', 'exclusions' => $o['inclusions'] ? ($x['exclusions'] ?? '') : '',
            'terms' => $o['terms'] ? Settings::get('terms') : '', 'bank' => $o['terms'] && $o['branding'] ? $org['bank'] : '',
        ];
    }

    public function preview(Quote $quote)
    {
        $this->guardTrip($quote->trip);

        return $this->publicData($quote);
    }

    public function guest(Request $r, string $token)
    {
        $quote = Quote::where('token', $token)->firstOrFail();
        // Staff opening the link should not count as the guest reading it.
        if (! $r->user() && $quote->status !== 'draft') {
            $quote->increment('views', 1, ['last_viewed_at' => now()]);
            $quote->trip->log('opened', "Quote Q{$quote->version} opened by guest (view {$quote->views})");
            if ($quote->views === 1) {
                app(LeadService::class)->alert($quote->trip->user_id, 'Guest opened your quote', "{$quote->trip->customer->name} · Q{$quote->version}", "/trips/{$quote->trip_id}");
            }
        }

        return $this->publicData($quote);
    }

    public function guestAccept(string $token)
    {
        $quote = Quote::where('token', $token)->firstOrFail();
        abort_unless(in_array($quote->status, ['sent', 'accepted']), 422, 'This quotation is no longer open. Please contact us for the latest version.');
        $this->quotes->convert($quote);
        $quote->trip->log('accepted', "Guest accepted Q{$quote->version} online");

        return $this->publicData($quote->refresh());
    }

    private function render(Quote $quote)
    {
        return Pdf::loadView('pdf.quote', ['q' => $this->publicData($quote)])->setPaper('a4');
    }

    public function pdf(Quote $quote)
    {
        $this->guardTrip($quote->trip);

        return $this->render($quote)->download("{$quote->trip->code}-Q{$quote->version}.pdf");
    }

    public function guestPdf(string $token)
    {
        $quote = Quote::where('token', $token)->firstOrFail();

        return $this->render($quote)->download("{$quote->trip->code}.pdf");
    }
}
