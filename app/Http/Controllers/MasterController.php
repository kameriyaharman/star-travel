<?php

namespace App\Http\Controllers;

use App\Models\ActivityRate;
use App\Models\Agent;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\HotelRate;
use App\Models\Package;
use App\Models\Sightseeing;
use App\Models\Supplier;
use App\Models\TransportRate;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/** One small CRUD for every master list. Each entry names its model, rules, relations and who may read or change it. */
class MasterController extends Controller
{
    private function config(string $name): array
    {
        $s = 'nullable|string|max:190';
        $money = 'nullable|numeric|min:0|max:99999999';
        $all = [
            'destinations' => [Destination::class, ['name' => 'required|string|max:120', 'code' => 'required|string|max:10', 'currency' => 'nullable|string|max:5', 'tagline' => $s, 'cities' => $s, 'photo' => $s], [], ['name', 'cities'], ['masters', 'quotes'], ['masters']],
            'sightseeings' => [Sightseeing::class, ['destination_id' => 'required|exists:destinations,id', 'city' => $s, 'name' => 'required|string|max:120', 'duration' => $s, 'description' => 'nullable|string|max:2000', 'photo' => $s], ['destination:id,name'], ['name', 'city'], ['masters', 'quotes'], ['masters']],
            'hotels' => [Hotel::class, ['destination_id' => 'nullable|exists:destinations,id', 'supplier_id' => 'nullable|exists:suppliers,id', 'name' => 'required|string|max:120', 'city' => 'required|string|max:80', 'star' => 'required|integer|min:1|max:7', 'phone' => 'nullable|string|max:20', 'photo' => $s], ['destination:id,name', 'supplier:id,name'], ['name', 'city'], ['masters', 'quotes', 'operations'], ['masters']],
            'hotel-rates' => [HotelRate::class, ['hotel_id' => 'required|exists:hotels,id', 'from_date' => 'required|date', 'to_date' => 'required|date|after_or_equal:from_date', 'meal' => 'required|in:EP,CP,MAP,AP', 'room' => 'required|string|max:60', 'double_rate' => 'required|numeric|min:0', 'aweb' => $money, 'cweb' => $money, 'cwoeb' => $money], ['hotel:id,name,city,star,destination_id'], ['room', 'meal'], ['masters', 'quotes', 'operations'], ['masters']],
            'transport-rates' => [TransportRate::class, ['destination_id' => 'nullable|exists:destinations,id', 'route' => 'required|string|max:190', 'cab_type' => 'required|string|max:60', 'capacity' => 'nullable|integer|min:1|max:100', 'price' => 'required|numeric|min:0'], ['destination:id,name'], ['route', 'cab_type'], ['masters', 'quotes', 'operations'], ['masters']],
            'activity-rates' => [ActivityRate::class, ['destination_id' => 'nullable|exists:destinations,id', 'supplier_id' => 'nullable|exists:suppliers,id', 'name' => 'required|string|max:120', 'unit' => 'required|string|max:30', 'price' => 'required|numeric|min:0'], ['destination:id,name', 'supplier:id,name'], ['name'], ['masters', 'quotes', 'operations'], ['masters']],
            'packages' => [Package::class, ['destination_id' => 'nullable|exists:destinations,id', 'name' => 'required|string|max:120', 'category' => 'nullable|string|max:40', 'cities' => $s, 'nights' => 'required|integer|min:0|max:60', 'price_per_person' => $money, 'photo' => $s, 'data' => 'nullable|array'], ['destination:id,name,photo'], ['name', 'cities'], ['masters', 'quotes'], ['masters', 'quotes']],
            'suppliers' => [Supplier::class, ['type' => 'required|in:hotel,cab,activity,other', 'name' => 'required|string|max:120', 'contact' => $s, 'phone' => 'nullable|string|max:20', 'email' => 'nullable|email', 'city' => $s, 'gstin' => 'nullable|string|max:20', 'bank_details' => 'nullable|string|max:1000', 'upi' => $s, 'settlement_days' => 'required|integer|min:0|max:365', 'preferred_mode' => 'nullable|string|max:30', 'active' => 'boolean'], [], ['name', 'city', 'phone'], ['masters', 'operations', 'finance'], ['masters', 'operations', 'finance']],
            'agents' => [Agent::class, ['agency_name' => 'required|string|max:120', 'agent_name' => $s, 'phone' => 'nullable|string|max:20', 'email' => 'nullable|email', 'address' => 'nullable|string|max:500', 'business_details' => 'nullable|string|max:1000', 'gstin' => 'nullable|string|max:20', 'markup_percent' => 'nullable|numeric|min:0|max:100', 'commission_percent' => 'nullable|numeric|min:0|max:100', 'credit_days' => 'nullable|integer|min:0|max:365', 'active' => 'boolean'], [], ['agency_name', 'agent_name', 'phone'], ['leads', 'finance'], ['leads', 'finance']],
            'customers' => [Customer::class, ['salutation' => 'nullable|string|max:10', 'name' => 'required|string|max:120', 'phone' => 'required|string|max:20', 'alt_phone' => 'nullable|string|max:20', 'email' => 'nullable|email', 'city' => $s, 'address' => 'nullable|string|max:500', 'id_type' => 'nullable|string|max:40', 'id_number' => 'nullable|string|max:60', 'dob' => 'nullable|date', 'notes' => 'nullable|string|max:2000'], [], ['name', 'phone', 'email', 'city'], ['leads'], ['leads']],
            'brands' => [Brand::class, ['name' => 'required|string|max:120', 'code' => 'required|string|max:10', 'logo' => $s, 'website' => 'nullable|url|max:190', 'landing_url' => 'nullable|url|max:190', 'email' => 'nullable|email', 'phone' => 'nullable|string|max:20', 'whatsapp' => 'nullable|string|max:20', 'google_ads' => $s, 'meta_ads' => $s, 'google_spend' => $money, 'meta_spend' => $money, 'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'active' => 'boolean', 'user_ids' => 'nullable|array', 'user_ids.*' => 'exists:users,id'], ['users:id,name'], ['name', 'code'], ['organization'], ['organization']],
        ];
        abort_unless(isset($all[$name]), 404);

        return array_combine(['model', 'rules', 'with', 'search', 'read', 'write'], $all[$name]);
    }

    private function gate(array $c, string $mode): void
    {
        abort_unless(collect($c[$mode])->contains(fn ($m) => auth()->user()->allowed($m)), 403, 'You do not have access to this section.');
    }

    public function index(Request $r, string $name)
    {
        $c = $this->config($name);
        $this->gate($c, 'read');
        $q = $c['model']::query()->with($c['with']);
        $like = $this->search($r->q);
        $q->when($like, fn ($q) => $q->where(function ($w) use ($c, $like, $name) {
            foreach ($c['search'] as $f) {
                $w->orWhere($f, 'like', $like);
            }
            $name === 'hotel-rates' && $w->orWhereHas('hotel', fn ($h) => $h->where('name', 'like', $like)->orWhere('city', 'like', $like));
        }));
        foreach (['destination_id', 'type', 'meal', 'hotel_id', 'category', 'cab_type'] as $f) {
            if ($r->filled($f)) {
                $name === 'hotel-rates' && $f === 'destination_id' ? $q->whereHas('hotel', fn ($h) => $h->where($f, $r->$f)) : (array_key_exists($f, $c['rules']) && $q->where($f, $r->$f));
            }
        }
        match ($name) {
            'destinations' => $q->withCount('sightseeings', 'hotels')->orderBy('name'),
            'customers' => $q->when($r->user()->ownTripsOnly(), fn ($q) => $q->whereHas('trips', fn ($t) => $t->where('user_id', $r->user()->id)))->withCount('trips')->withSum('trips as lifetime', 'package_amount')->latest('id'),
            'agents' => $q->withCount(['trips', 'trips as converted' => fn ($t) => $t->whereNotNull('converted_at')])->withSum(['trips as business' => fn ($t) => $t->whereNotNull('converted_at')], 'package_amount')->orderBy('agency_name'),
            'hotels' => $q->withCount('rates')->orderBy('city')->orderBy('name'),
            'suppliers' => $q->withCount('bookings')->orderBy('name'),
            'brands' => $q->orderBy('id'),
            default => $q->latest('id'),
        };

        return $r->boolean('all') ? $q->limit(2000)->get() : $q->paginate(min(200, (int) ($r->per_page ?: 10)));
    }

    public function save(Request $r, string $name, ?int $id = null)
    {
        $c = $this->config($name);
        $this->gate($c, 'write');
        $d = $r->validate($c['rules']);
        $row = $id ? $c['model']::findOrFail($id) : new $c['model'];
        if ($name === 'customers') {
            abort_if($id && $r->user()->ownTripsOnly() && ! $row->trips()->where('user_id', $r->user()->id)->exists(), 403);
            $d['phone'] = Settings::phone($d['phone']);
            $d['alt_phone'] = Settings::phone($d['alt_phone'] ?? '') ?: null;
            abort_if(Customer::where('phone', $d['phone'])->whereKeyNot($id ?? 0)->exists(), 422, 'Another guest already uses this phone number.');
        }
        $users = $d['user_ids'] ?? null;
        unset($d['user_ids']);
        // Blank numeric boxes mean "use the default", not null.
        $d = array_filter($d, fn ($v, $k) => $v !== null || ! in_array($k, ['aweb', 'cweb', 'cwoeb', 'capacity', 'price_per_person', 'google_spend', 'meta_spend', 'commission_percent', 'credit_days', 'color', 'currency']), ARRAY_FILTER_USE_BOTH);
        if ($name === 'packages' && ! $id) {
            $d['data'] ??= ['days' => array_map(fn ($i) => ['title' => 'Day '.($i + 1), 'description' => '', 'city' => '', 'photo' => '', 'meals' => '', 'transfer' => '', 'activity' => ''], range(0, $d['nights'])), 'hotels' => [], 'transport' => [], 'activities' => [], 'others' => []];
            $d['photo'] ??= Destination::find($d['destination_id'] ?? 0)?->photo;
        }
        $row->fill($d);
        if ($name === 'hotels' && ! $row->supplier_id) {
            // Every hotel needs a ledger account.
            $row->supplier_id = Supplier::firstOrCreate(['type' => 'hotel', 'name' => $row->name], ['city' => $row->city, 'phone' => $row->phone])->id;
        }
        $row->save();
        $users !== null && $row->users()->sync($users);

        return $row->load($c['with']);
    }

    public function destroy(string $name, int $id)
    {
        $c = $this->config($name);
        $this->gate($c, 'write');
        abort_if($name === 'customers' && ! auth()->user()->allowed('all_trips'), 403);
        try {
            $c['model']::findOrFail($id)->delete();
        } catch (QueryException) {
            abort(422, 'This record is used in trips or accounts, so it cannot be deleted.');
        }

        return ['ok' => true];
    }

    public function importRates(Request $r, string $name)
    {
        abort_unless($r->user()->allowed('masters'), 403);
        $rows = $r->validate(['rows' => 'required|array|min:1|max:2000'])['rows'];
        $dest = Destination::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [strtolower($n) => $id]);
        $out = ['created' => 0, 'errors' => []];
        foreach ($rows as $i => $row) {
            $row = array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : null, $row), fn ($v) => $v !== null && $v !== '');
            $row['destination_id'] = $dest[strtolower($row['destination'] ?? '')] ?? null;
            $c = $this->config($name);
            $rules = $c['rules'];
            if ($name === 'hotel-rates') {
                unset($rules['hotel_id']);
                $rules += ['hotel' => 'required|string|max:120', 'city' => 'required|string|max:80', 'star' => 'nullable|integer|min:1|max:7', 'destination_id' => 'nullable'];
            }
            $v = validator($row, $rules);
            if ($v->fails()) {
                $out['errors'][] = 'Row '.($i + 2).': '.$v->errors()->first();

                continue;
            }
            $d = $v->validated();
            if ($name === 'hotel-rates') {
                $h = Hotel::where(['name' => $d['hotel'], 'city' => $d['city']])->first() ?? Hotel::create(['name' => $d['hotel'], 'city' => $d['city'], 'star' => $d['star'] ?? 3, 'destination_id' => $d['destination_id'],
                    'supplier_id' => Supplier::firstOrCreate(['type' => 'hotel', 'name' => $d['hotel']], ['city' => $d['city']])->id]);
                $key = ['hotel_id' => $h->id] + collect($d)->only('from_date', 'to_date', 'meal', 'room')->all();
                HotelRate::updateOrCreate($key, collect($d)->only('double_rate', 'aweb', 'cweb', 'cwoeb')->all());
            } else {
                $c['model']::updateOrCreate(collect($d)->except('price', 'capacity', 'supplier_id')->all(), collect($d)->only('price', 'capacity')->all());
            }
            $out['created']++;
        }

        return $out;
    }
}
