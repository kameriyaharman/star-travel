<?php

namespace Database\Seeders;

use App\Models\ActivityRate;
use App\Models\Agent;
use App\Models\Brand;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelRate;
use App\Models\Integration;
use App\Models\Package;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\TransportRate;
use App\Models\Trip;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\WhatsappAccount;
use App\Services\FinanceService;
use App\Services\LeadService;
use App\Services\QuoteService;
use App\Services\WhatsappService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Sample business that walks through the five demo scenarios in the development plan. All people are fictional. */
class DemoSeeder extends Seeder
{
    private LeadService $leads;

    private QuoteService $quotes;

    private array $dest = [];

    private array $hotel = [];

    private array $sup = [];

    private int $phone = 9800000100;

    public function run(): void
    {
        mt_srand(7);
        $this->leads = app(LeadService::class);
        $this->quotes = app(QuoteService::class);
        $real = now();

        $this->people();
        $this->masters();
        $this->history($real);
        $this->pipeline($real);
        $this->chats($real);
        Carbon::setTestNow();
        Auth::logout();
        // Reminders that built up while seeding would only be noise.
        \App\Models\Alert::query()->update(['read_at' => $real]);
        \App\Models\Alert::latest('id')->limit(12)->get()->each->update(['read_at' => null]);
    }

    private function people(): void
    {
        $pw = config('crm.demo_password') ?: Str::password(12, symbols: false);
        $this->command?->warn('Demo password for every login: '.(config('crm.demo_password') ? '(DEMO_PASSWORD)' : $pw));
        $d = '@startravels.demo';
        foreach ([['Raghav', 'super_admin', 'both', 0], ['Priyanka', 'finance_manager', 'both', 0], ['Rachna', 'ops_manager', 'both', 0], ['Neha', 'data_operator', 'both', 0],
            ['Ayushi', 'sales_exec', 'both', 1], ['Shisham', 'sales_exec', 'both', 1], ['Sarthak', 'sales_exec', 'both', 1], ['Aman', 'sales_exec', 'both', 1], ['Priya', 'sales_exec', 'both', 1]] as [$n, $role, $team, $l]) {
            User::create(['name' => $n, 'email' => strtolower($n).$d, 'role' => $role, 'team' => $team, 'takes_leads' => (bool) $l, 'password' => $pw]);
        }
        foreach ([['Ujjain Tours', 'UT', '#E8760A', 18000, 12000], ['Ujjain Yatra', 'UY', '#7E140C', 9000, 6500], ['Visit Ujjain', 'VU', '#0D9488', 12000, 0], ['Ujjain Trip', 'TR', '#2563EB', 15000, 8000], ['MP Yatra', 'MP', '#7C3AED', 7000, 9500], ['Star Travels', 'ST', '#B45309', 21000, 14000]] as [$n, $c, $col, $g, $m]) {
            $b = Brand::create(['name' => $n, 'code' => $c, 'color' => $col, 'google_spend' => $g, 'meta_spend' => $m, 'google_ads' => "$n Search", 'meta_ads' => $m ? "$n Reels" : null]);
            Integration::create(['brand_id' => $b->id, 'name' => "$n website", 'type' => 'website', 'key' => Str::random(40)]);
        }
        foreach ([['Shree Holidays', 'Manish Joshi', 12, 5, 15], ['Travel Nest Indore', 'Kavita Rao', 10, 8, 30], ['Bharat Darshan Co', 'Imran Sheikh', 11, 6, 7]] as [$a, $p, $mk, $cm, $cr]) {
            Agent::create(['agency_name' => $a, 'agent_name' => $p, 'phone' => (string) $this->phone++, 'markup_percent' => $mk, 'commission_percent' => $cm, 'credit_days' => $cr, 'address' => 'Indore, Madhya Pradesh']);
        }
    }

    private function masters(): void
    {
        $dest = [
            ['Ujjain', 'UJN', 'INR', 'City of Mahakal', 'Ujjain, Omkareshwar, Indore', 'travel', [['Ujjain', 'Mahakaleshwar Temple', '3 hrs', 'Darshan at the Mahakaleshwar Jyotirlinga.'], ['Ujjain', 'Ram Ghat Shipra Aarti', '1 hr', 'Evening aarti on the banks of the Shipra river.'], ['Ujjain', 'Kal Bhairav and Mangalnath', 'Half day', 'Visit Kal Bhairav, Mangalnath and Sandipani Ashram.'],
                ['Omkareshwar', 'Omkareshwar Jyotirlinga', 'Full day', 'Drive to Omkareshwar for darshan and the Narmada parikrama path.'], ['Indore', 'Rajwada and Sarafa', '4 hrs', 'Rajwada palace, Lal Bagh and the Sarafa food street.']]],
            ['Kashmir', 'KSH', 'INR', 'Paradise on Earth', 'Srinagar, Gulmarg, Pahalgam, Sonamarg', 'kashmir', [['Srinagar', 'Mughal Gardens', '3 hrs', 'Nishat, Shalimar and Chashme Shahi gardens.', 'mughal'], ['Srinagar', 'Sonamarg excursion', 'Full day', 'Drive to Sonamarg for Thajiwas glacier and Sindh river views.', 'sonamarg'], ['Gulmarg', 'Gulmarg Gondola', 'Phase 1 / 2', 'Gondola ride and snow point.', 'gondola'], ['Pahalgam', 'Betaab Valley', 'Local cab', 'Valley tour by local union cab.', 'betaab'], ['Pahalgam', 'Aru Valley', 'Local cab', 'Meadows and Lidder river walk.', 'pahalgam']]],
            ['Goa', 'GOA', 'INR', 'Sun, sand and sea', 'North Goa, South Goa', 'goa', [['North Goa', 'North Goa beaches', 'Full day', 'Calangute, Baga and Fort Aguada.'], ['South Goa', 'Old Goa churches', 'Half day', 'Basilica of Bom Jesus and Panjim.']]],
            ['Kerala', 'KER', 'INR', "God's Own Country", 'Munnar, Thekkady, Alleppey, Kochi', 'kerala', [['Munnar', 'Tea gardens', 'Half day', 'Tea museum and viewpoints.'], ['Alleppey', 'Backwater cruise', 'Full day', 'Houseboat cruise on the backwaters.']]],
            ['Dubai', 'DXB', 'AED', 'City of the future', 'Dubai, Abu Dhabi', 'dubai', [['Dubai', 'Desert safari', '6 hrs', 'Dune drive with barbecue dinner.'], ['Dubai', 'Dubai city tour', 'Half day', 'Marina, Jumeirah and Dubai Frame.']]],
            ['Manali', 'MNL', 'INR', 'Valley of the Gods', 'Manali, Solang', 'manali', [['Manali', 'Hadimba Temple', '2 hrs', 'Cedar forest temple and Mall Road.'], ['Solang', 'Solang Valley', 'Full day', 'Snow activities and Atal Tunnel.', 'sonamarg']]],
        ];
        foreach ($dest as [$n, $c, $cur, $tag, $cities, $photo, $sights]) {
            $d = $this->dest[$n] = Destination::create(['name' => $n, 'code' => $c, 'currency' => $cur, 'tagline' => $tag, 'cities' => $cities, 'photo' => "/img/$photo.jpg"]);
            foreach ($sights as $s) {
                $d->sightseeings()->create(['city' => $s[0], 'name' => $s[1], 'duration' => $s[2], 'description' => $s[3], 'photo' => '/img/'.($s[4] ?? $photo).'.jpg']);
            }
        }
        $y = now()->year;
        foreach ([['Hotel Bhavya', 'Ujjain', 'Ujjain', 3, 'CP', 'Deluxe', 2000, 30], ['Hotel Shipra Residency', 'Ujjain', 'Ujjain', 4, 'CP', 'Premium', 3750, 15], ['Mahakal Palace', 'Ujjain', 'Ujjain', 3, 'CP', 'Deluxe', 2400, 20], ['Narmada View Resort', 'Omkareshwar', 'Ujjain', 3, 'MAP', 'Deluxe', 2800, 15], ['Indore Grand', 'Indore', 'Ujjain', 4, 'CP', 'Deluxe', 3200, 30],
            ['Hotel Snow Valley', 'Srinagar', 'Kashmir', 3, 'MAP', 'Deluxe', 6500, 15, 1800, 1200, 800], ['Hotel Pine Spring', 'Gulmarg', 'Kashmir', 3, 'MAP', 'Deluxe', 8500, 15, 2200, 1400, 900], ['Hotel River View', 'Pahalgam', 'Kashmir', 3, 'MAP', 'Deluxe', 7000, 15, 1800, 1200, 800], ['Hotel Lake Crown', 'Srinagar', 'Kashmir', 4, 'MAP', 'Premium', 9800, 7, 2600, 1800, 1100],
            ['Palm Bay Resort', 'North Goa', 'Goa', 3, 'CP', 'Deluxe', 4200, 15], ['Backwater Retreat', 'Alleppey', 'Kerala', 4, 'MAP', 'Premium', 7800, 15], ['Tea Valley Inn', 'Munnar', 'Kerala', 3, 'CP', 'Deluxe', 4600, 15], ['Marina Stay Dubai', 'Dubai', 'Dubai', 4, 'CP', 'Deluxe', 9500, 7], ['Snow Peak Manali', 'Manali', 'Manali', 3, 'MAP', 'Deluxe', 4800, 15]] as $h) {
            $s = Supplier::create(['type' => 'hotel', 'name' => $h[0], 'city' => $h[1], 'phone' => (string) $this->phone++, 'settlement_days' => $h[7], 'preferred_mode' => 'Bank transfer']);
            $x = $this->hotel[$h[0]] = Hotel::create(['name' => $h[0], 'city' => $h[1], 'star' => $h[3], 'destination_id' => $this->dest[$h[2]]->id, 'supplier_id' => $s->id, 'photo' => '/img/hotel'.(1 + $h[3] % 2).'.jpg']);
            foreach ([[$h[5], 1], ['Suite', 1.6]] as [$room, $f]) {
                HotelRate::create(['hotel_id' => $x->id, 'from_date' => "$y-01-01", 'to_date' => ($y + 1).'-12-31', 'meal' => $h[4], 'room' => $room, 'double_rate' => $h[6] * $f, 'aweb' => $h[8] ?? round($h[6] * .3), 'cweb' => $h[9] ?? round($h[6] * .2), 'cwoeb' => $h[10] ?? round($h[6] * .12)]);
            }
        }
        foreach ([['Mahadev Tour and Travels', 'cab', 30], ['Poonam Travels', 'cab', 15], ['Valley Cabs Srinagar', 'cab', 7], ['Mahakal Seva Kendra', 'activity', 7], ['Gulmarg Gondola Desk', 'activity', 0]] as [$n, $t, $days]) {
            $this->sup[$n] = Supplier::create(['type' => $t, 'name' => $n, 'city' => str_contains($n, 'Srinagar') || str_contains($n, 'Gulmarg') ? 'Srinagar' : 'Ujjain', 'phone' => (string) $this->phone++, 'settlement_days' => $days, 'preferred_mode' => 'UPI']);
        }
        foreach ([['Ujjain', 'Indore airport → Ujjain', 'Dzire', 4, 1800], ['Ujjain', 'Ujjain local sightseeing', 'Dzire', 4, 2000], ['Ujjain', 'Ujjain → Omkareshwar → Ujjain', 'Dzire', 4, 3800], ['Ujjain', 'Ujjain → Indore', 'Dzire', 4, 1900], ['Ujjain', 'Ujjain local sightseeing', 'Ertiga', 6, 2800], ['Ujjain', 'Ujjain → Omkareshwar → Ujjain', 'Ertiga', 6, 4800], ['Ujjain', 'Ujjain local sightseeing', 'Traveller', 12, 5500], ['Ujjain', 'Ujjain → Omkareshwar → Ujjain', 'Traveller', 12, 8500],
            ['Kashmir', 'Srinagar airport + local', 'Innova Crysta', 6, 3200], ['Kashmir', 'Srinagar → Sonamarg → Srinagar', 'Innova Crysta', 6, 4200], ['Kashmir', 'Srinagar → Gulmarg', 'Innova Crysta', 6, 3000], ['Kashmir', 'Gulmarg → Pahalgam', 'Innova Crysta', 6, 5200], ['Kashmir', 'Pahalgam standby', 'Innova Crysta', 6, 3400], ['Kashmir', 'Pahalgam → Srinagar airport', 'Innova Crysta', 6, 3800], ['Kashmir', 'Srinagar → Gulmarg', 'Dzire', 4, 2200],
            ['Goa', 'North Goa sightseeing', 'Ertiga', 6, 3000], ['Kerala', 'Kochi → Munnar', 'Innova Crysta', 6, 5200], ['Dubai', 'Airport transfer', 'Innova Crysta', 6, 4500], ['Manali', 'Manali → Solang → Manali', 'Dzire', 4, 2600]] as [$d, $r, $c, $cap, $p]) {
            TransportRate::create(['destination_id' => $this->dest[$d]->id, 'route' => $r, 'cab_type' => $c, 'capacity' => $cap, 'price' => $p]);
        }
        foreach ([['Ujjain', 'VIP Darshan', 'Per person', 250, 'Mahakal Seva Kendra'], ['Ujjain', 'Bhasma Aarti assistance', 'Per person', 500, 'Mahakal Seva Kendra'], ['Ujjain', 'Tour guide', 'Per day', 1500, 'Mahakal Seva Kendra'], ['Ujjain', 'Narmada boat ride', 'Per boat', 800, null], ['Kashmir', 'Shikara ride (1 hr)', 'Per boat', 1200, null], ['Kashmir', 'Gulmarg Gondola Phase 1', 'Per person', 900, 'Gulmarg Gondola Desk'], ['Kashmir', 'Gulmarg Gondola Phase 2', 'Per person', 1100, 'Gulmarg Gondola Desk'], ['Dubai', 'Desert safari', 'Per person', 2800, null], ['Goa', 'Water sports combo', 'Per person', 1800, null]] as [$d, $n, $u, $p, $s]) {
            ActivityRate::create(['destination_id' => $this->dest[$d]->id, 'name' => $n, 'unit' => $u, 'price' => $p, 'supplier_id' => $s ? $this->sup[$s]->id : null]);
        }
        $pk = fn ($name, $d, $cat, $cities, $n, $pp, $data, $photo = null) => Package::create(['name' => $name, 'destination_id' => $this->dest[$d]->id, 'category' => $cat, 'cities' => $cities, 'nights' => $n, 'price_per_person' => $pp, 'photo' => $photo ?? $this->dest[$d]->photo, 'data' => $data]);
        $pk('Ujjain Mahakal Darshan', 'Ujjain', 'Pilgrimage', 'Ujjain, Omkareshwar, Indore', 2, 10900, $this->ujjain(2, 1, 'Hotel Bhavya', 2000, 'Dzire', 7700));
        $pk('Kashmir Family Delight', 'Kashmir', 'Family', 'Srinagar, Gulmarg, Pahalgam', 5, 27500, $this->kashmir());
        foreach ([['Goa Beach Holiday', 'Goa', 'Honeymoon', 'North Goa, South Goa', 4, 14900], ['Kerala Backwaters', 'Kerala', 'Honeymoon', 'Munnar, Thekkady, Alleppey', 6, 24800], ['Dubai Delight', 'Dubai', 'Group', 'City tour, Desert safari', 4, 52000], ['Manali Snow Escape', 'Manali', 'Family', 'Manali, Solang, Atal Tunnel', 4, 16500]] as $p) {
            $pk(...[...$p, $this->simple($p[1], $p[4])]);
        }
        $pk('Gulmarg Winter Special', 'Kashmir', 'Group', 'Gulmarg, Srinagar', 3, 19900, $this->simple('Kashmir', 3), '/img/sonamarg.jpg');
    }

    private function row(string $hotel, int $from, int $nights, int $rooms, float $rate, int $cweb = 0): array
    {
        $h = $this->hotel[$hotel];
        $r = $h->rates()->first();

        return ['city' => $h->city, 'hotel_id' => $h->id, 'hotel' => $h->name, 'star' => $h->star, 'room' => $r->room, 'meal' => $r->meal, 'from_night' => $from, 'nights' => $nights, 'rooms' => $rooms, 'double' => $rate,
            'aweb_qty' => 0, 'aweb' => $r->aweb, 'cweb_qty' => $cweb, 'cweb' => $r->cweb, 'cwoeb_qty' => 0, 'cwoeb' => $r->cwoeb, 'special' => '', 'special_cost' => 0];
    }

    private function day(string $title, string $text, string $city, string $photo, string $meals, string $transfer = '', string $activity = ''): array
    {
        return ['title' => $title, 'description' => $text, 'city' => $city, 'photo' => "/img/$photo.jpg", 'meals' => $meals, 'transfer' => $transfer, 'activity' => $activity];
    }

    private function ujjain(int $nights, int $rooms, string $hotel, float $rate, string $cab, float $cabCost): array
    {
        $days = [$this->day('Arrive Ujjain · Mahakal darshan', 'Pick-up, hotel check-in, Mahakaleshwar Temple darshan and evening aarti at Ram Ghat. Night in Ujjain.', 'Ujjain', 'travel', 'D', "$cab · pick-up + local", 'VIP Darshan')];
        if ($nights > 1) {
            $days[] = $this->day('Omkareshwar day trip', 'Drive to Omkareshwar for Jyotirlinga darshan and return to Ujjain by evening.', 'Ujjain', 'road', 'B', "$cab · Omkareshwar");
        }
        $days[] = $this->day('Indore sightseeing and departure', 'Rajwada and Sarafa in Indore, then drop for your onward journey.', '', 'road', 'B', "$cab · drop");
        $n = count($days);
        $pre = \App\Support\Settings::get('presets')[0];

        return ['days' => $days, 'hotels' => [$this->row($hotel, 1, $nights, $rooms, $rate)], 'transport' => array_map(fn ($i) => ['day' => $i, 'service' => $days[$i - 1]['title'], 'cab_type' => $cab, 'qty' => 1, 'cost' => round($cabCost / $n, 2)], range(1, $n)),
            'activities' => [['day' => 1, 'name' => 'VIP Darshan', 'unit' => 'Per person', 'qty' => $rooms * 2, 'price' => 250, 'supplier_id' => $this->sup['Mahakal Seva Kendra']->id]], 'others' => [], 'inclusions' => $pre['inclusions'], 'exclusions' => $pre['exclusions']];
    }

    private function kashmir(): array
    {
        $c = 'Innova Crysta';
        $pre = \App\Support\Settings::get('presets')[1];
        $days = [
            $this->day('Arrive Srinagar · Shikara ride on Dal Lake', 'Airport pick-up, check-in. Evening 1-hour Shikara ride on Dal Lake, floating market. Night in Srinagar.', 'Srinagar', 'kashmir', 'D', "$c · airport + local", 'Shikara ride (1 hr)'),
            $this->day('Sonamarg day excursion', 'Drive to Sonamarg for Thajiwas glacier and Sindh river views. Return to Srinagar.', 'Srinagar', 'sonamarg', 'B, D', "$c · Sonamarg"),
            $this->day('Srinagar → Gulmarg · Gondola', 'Drive to Gulmarg, Gondola ride Phase 1, snow point. Night in Gulmarg.', 'Gulmarg', 'gondola', 'B, D', "$c · transfer", 'Gondola Phase 1 × 3'),
            $this->day('Gulmarg → Pahalgam', 'Drive via Avantipura ruins and saffron fields to Pahalgam, Lidder river walk.', 'Pahalgam', 'pahalgam', 'B, D', "$c · transfer"),
            $this->day('Pahalgam: Aru, Betaab and Chandanwari', 'Valley tour by local union cab (paid direct), evening at leisure.', 'Pahalgam', 'betaab', 'B, D', "$c · standby"),
            $this->day('Departure from Srinagar', 'Check-out, drive to Srinagar airport. Tour ends with sweet memories.', '', 'road', 'B', "$c · airport drop"),
        ];

        return ['days' => $days, 'hotels' => [$this->row('Hotel Snow Valley', 1, 2, 1, 6500, 1), $this->row('Hotel Pine Spring', 3, 1, 1, 8500, 1), $this->row('Hotel River View', 4, 2, 1, 7000, 1)],
            'transport' => array_map(fn ($i, $p) => ['day' => $i + 1, 'service' => $days[$i]['title'], 'cab_type' => $c, 'qty' => 1, 'cost' => $p], array_keys($days), [3200, 4200, 3000, 5200, 3400, 3800]),
            'activities' => [['day' => 1, 'name' => 'Shikara ride (1 hr)', 'unit' => 'Per boat', 'qty' => 1, 'price' => 1200, 'supplier_id' => null], ['day' => 3, 'name' => 'Gulmarg Gondola Phase 1', 'unit' => 'Per person', 'qty' => 3, 'price' => 900, 'supplier_id' => $this->sup['Gulmarg Gondola Desk']->id]],
            'others' => [], 'inclusions' => $pre['inclusions'], 'exclusions' => $pre['exclusions']];
    }

    private function simple(string $dest, int $nights): array
    {
        $d = $this->dest[$dest];
        $sights = $d->sightseeings;
        $city = trim(explode(',', $d->cities)[0]);
        $hotel = collect($this->hotel)->first(fn ($h) => $h->destination_id === $d->id);
        $rate = TransportRate::where('destination_id', $d->id)->first();
        $days = [];
        for ($i = 0; $i <= $nights; $i++) {
            $s = $sights[$i % count($sights)];
            $days[] = ['title' => $i === 0 ? "Arrive $city" : ($i === $nights ? "Departure from $city" : $s->name), 'description' => $i === 0 ? 'Pick-up on arrival and hotel check-in. Evening at leisure.' : ($i === $nights ? 'Breakfast, check-out and drop for your onward journey.' : $s->description), 'city' => $i === $nights ? '' : $city, 'photo' => $s->photo, 'meals' => $i ? 'B' : 'D', 'transfer' => "{$rate->cab_type} · ".($i === 0 ? 'pick-up' : ($i === $nights ? 'drop' : 'sightseeing')), 'activity' => ''];
        }

        return ['days' => $days, 'hotels' => [$this->row($hotel->name, 1, $nights, 1, $hotel->rates()->first()->double_rate)], 'transport' => array_map(fn ($i) => ['day' => $i + 1, 'service' => $days[$i]['title'], 'cab_type' => $rate->cab_type, 'qty' => 1, 'cost' => $rate->price], array_keys($days)),
            'activities' => [], 'others' => [], 'inclusions' => "Hotel stay\nPrivate cab\nAll applicable taxes", 'exclusions' => "Flights\nLunch\nPersonal expenses"];
    }

    private function lead(string $name, int $brand, string $source, string $dest, int $nights, Carbon $at, Carbon $start, array $more = []): Trip
    {
        Carbon::setTestNow($at);
        $channel = ['WhatsApp' => 'whatsapp', 'Direct call' => 'call', 'Meta Ads' => 'meta', 'Google Ads' => 'google', 'Website' => 'website'][$source] ?? 'manual';
        $b = Brand::find($brand);

        return $this->leads->intake($more + ['name' => $name, 'phone' => (string) $this->phone++, 'brand_id' => $brand, 'source' => $source, 'channel' => $channel, 'campaign' => ['Google Ads' => $b->google_ads, 'Meta Ads' => $b->meta_ads ?? 'Star Travels Reels'][$source] ?? null, 'destination' => $dest,
            'cities' => $this->dest[$dest]->cities, 'start_date' => $start->toDateString(), 'nights' => $nights, 'adults' => 2, 'children' => 0, 'rooms' => 1])['trip'];
    }

    private function quote(Trip $t, array $services, float $markup, Carbon $at): Quote
    {
        Carbon::setTestNow($at);
        $t->user_id && Auth::setUser($t->user);
        $data = array_merge($this->quotes->blank($t), $services);
        $data['pricing']['markup_value'] = $markup;
        $q = $this->quotes->create($t, $data);
        $q->update(['status' => 'sent', 'sent_at' => $at]);
        $t->refresh()->update(['stage' => 'quote_sent', 'contacted_at' => $t->contacted_at ?? $at]);
        $t->log('sent', "Quote Q{$q->version} shared by WhatsApp");

        return $q;
    }

    private function confirm(Trip $t, ?string $cab, ?float $bhavya = null, ?float $cabCost = null): void
    {
        Auth::setUser(User::where('name', 'Rachna')->first());
        $fin = app(FinanceService::class);
        $past = $t->start_date->copy()->addDays($t->nights)->isPast();
        $drivers = [['Dinesh Verma', 'MP13 TA 1042'], ['Suresh Malviya', 'MP09 TB 7718'], ['Kailash Patidar', 'MP13 TA 3390']];
        foreach ($t->bookings()->get() as $i => $b) {
            $cost = $b->type === 'hotel' && $bhavya ? $bhavya : ($b->type === 'transport' && $cabCost ? $cabCost : $b->quoted_cost);
            $b->update(['actual_cost' => $cost, 'supplier_id' => $b->supplier_id ?? ($b->type === 'transport' ? $this->sup[$cab]->id : $this->sup['Mahakal Seva Kendra']->id), 'status' => $b->type === 'hotel' && $past ? 'checked_out' : 'confirmed', 'confirmed_at' => now(),
                'confirmation_no' => 'CNF'.(4100 + $b->id), 'voucher_no' => 'V'.str_pad($b->id, 5, '0', STR_PAD_LEFT),
                'details' => ($b->details ?? []) + ($b->type === 'transport' ? ['driver_name' => $drivers[$t->id % 3][0], 'driver_phone' => (string) (9800000900 + $t->id % 3), 'vehicle_no' => $drivers[$t->id % 3][1], 'pickup' => 'Indore airport', 'pickup_time' => '10:30'] : [])]);
            $fin->syncPayable($b->refresh());
        }
    }

    private function pay(Trip $t, float $amount, Carbon $at, string $status = 'verified'): void
    {
        $p = Payment::create(['direction' => 'in', 'trip_id' => $t->id, 'amount' => $amount, 'txn_ref' => 'UPI'.(620000000 + $t->id * 137 + Payment::count()), 'paid_at' => $at, 'mode' => 'UPI', 'bank_account' => 'Current account', 'recorded_by' => $t->user_id,
            'status' => $status, 'verified_by' => $status === 'verified' ? 2 : null, 'verified_at' => $status === 'verified' ? $at : null]);
        $t->log('payment', 'Payment of '.\App\Support\Settings::inr($p->amount)." $status");
    }

    /** Hotel Bhavya: 25 bookings worth exactly ₹1,50,000, plus settled history for the duplicate bill demo. */
    private function history(Carbon $real): void
    {
        $names = ['Gopal Sharma', 'Vinod Kumar', 'Dashrath Patel', 'Rahul Verma', 'Anita Deshmukh', 'Suresh Iyer', 'Meena Agrawal', 'Prakash Solanki', 'Kiran Naik', 'Harish Chouhan', 'Lata Pawar', 'Mohan Reddy', 'Sunita Jain', 'Deepak Tiwari', 'Pooja Bansal', 'Ramesh Gupta', 'Nisha Thakur', 'Ajay Rathore', 'Bharti Shah', 'Vivek Mishra', 'Rekha Soni', 'Naresh Yadav', 'Jyoti Kulkarni', 'Sanjay Dubey', 'Usha Nair'];
        $rows = [[2, 2, 2000], [3, 1, 1500], [2, 2, 2500], [4, 2, 2000]];
        foreach (range(1, 4) as $_) {
            array_push($rows, [1, 2, 2000], [1, 2, 3000], [2, 1, 2500], [3, 1, 1500], [1, 2, 2750]);
        }
        $rows[] = [2, 2, 2875];
        $src = ['Google Ads', 'WhatsApp', 'Website', 'Meta Ads', 'Direct call'];
        $cabs = [['Mahadev Tour and Travels', 'Dzire', 6500], ['Mahadev Tour and Travels', 'Ertiga', 9000], ['Poonam Travels', 'Dzire', 6200], ['Mahadev Tour and Travels', 'Traveller', 15000], ['Poonam Travels', 'Ertiga', 8400]];
        foreach ($rows as $i => [$rooms, $nights, $rate]) {
            $start = $real->copy()->subDays(29 - $i)->startOfDay();
            $at = $start->copy()->subDays(9)->setTime(10, 5 + $i);
            [$vendor, $cab, $cost] = $cabs[$i % 5];
            $t = $this->lead($names[$i], $i % 6 + 1, $src[$i % 5], 'Ujjain', $nights, $at, $start, ['adults' => $rooms * 2, 'rooms' => $rooms]);
            $q = $this->quote($t, $this->ujjain($nights, $rooms, 'Hotel Bhavya', $rate, $cab, $cost), 20 + $i % 4 * 4, $at->copy()->addMinutes(35 + $i * 3));
            Carbon::setTestNow($at->copy()->addDay());
            $t = $this->quotes->convert($q);
            $this->confirm($t, $vendor, $rooms * $nights * $rate, $cost);
            $this->pay($t, round($q->selling / 2), $at->copy()->addDay());
            if ($i % 3 !== 2) {
                $this->pay($t, $q->selling - round($q->selling / 2), $start->copy()->setTime(9, 0), $i > 21 ? 'pending' : 'verified');
            }
        }

        // The case from the client call: Gopal's hotel bill was paid, then sent again a week later.
        $start = $real->copy()->subDays(24)->startOfDay();
        $t = $this->lead('Gopal Vyas', 4, 'WhatsApp', 'Ujjain', 2, $start->copy()->subDays(6)->setTime(11, 0), $start, ['adults' => 4, 'rooms' => 2]);
        $q = $this->quote($t, $this->ujjain(2, 2, 'Hotel Shipra Residency', 3750, 'Ertiga', 8400), 22, $start->copy()->subDays(6)->setTime(12, 0));
        $t = $this->quotes->convert($q);
        $this->confirm($t, 'Poonam Travels');
        $this->pay($t, $q->selling, $start->copy()->subDays(4)->setTime(13, 0));
        Auth::setUser(User::where('name', 'Priyanka')->first());
        $p = Payable::where('supplier_id', $this->hotel['Hotel Shipra Residency']->supplier_id)->first();
        Payable::withoutGlobalScopes()->whereKey($p->id)->update(['invoice_no' => 'SR-1187']);
        VendorBill::create(['supplier_id' => $p->supplier_id, 'payable_id' => $p->id, 'trip_id' => $t->id, 'invoice_no' => 'SR-1187', 'customer_name' => 'Gopal Vyas', 'service_from' => $p->service_date, 'amount' => $p->amount, 'user_id' => 2]);
        Carbon::setTestNow($real->copy()->subDays(5)->setTime(16, 20));
        app(FinanceService::class)->settle(Supplier::find($p->supplier_id), ['amount' => $p->amount, 'txn_ref' => 'HDFC0091827364', 'paid_at' => now(), 'mode' => 'Bank transfer', 'bank_account' => 'Current account'], [$p->id => $p->amount])
            ->update(['status' => 'verified', 'verified_by' => 2, 'verified_at' => now()]);
        foreach ([['Toll & parking', 640, 3], ['Guide', 1500, 9], ['Refreshments', 850, 14]] as [$c, $a, $ago]) {
            \App\Models\Expense::create(['trip_id' => $t->id - $ago, 'user_id' => 2, 'category' => $c, 'amount' => $a, 'spent_on' => $real->copy()->subDays($ago)]);
        }
    }

    private function pipeline(Carbon $real): void
    {
        $at = fn ($d, $h = 10, $m = 0) => $real->copy()->subDays($d)->setTime($h, $m);
        // The six trips shown in the approved design.
        $rohit = $this->lead('Rohit Malhotra', 6, 'Website', 'Kashmir', 5, $at(16, 10, 5), $real->copy()->addDays(44), ['children' => 1, 'child_ages' => '8', 'tags' => ['Family'], 'hotel_category' => '3 star', 'cities' => 'Srinagar, Gulmarg, Pahalgam', 'requirement' => 'Family trip, want houseboat 1 night if budget allows.', 'salutation' => 'Mr.', 'budget' => '80,000 to 90,000']);
        $k = $this->kashmir();
        $k4 = $k;
        $k4['hotels'][0] = $this->row('Hotel Lake Crown', 1, 2, 1, 9800, 1);
        $this->quote($rohit, $k4, 15, $at(15, 15, 30));
        $q = $this->quote($rohit->refresh(), $k, 15, $at(14, 16, 10));
        $q->update(['views' => 3, 'last_viewed_at' => $at(13, 9, 42)]);
        $rohit->log('comment', 'Guest asked for houseboat 1 night');
        Carbon::setTestNow($at(13, 9, 42));
        $rohit->activities()->create(['type' => 'opened', 'text' => "Quote Q{$q->version} opened by guest (view 3)"]);
        $rohit->tasks()->create(['title' => 'Call back to confirm hotel choice', 'due_at' => $real->copy()->setTime(18, 0), 'user_id' => $rohit->user_id, 'created_by' => $rohit->user_id]);

        $sana = $this->lead('Sana Qureshi', 6, 'B2B agent', 'Dubai', 4, $at(12, 12, 0), $real->copy()->addDays(21), ['adults' => 4, 'segment' => 'b2b', 'agent_id' => 2, 'rooms' => 2]);
        $q = $this->quote($sana, $this->simple('Dubai', 4), 12, $at(11, 13, 0));
        $sana = $this->quotes->convert($q);
        $this->pay($sana, round($q->selling * .4), $at(10, 12, 0));

        $karan = $this->lead('Karan Mehta', 6, 'Direct call', 'Manali', 4, $at(15, 14, 0), $real->copy()->subDays(1));
        $q = $this->quote($karan, $this->simple('Manali', 4), 16, $at(14, 11, 0));
        $karan = $this->quotes->convert($q);
        $this->confirm($karan, 'Poonam Travels');
        $this->pay($karan, $q->selling, $at(9, 12, 0));

        // Freshly confirmed Ujjain trips waiting for operations.
        foreach ([['Vandana Shukla', 1, 3], ['Ashok Pandey', 3, 6], ['Farida Khan', 5, 11]] as [$n, $b, $in]) {
            $t = $this->lead($n, $b, 'Google Ads', 'Ujjain', 2, $at(4, 11, $in), $real->copy()->addDays($in), ['adults' => 4, 'rooms' => 2]);
            $q = $this->quote($t, $this->ujjain(2, 2, 'Mahakal Palace', 2400, 'Ertiga', 9600), 20, $at(3, 12, $in));
            Carbon::setTestNow($at(2, 12, $in));
            $this->pay($this->quotes->convert($q), round($q->selling / 2), $at(2, 13, $in), $in === 3 ? 'pending' : 'verified');
        }

        // Fifty open enquiries, shared ten each by the round robin.
        $first = ['Neha', 'Vikas', 'Ritu', 'Arjun', 'Kavya', 'Manoj', 'Tanvi', 'Imran', 'Shreya', 'Nitin'];
        $last = ['Gupta', 'Jain', 'Sharma', 'Rao', 'Menon'];
        $src = ['Meta Ads', 'WhatsApp', 'Google Ads', 'Website', 'Direct call', 'Meta Ads', 'Website', 'B2B agent'];
        $dst = ['Ujjain', 'Goa', 'Kerala', 'Ujjain', 'Kashmir', 'Ujjain', 'Manali'];
        for ($i = 0; $i < 50; $i++) {
            $when = $at(intdiv(49 - $i, 6), 10 + $i % 6, $i % 50);
            $when->gt($real) && $when = $real->copy()->subMinutes(50 - $i);
            if (! $this->leads->withinHours($when)) {
                $when = $at(1, 11 + $i % 5, $i);
            }
            $d = $dst[$i % 7];
            $b2b = $src[$i % 8] === 'B2B agent';
            $t = $this->lead($first[$i % 10].' '.$last[intdiv($i, 10)], $i % 6 + 1, $src[$i % 8], $d, 2 + $i % 4, $when, $real->copy()->addDays(12 + $i * 2), ['adults' => 2 + $i % 3, 'children' => $i % 2, 'segment' => $b2b ? 'b2b' : 'b2c', 'agent_id' => $b2b ? $i % 3 + 1 : null, 'tags' => [['Family', 'Honeymoon', 'Pilgrimage', 'Group'][$i % 4]]]);
            $later = $when->copy()->addMinutes(12 + $i % 40)->min($real);
            if ($i % 5 < 3) {
                Carbon::setTestNow($later);
                Auth::setUser($t->user);
                $t->update(['stage' => 'in_progress', 'contacted_at' => $later]);
                $t->log('call', ['Called, sharing options today', 'Wants budget hotel near the temple', 'Will confirm dates with family'][$i % 3]);
                $t->tasks()->create(['title' => "Follow up with {$t->customer->name}", 'due_at' => $real->copy()->addDays($i % 6 - 1)->setTime(11 + $i % 6, 0), 'user_id' => $t->user_id, 'created_by' => $t->user_id]);
            }
            if ($i % 5 === 1) {
                $this->quote($t, $d === 'Ujjain' ? $this->ujjain($t->nights === 1 ? 1 : 2, 1, 'Mahakal Palace', 2400, 'Dzire', 7700) + [] : $this->simple($d, $t->nights), 16, $later);
            }
            if ($i % 17 === 9) {
                $t->update(['stage' => 'dropped', 'drop_reason' => ['Budget too low', 'Booked elsewhere', 'Travel postponed'][$i % 3]]);
                $t->tasks()->update(['done_at' => $later, 'outcome' => 'Trip dropped']);
            }
        }

        // The same person enquiring through three brands.
        $orig = $this->lead('Vikram Joshi', 5, 'Meta Ads', 'Ujjain', 2, $at(1, 12, 0), $real->copy()->addDays(15));
        foreach ([[4, 'Google Ads', 30], [3, 'Website', 55]] as [$b, $s, $m]) {
            Carbon::setTestNow($at(1, 12, $m));
            $this->leads->intake(['name' => 'Vikram Joshi', 'phone' => $orig->customer->phone, 'brand_id' => $b, 'source' => $s, 'channel' => 'website', 'destination' => 'Ujjain', 'requirement' => 'Ujjain Omkareshwar 2 night package price?']);
        }
        // Leads that arrived after 6 PM and wait for the next morning.
        foreach (['Omprakash Sahu', 'Geeta Bhatt', 'Yusuf Ansari'] as $i => $n) {
            $this->lead($n, $i + 1, 'Website', 'Ujjain', 2, $at(1, 20, 10 + $i * 7), $real->copy()->addDays(20 + $i));
        }
    }

    private function chats(Carbon $real): void
    {
        foreach (Brand::all() as $i => $b) {
            WhatsappAccount::create(['brand_id' => $b->id, 'number' => (string) (9800000700 + $i), 'department' => 'Sales']);
        }
        $wa = app(WhatsappService::class);
        $lines = [['Namaste, Ujjain 2 night package chahiye', 'Namaste ji, kitne log aur kaunsi date?', '4 log, next month'], ['Mahakal VIP darshan ho jayega?', 'Ji haan, VIP darshan package me add ho sakta hai.'], ['Hotel 4 star ka option bhi bhejiye'], ['Omkareshwar bhi include hai kya?', 'Ji, Day 2 me Omkareshwar hai.', 'Theek hai, final price bata dijiye']];
        foreach (Trip::where('source', 'WhatsApp')->whereIn('stage', Trip::OPEN)->with('customer')->latest('id')->limit(4)->get()->push(Trip::whereHas('customer', fn ($q) => $q->where('name', 'Rohit Malhotra'))->first()) as $i => $t) {
            $at = $real->copy()->subMinutes(40 + $i * 55);
            Carbon::setTestNow($at);
            foreach ($lines[$i % 4] as $j => $text) {
                Carbon::setTestNow($at->copy()->addMinutes($j * 6));
                if ($j % 2 === 0) {
                    $c = $wa->receive($t->customer->phone, $t->customer->name, $text, ['brand_id' => $t->brand_id]);
                } else {
                    $c->messages()->create(['direction' => 'out', 'body' => $text, 'user_id' => $t->user_id, 'status' => 'read']);
                    $c->update(['unread' => 0, 'last_message_at' => now()]);
                }
            }
        }
    }
}
