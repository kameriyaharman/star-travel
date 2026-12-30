<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Task;
use App\Models\Trip;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\LeadService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TripController extends Controller
{
    public function __construct(private LeadService $leads) {}

    private function rules(bool $create = true): array
    {
        $need = $create ? 'required' : 'sometimes|required';

        return [
            'salutation' => 'nullable|string|max:10', 'name' => "$need|string|max:120", 'phone' => "$need|string|max:20|regex:/\\d{6,}/", 'alt_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150', 'city' => 'nullable|string|max:80',
            'brand_id' => 'nullable|exists:brands,id', 'agent_id' => 'nullable|exists:agents,id', 'segment' => 'nullable|in:b2b,b2c',
            'source' => "$need|string|max:40", 'channel' => 'nullable|string|max:30', 'campaign' => 'nullable|string|max:190', 'reference' => 'nullable|string|max:190',
            'destination' => 'nullable|string|max:120', 'cities' => 'nullable|string|max:190', 'start_date' => 'nullable|date', 'nights' => 'nullable|integer|min:0|max:60',
            'adults' => 'nullable|integer|min:0|max:500', 'children' => 'nullable|integer|min:0|max:200', 'child_ages' => 'nullable|string|max:60', 'foc' => 'nullable|integer|min:0|max:50',
            'budget' => 'nullable|string|max:60', 'hotel_category' => 'nullable|string|max:20', 'meal_plan' => 'nullable|string|max:10', 'rooms' => 'nullable|integer|min:0|max:200',
            'vehicle' => 'nullable|string|max:60', 'tags' => 'nullable|array', 'tags.*' => 'string|max:40', 'requirement' => 'nullable|string|max:3000', 'remarks' => 'nullable|string|max:3000',
        ];
    }

    public function index(Request $r)
    {
        $q = Trip::query()->visibleTo($r->user());
        $like = $this->search($r->q);
        $phone = preg_replace('/\D/', '', (string) $r->q);
        $q->when($like, fn ($q) => $q->where(fn ($w) => $w->where('trips.code', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)
            ->when(strlen($phone) > 3, fn ($x) => $x->orWhere('phone', 'like', "%$phone%")))));
        foreach (['brand_id', 'source', 'segment', 'destination', 'channel'] as $f) {
            $q->when($r->filled($f), fn ($q) => $q->where("trips.$f", $r->$f));
        }
        $q->when($r->filled('user_id'), fn ($q) => $r->user_id === 'none' ? $q->whereNull('user_id') : $q->where('user_id', $r->user_id))
            ->when($r->filled('tag'), fn ($q) => $q->whereJsonContains('tags', $r->tag))
            ->when($r->filled('from'), fn ($q) => $q->where('received_at', '>=', $r->from))
            ->when($r->filled('to'), fn ($q) => $q->where('received_at', '<=', $r->to.' 23:59:59'));

        $counts = (clone $q)->reorder()->selectRaw('stage, count(*) c')->groupBy('stage')->pluck('c', 'stage');
        $q->when($r->filled('stage'), fn ($q) => $q->whereIn('stage', explode(',', $r->stage)));

        $sort = in_array($r->sort, ['code', 'start_date', 'received_at', 'nights', 'source', 'stage']) ? ($r->sort === 'code' ? 'id' : $r->sort) : 'received_at';
        $page = $q->with('customer:id,name,phone,email', 'brand:id,name,color', 'user:id,name', 'agent:id,agency_name', 'latestQuote')
            ->withMax(['activities as last_followup' => fn ($a) => $a->whereIn('type', ['followup', 'comment', 'call'])], 'created_at')
            ->withCount(['enquiries as repeats' => fn ($e) => $e->where('duplicate', true)])
            ->orderBy($sort, $r->dir === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->paginate(min(200, (int) ($r->per_page ?: 10)));
        $page->getCollection()->transform(function ($t) {
            $lq = $t->latestQuote;
            $t->quote_amount = $t->package_amount ?: $lq?->selling;
            $t->unsetRelation('latestQuote');

            return $t;
        });

        return ['counts' => $counts, 'total' => $counts->sum(), 'page' => $page];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['user_id' => 'nullable|exists:users,id', 'force_new' => 'boolean', 'followup_at' => 'nullable|date', 'received_at' => 'nullable|date']);
        $u = $r->user();
        $assign = $u->allowed('assign') ? ($d['user_id'] ?? null) : ($u->takes_leads ? $u->id : null);
        ['trip' => $trip, 'duplicate' => $dup] = $this->leads->intake($d, $r->boolean('force_new'), $assign);
        if (! $dup && ! empty($d['received_at'])) {
            $trip->update(['received_at' => $d['received_at']]);
        }
        if (! empty($d['followup_at'])) {
            $trip->tasks()->create(['title' => "Follow up with {$trip->customer->name}", 'due_at' => $d['followup_at'], 'user_id' => $trip->user_id ?? $u->id, 'created_by' => $u->id]);
        }

        return ['id' => $trip->id, 'code' => $trip->code, 'duplicate' => $dup, 'owner' => $trip->user?->name, 'mine' => ! $u->ownTripsOnly() || $trip->user_id === $u->id];
    }

    /** Live duplicate check while a phone number is being typed. */
    public function checkPhone(Request $r)
    {
        $p = Settings::phone($r->phone);
        if (strlen($p) < 6) {
            return ['customer' => null];
        }
        $c = Customer::where('phone', $p)->orWhere('alt_phone', $p)->first();

        return ['customer' => $c?->only('id', 'salutation', 'name', 'phone', 'email', 'city'), 'trips' => $c ? $c->trips()->with('user:id,name', 'brand:id,name')->latest('id')->limit(5)
            ->get(['id', 'code', 'customer_id', 'user_id', 'brand_id', 'destination', 'nights', 'stage', 'start_date', 'source']) : []];
    }

    public function show(Request $r, Trip $trip, FinanceService $fin)
    {
        $this->guardTrip($trip);
        $trip->load('customer', 'brand', 'agent', 'user:id,name', 'enquiries.brand:id,name', 'assignments.from:id,name', 'assignments.to:id,name', 'assignments.by:id,name',
            'instalments', 'amendments.user:id,name');
        $trip->setRelation('quotes', $trip->quotes()->with('user:id,name')->orderByDesc('version')->get());
        $trip->setRelation('tasks', $trip->tasks()->with('user:id,name')->orderByRaw('done_at is not null')->orderBy('due_at')->get());
        $trip->setRelation('activities', $trip->activities()->with('user:id,name')->latest('id')->limit(100)->get());
        $trip->setRelation('bookings', $trip->bookings()->with('supplier:id,name,phone', 'payable')->orderBy('start_date')->get());
        $trip->setRelation('payments', $trip->payments()->with('recorder:id,name', 'verifier:id,name')->latest('paid_at')->get());
        $trip->setRelation('expenses', $trip->expenses()->latest('spent_on')->get());

        return [
            'trip' => $trip,
            'money' => $trip->converted_at ? $fin->tripMoney(fn ($q) => $q->whereKey($trip->id))->first() : null,
            'photo' => \App\Models\Destination::where('name', $trip->destination)->value('photo'),
            'other_trips' => $trip->customer->trips()->whereKeyNot($trip->id)->latest('id')->limit(10)->get(['id', 'code', 'destination', 'stage', 'start_date']),
            'conversation_id' => \App\Models\Conversation::where('customer_id', $trip->customer_id)->latest('last_message_at')->value('id'),
        ];
    }

    public function update(Request $r, Trip $trip)
    {
        $this->guardTrip($trip);
        $d = $r->validate($this->rules(false));
        $person = collect($d)->only('salutation', 'name', 'phone', 'alt_phone', 'email', 'city');
        foreach (['phone', 'alt_phone'] as $k) {
            $person->has($k) && $person[$k] = Settings::phone($person[$k]) ?: null;
        }
        $trip->customer->update($person->all());
        // Brand and source record how the lead was won, so they never change after creation.
        $trip->update(collect($d)->except('salutation', 'name', 'phone', 'alt_phone', 'email', 'city', 'brand_id', 'source', 'channel', 'campaign')->reject(fn ($v, $k) => $v === null && in_array($k, ['nights', 'adults', 'children', 'foc', 'rooms', 'segment']))->all());
        $trip->log('edit', 'Trip details updated');

        return ['ok' => true];
    }

    public function stage(Request $r, Trip $trip)
    {
        $this->guardTrip($trip);
        $d = $r->validate(['stage' => ['required', Rule::in(['new', 'in_progress', 'quote_sent', 'dropped'])], 'reason' => 'required_if:stage,dropped|nullable|string|max:190']);
        abort_if($trip->converted_at, 422, 'This trip is confirmed. Use an amendment or cancellation instead.');
        $trip->update(['stage' => $d['stage'], 'drop_reason' => $d['stage'] === 'dropped' ? $d['reason'] : null, 'contacted_at' => $d['stage'] === 'new' ? $trip->contacted_at : ($trip->contacted_at ?? now())]);
        $trip->log('stage', $d['stage'] === 'dropped' ? "Trip dropped: {$d['reason']}" : 'Stage changed to '.str_replace('_', ' ', $d['stage']));
        if ($d['stage'] === 'dropped') {
            $trip->tasks()->whereNull('done_at')->update(['done_at' => now(), 'outcome' => 'Trip dropped']);
        }

        return ['ok' => true];
    }

    public function comment(Request $r, Trip $trip)
    {
        $this->guardTrip($trip);
        $d = $r->validate(['text' => 'required|string|max:2000', 'type' => 'nullable|in:comment,call']);
        $this->contacted($trip);

        return $trip->log($d['type'] ?? 'comment', $d['text']);
    }

    private function contacted(Trip $trip): void
    {
        $trip->update(['contacted_at' => $trip->contacted_at ?? now(), 'stage' => $trip->stage === 'new' ? 'in_progress' : $trip->stage]);
    }

    public function assign(Request $r)
    {
        $d = $r->validate(['trip_ids' => 'required|array|min:1', 'trip_ids.*' => 'exists:trips,id', 'user_id' => 'required|exists:users,id', 'reason' => 'nullable|string|max:190']);
        abort_unless(User::find($d['user_id'])->active, 422, 'This team member is inactive.');
        $n = 0;
        foreach (Trip::findMany($d['trip_ids']) as $t) {
            $n += $this->leads->assign($t, (int) $d['user_id'], 'manual', $d['reason'] ?? null) ? 1 : 0;
        }

        return ['assigned' => $n];
    }

    // ---- distribution ----

    public function distribution()
    {
        $since = now()->startOfMonth();
        $users = User::where('takes_leads', true)->orderBy('name')->get();
        $trips = Trip::whereIn('user_id', $users->pluck('id'))->get(['user_id', 'stage', 'contacted_at', 'assigned_at', 'converted_at']);

        return [
            'config' => Settings::get('distribution'), 'open_now' => $this->leads->withinHours(),
            'queue' => Trip::whereNull('user_id')->whereIn('stage', Trip::OPEN)->with('customer:id,name,phone', 'brand:id,name,color')->orderBy('received_at')->limit(200)->get(),
            'team' => $users->map(function ($u) use ($trips, $since) {
                $t = $trips->where('user_id', $u->id);
                $m = $t->filter(fn ($x) => $x->assigned_at && $x->assigned_at >= $since);

                return $u->only('id', 'name', 'team', 'active', 'available', 'max_workload') + [
                    'today' => $t->filter(fn ($x) => $x->assigned_at?->isToday())->count(), 'received' => $m->count(), 'contacted' => $m->whereNotNull('contacted_at')->count(),
                    'pending' => $m->whereNull('contacted_at')->count(), 'converted' => $m->whereNotNull('converted_at')->count(), 'open' => $t->whereIn('stage', Trip::OPEN)->count(),
                ];
            }),
            'history' => Assignment::with('trip:id,code', 'from:id,name', 'to:id,name', 'by:id,name')->latest('id')->limit(50)->get(),
        ];
    }

    public function runDistribution()
    {
        abort_unless(Settings::get('distribution.enabled'), 422, 'Automatic distribution is switched off.');
        abort_unless($this->leads->withinHours(), 422, 'Outside working hours. Waiting leads are shared automatically when the next working day starts.');

        return ['assigned' => $this->leads->distributePending()];
    }

    public function availability(Request $r, User $user)
    {
        $user->update($r->validate(['available' => 'required|boolean']));

        return ['ok' => true];
    }

    public function duplicates()
    {
        return Enquiry::where('duplicate', true)->with('customer:id,name,phone', 'brand:id,name', 'trip:id,code,user_id,brand_id,stage,destination', 'trip.user:id,name', 'trip.brand:id,name')
            ->orderByRaw('reviewed_at is not null')->latest('id')->limit(300)->get();
    }

    public function resolveDuplicate(Request $r, Enquiry $enquiry)
    {
        $d = $r->validate(['action' => 'required|in:keep,separate']);
        abort_if($enquiry->reviewed_at, 422, 'This duplicate has already been reviewed.');
        if ($d['action'] === 'separate') {
            $c = $enquiry->customer;
            ['trip' => $trip] = $this->leads->intake(['name' => $c->name, 'phone' => $c->phone, 'brand_id' => $enquiry->brand_id, 'source' => $enquiry->source, 'channel' => $enquiry->channel,
                'campaign' => $enquiry->campaign, 'requirement' => $enquiry->message], true, $enquiry->trip->user_id);
        }
        $enquiry->update(['reviewed_at' => now()]);

        return ['trip_id' => $trip->id ?? $enquiry->trip_id];
    }

    public function import(Request $r)
    {
        $d = $r->validate(['rows' => 'required|array|min:1|max:1000', 'brand_id' => 'nullable|exists:brands,id']);
        $brands = \App\Models\Brand::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [strtolower($n) => $id]);
        $out = ['created' => 0, 'duplicates' => 0, 'errors' => []];
        foreach ($d['rows'] as $i => $row) {
            $row = array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : null, $row);
            $row['channel'] = 'import';
            $row['source'] = ($row['source'] ?? '') ?: 'Excel import';
            $row['segment'] = strtolower($row['segment'] ?? '') === 'b2b' ? 'b2b' : 'b2c';
            $row['brand_id'] = $brands[strtolower($row['brand'] ?? '')] ?? $d['brand_id'] ?? null;
            $v = validator(array_filter($row, fn ($x) => $x !== null && $x !== ''), $this->rules());
            if ($v->fails()) {
                $out['errors'][] = 'Row '.($i + 2).': '.$v->errors()->first();

                continue;
            }
            $out[$this->leads->intake($v->validated())['duplicate'] ? 'duplicates' : 'created']++;
        }

        return $out;
    }

    // ---- tasks ----

    public function tasks(Request $r)
    {
        $u = $r->user();
        $q = Task::with('trip:id,code,customer_id,destination', 'trip.customer:id,name,phone', 'user:id,name');
        $u->allowed('dashboard_all') ? $q->when($r->filled('user_id'), fn ($q) => $q->where('user_id', $r->user_id)) : $q->where('user_id', $u->id);
        $scope = fn ($q, $view) => match ($view) {
            'overdue' => $q->whereNull('done_at')->where('due_at', '<', now()),
            'today' => $q->whereNull('done_at')->whereBetween('due_at', [today(), today()->endOfDay()]),
            'week' => $q->whereNull('done_at')->whereBetween('due_at', [today()->addDay(), today()->addDays(7)->endOfDay()]),
            'done' => $q->whereNotNull('done_at'),
            default => $q->whereNull('done_at'),
        };
        $counts = collect(['open', 'overdue', 'today', 'week', 'done'])->mapWithKeys(fn ($v) => [$v => $scope(clone $q, $v)->count()]);

        return ['counts' => $counts, 'rows' => $scope($q, $r->view)->orderBy('due_at', $r->view === 'done' ? 'desc' : 'asc')->limit(300)->get()];
    }

    public function saveTask(Request $r)
    {
        $d = $r->validate(['trip_id' => 'nullable|exists:trips,id', 'title' => 'required|string|max:190', 'due_at' => 'required|date', 'user_id' => 'nullable|exists:users,id', 'type' => 'nullable|in:followup,task']);
        $trip = ! empty($d['trip_id']) ? $this->guardTrip(Trip::find($d['trip_id'])) : null;
        $owner = $r->user()->allowed('assign') ? ($d['user_id'] ?? null) : null;
        $task = Task::create(['user_id' => $owner ?? $trip?->user_id ?? $r->user()->id, 'created_by' => $r->user()->id, 'type' => $d['type'] ?? 'followup'] + $d);
        $trip?->log('followup', "Follow-up set: {$task->title} · ".$task->due_at->format('d M, g:i A'));
        if ($task->user_id !== $r->user()->id) {
            $this->leads->alert($task->user_id, 'New task', $task->title, '/tasks');
        }

        return $task;
    }

    public function finishTask(Request $r, Task $task)
    {
        abort_unless($task->user_id === $r->user()->id || $r->user()->allowed('assign') || $task->created_by === $r->user()->id, 403);
        $d = $r->validate(['outcome' => 'nullable|string|max:1000', 'next_at' => 'nullable|date']);
        $task->update(['done_at' => now(), 'outcome' => $d['outcome'] ?? null]);
        if ($trip = $task->trip) {
            $this->contacted($trip);
            $trip->log('followup', 'Done: '.$task->title.(! empty($d['outcome']) ? " — {$d['outcome']}" : ''));
        }
        if (! empty($d['next_at'])) {
            Task::create(['trip_id' => $task->trip_id, 'user_id' => $task->user_id, 'created_by' => $r->user()->id, 'title' => $task->title, 'due_at' => $d['next_at'], 'type' => $task->type]);
        }

        return ['ok' => true];
    }
}
