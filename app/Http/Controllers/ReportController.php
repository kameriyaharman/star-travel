<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Brand;
use App\Models\Download;
use App\Models\Enquiry;
use App\Models\Expense;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Task;
use App\Models\Trip;
use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    public function __construct(private FinanceService $fin) {}

    private function range(Request $r): array
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);

        return [Carbon::parse($r->from ?: now()->startOfMonth())->startOfDay(), Carbon::parse($r->to ?: now()->endOfMonth())->endOfDay()];
    }

    /** Sales overview used by the dashboard. Executives see their own numbers. */
    public function dashboard(Request $r)
    {
        $u = $r->user();
        [$from, $to] = $this->range($r);
        $uid = $u->allowed('dashboard_all') ? $r->user_id : $u->id;
        $scope = fn ($q) => $q->when($uid, fn ($q) => $q->where('user_id', $uid));
        $trips = $scope(Trip::whereBetween('received_at', [$from, $to]))->get(['id', 'source', 'destination', 'converted_at', 'brand_id', 'user_id', 'segment', 'package_amount', 'stage']);
        $won = $scope(Trip::whereBetween('converted_at', [$from, $to]))->where('stage', '!=', 'cancelled')->get(['id', 'brand_id', 'user_id', 'segment', 'package_amount', 'tax_amount', 'estimated_cost', 'commission']);
        $span = $from->diffInDays($to) + 1;
        $before = $scope(Trip::whereBetween('received_at', [$from->copy()->subDays($span), $from->copy()->subSecond()]))->count();
        $quotes = Quote::whereNotNull('sent_at')->whereBetween('sent_at', [$from, $to])->whereHas('trip', $scope)->count();
        $tasks = fn () => $scope(Task::whereNull('done_at'));
        $soon = [today()->toDateString(), today()->addDays(7)->toDateString()];
        $group = fn ($rows, $key) => $rows->groupBy($key)->map(fn ($g, $k) => ['name' => $k ?: 'Not set', 'leads' => $g->count(), 'converted' => $g->whereNotNull('converted_at')->count()])->sortByDesc('leads')->values();
        $out = [
            'revenue' => $won->sum('package_amount'), 'converted' => $won->count(), 'leads' => $trips->count(), 'leads_before' => $before, 'quotes' => $quotes,
            'conversion' => $trips->count() ? round($trips->whereNotNull('converted_at')->count() / $trips->count() * 100, 1) : 0,
            'followups' => ['today' => $tasks()->whereBetween('due_at', [today(), today()->endOfDay()])->count(), 'overdue' => $tasks()->where('due_at', '<', now())->count(), 'yesterday' => $tasks()->whereBetween('due_at', [today()->subDay(), today()->subSecond()])->count(),
                'week' => $tasks()->whereBetween('due_at', [today()->addDay(), today()->addDays(7)->endOfDay()])->count()],
            'starting' => ['week' => $scope(Trip::whereIn('stage', ['converted', 'on_trip'])->whereBetween('start_date', $soon))->count(), 'today' => $scope(Trip::whereIn('stage', ['converted', 'on_trip'])->where('start_date', $soon[0]))->count()],
            'sources' => $group($trips, 'source'), 'destinations' => $group($trips, 'destination')->take(6),
            'next_calls' => $tasks()->with('trip:id,code,customer_id,destination', 'trip.customer:id,name,phone')->where('due_at', '<=', today()->endOfDay())->orderBy('due_at')->limit(6)->get(),
        ];
        if ($u->allowed('dashboard_all')) {
            $brands = Brand::get(['id', 'name', 'color']);
            $users = User::get(['id', 'name'])->pluck('name', 'id');
            $out['brands'] = $brands->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'color' => $b->color, 'leads' => $trips->where('brand_id', $b->id)->count(), 'converted' => $won->where('brand_id', $b->id)->count(), 'revenue' => $won->where('brand_id', $b->id)->sum('package_amount')])->sortByDesc('leads')->values();
            $out['team'] = $trips->whereNotNull('user_id')->groupBy('user_id')->map(fn ($g, $id) => ['id' => $id, 'name' => $users[$id] ?? '', 'leads' => $g->count(), 'converted' => $won->where('user_id', $id)->count(), 'revenue' => $won->where('user_id', $id)->sum('package_amount')])->sortByDesc('leads')->values();
            $out['segments'] = collect(['b2c', 'b2b'])->map(fn ($s) => ['name' => strtoupper($s), 'leads' => $trips->where('segment', $s)->count(), 'converted' => $won->where('segment', $s)->count(), 'revenue' => $won->where('segment', $s)->sum('package_amount')]);
            $out['pending_bookings'] = Booking::whereIn('status', BookingController::UNCONFIRMED)->count();
        }

        return $out;
    }

    public function activity(Request $r)
    {
        return Activity::with('user:id,name', 'trip:id,code')->when($r->filled('user_id'), fn ($q) => $q->where('user_id', $r->user_id))->latest('id')->limit(200)->get();
    }

    /**
     * Every report is a plain table: columns [key, label, format] plus rows.
     */
    public function show(Request $r, string $name)
    {
        $finance = ['collections', 'monthly', 'customer-outstanding', 'supplier-outstanding', 'settlements', 'verification', 'expenditure', 'trip-profit', 'brand-profit', 'commission'];
        abort_if(in_array($name, $finance) && ! $r->user()->allowed('finance'), 403, 'Finance reports need finance access.');
        $w = $this->range($r);
        $c = fn (string $spec) => array_map(fn ($x) => array_pad(explode(':', $x), 3, 'text'), explode('|', $spec));
        $pct = fn ($a, $b) => $b > 0 ? round($a / $b * 100, 1) : 0;
        $user = User::pluck('name', 'id');

        $sales = function (string $key, callable $label) use ($w, $pct) {
            $leads = Trip::whereBetween('received_at', $w)->with('brand:id,name')->get();
            $won = Trip::whereBetween('converted_at', $w)->where('stage', '!=', 'cancelled')->with('brand:id,name')->get();
            $quotes = Quote::whereNotNull('sent_at')->whereBetween('sent_at', $w)->with('trip')->get();

            return $leads->pluck($key)->merge($won->pluck($key))->unique()->map(function ($k) use ($leads, $won, $quotes, $key, $label, $pct) {
                $l = $leads->filter(fn ($t) => $t->$key === $k);
                $x = $won->filter(fn ($t) => $t->$key === $k);
                $rev = $x->sum('package_amount');
                $profit = $x->sum(fn ($t) => $t->package_amount - $t->tax_amount - $t->estimated_cost - $t->commission);

                return ['name' => $label($k), 'leads' => $l->count(), 'quotes' => $quotes->filter(fn ($q) => $q->trip->$key === $k)->count(), 'converted' => $x->count(), 'conversion' => $pct($l->whereNotNull('converted_at')->count(), $l->count()),
                    'dropped' => $l->where('stage', 'dropped')->count(), 'revenue' => $rev, 'profit' => $profit, 'margin' => $pct($profit, $rev)];
            })->sortByDesc('leads')->values();
        };
        $salesCols = 'leads:Leads:num|quotes:Quotes sent:num|converted:Converted:num|conversion:Conversion:pct|dropped:Dropped:num|revenue:Revenue:inr|profit:Est. profit:inr|margin:Profit %:pct';
        $brand = Brand::pluck('name', 'id');

        [$cols, $rows] = match ($name) {
            'team' => [$c("name:Sales person|$salesCols"), $sales('user_id', fn ($k) => $user[$k] ?? 'Unassigned')],
            'brands' => [$c("name:Brand|$salesCols"), $sales('brand_id', fn ($k) => $brand[$k] ?? 'No brand')],
            'sources' => [$c("name:Lead source|$salesCols"), $sales('source', fn ($k) => $k)],
            'destinations' => [$c("name:Destination|$salesCols"), $sales('destination', fn ($k) => $k ?: 'Not set')],
            'segments' => [$c("name:Segment|$salesCols"), $sales('segment', fn ($k) => strtoupper($k))],
            'trips' => [$c('code:Trip:trip|customer:Guest|destination:Destination|user:Sales|converted_at:Confirmed:date|billed:Amount:inr|estimated_profit:Est. profit:inr|margin:Actual %:pct'),
                $this->fin->tripMoney(fn ($q) => $q->whereBetween('converted_at', $w))],
            'campaigns' => [$c('campaign:Campaign|source:Source|brand:Brand|leads:Leads:num|duplicates:Repeat:num|converted:Converted:num|conversion:Conversion:pct|revenue:Revenue:inr'),
                Enquiry::whereBetween('created_at', $w)->with('trip', 'brand')->get()->groupBy(fn ($e) => $e->campaign.'|'.$e->source.'|'.$e->brand_id)->map(fn ($g) => ['campaign' => $g[0]->campaign ?: 'No campaign', 'source' => $g[0]->source, 'brand' => $g[0]->brand?->name,
                    'leads' => $g->where('duplicate', false)->count(), 'duplicates' => $g->where('duplicate', true)->count(), 'converted' => $x = $g->where('duplicate', false)->filter(fn ($e) => $e->trip->converted_at)->count(), 'conversion' => $pct($x, $g->where('duplicate', false)->count()),
                    'revenue' => $g->where('duplicate', false)->sum(fn ($e) => $e->trip->converted_at ? $e->trip->package_amount : 0)])->sortByDesc('leads')->values()],
            'cost-per-lead' => [$c('brand:Brand|platform:Platform|spend:Ad spend (total entered):inr|leads:Leads:num|cpl:Cost per lead:inr|converted:Converted:num|cpc:Cost per conversion:inr'),
                Brand::get()->flatMap(fn ($b) => collect(['Google Ads' => $b->google_spend, 'Meta Ads' => $b->meta_spend])->map(function ($spend, $src) use ($b, $w) {
                    $t = Trip::where(['brand_id' => $b->id, 'source' => $src])->whereBetween('received_at', $w)->get(['converted_at']);
                    $x = $t->whereNotNull('converted_at')->count();

                    return ['brand' => $b->name, 'platform' => $src, 'spend' => $spend, 'leads' => $t->count(), 'cpl' => $spend && $t->count() ? round($spend / $t->count()) : null, 'converted' => $x, 'cpc' => $spend && $x ? round($spend / $x) : null];
                })->values())],
            'dropped' => [$c('code:Trip:trip|customer:Guest|destination:Destination|source:Source|user:Sales|reason:Reason'), Trip::where('stage', 'dropped')->whereBetween('received_at', $w)->with('customer')->latest('id')->get()
                ->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'customer' => $t->customer->name, 'destination' => $t->destination, 'source' => $t->source, 'user' => $user[$t->user_id] ?? '', 'reason' => $t->drop_reason])],
            'employees' => [$c('name:Employee|allocated:Allocated:num|contacted:Contacted:num|pending:Pending:num|response:Avg first response (min):num|quotes:Quotes:num|followups:Follow-ups done:num|converted:Converted:num|revenue:Revenue:inr'), User::where('takes_leads', true)->get()->map(function ($u) use ($w) {
                $t = Trip::where('user_id', $u->id)->whereBetween('assigned_at', $w)->get();
                $x = Trip::where('user_id', $u->id)->whereBetween('converted_at', $w)->where('stage', '!=', 'cancelled')->get();
                $done = $t->whereNotNull('contacted_at');

                return ['name' => $u->name, 'allocated' => $t->count(), 'contacted' => $done->count(), 'pending' => $t->count() - $done->count(), 'response' => $done->count() ? round($done->avg(fn ($z) => max(0, $z->assigned_at->diffInMinutes($z->contacted_at, false)))) : null,
                    'quotes' => Quote::where('user_id', $u->id)->whereBetween('created_at', $w)->count(), 'followups' => Task::where('user_id', $u->id)->whereBetween('done_at', $w)->count(), 'converted' => $x->count(), 'revenue' => $x->sum('package_amount')];
            })],
            'bookings' => [$c('code:Trip:trip|customer:Guest|type:Type|title:Service|supplier:Supplier|start:From:date|end:To:date|status:Status:status|quoted:Quoted:inr|actual:Actual:inr|diff:Difference:inr'),
                Booking::whereBetween('start_date', $w)->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))->with('trip.customer', 'supplier')->orderBy('start_date')->get()->map(fn ($b) => ['id' => $b->trip_id, 'code' => $b->trip->code, 'customer' => $b->trip->customer->name, 'type' => ucfirst($b->type), 'title' => $b->title, 'supplier' => $b->supplier?->name,
                    'start' => $b->start_date?->toDateString(), 'end' => $b->end_date?->toDateString(), 'status' => $b->status, 'quoted' => $b->quoted_cost, 'actual' => $b->actual_cost === null ? null : $b->actual_cost + $b->extra_cost, 'diff' => $b->actual_cost === null ? null : $b->quoted_cost - $b->actual_cost - $b->extra_cost])],
            'vendor-volume' => [$c('name:Supplier|type:Type|bookings:Bookings:num|quoted:Quoted:inr|actual:Actual:inr'), Booking::whereBetween('start_date', $w)->whereNotNull('supplier_id')->where('status', '!=', 'cancelled')->with('supplier')->get()->groupBy('supplier_id')
                ->map(fn ($g) => ['name' => $g[0]->supplier->name, 'type' => ucfirst($g[0]->supplier->type), 'bookings' => $g->count(), 'quoted' => $g->sum('quoted_cost'), 'actual' => $g->sum(fn ($b) => $b->actual_cost + $b->extra_cost)])->sortByDesc('bookings')->values()],
            'collections' => [$c('date:Date:date|count:Payments:num|amount:Collected:inr|refunds:Refunds:inr'), Payment::where('status', 'verified')->whereIn('direction', ['in', 'refund'])->whereBetween('paid_at', $w)->get()->groupBy(fn ($p) => $p->paid_at->toDateString())
                ->map(fn ($g, $d) => ['date' => $d, 'count' => $g->count(), 'amount' => $g->where('direction', 'in')->sum('amount'), 'refunds' => $g->where('direction', 'refund')->sum('amount')])->sortByDesc('date')->values()],
            'monthly' => [$c('month:Month|in:Collected:inr|out:Paid to suppliers:inr|refunds:Refunds:inr|expenses:Expenses:inr|net:Net cash:inr'), $this->monthly()],
            'customer-outstanding' => [$c('code:Trip:trip|customer:Customer|phone:Phone|billed:Billed:inr|received:Received:inr|outstanding:Outstanding:inr|due_date:Due:date|state:Status:status'), $this->fin->tripMoney()->where('outstanding', '>', 0)->sortByDesc('outstanding')->values()],
            'supplier-outstanding' => [$c('name:Supplier|type:Type|bookings:Entries:num|total:Total:inr|paid:Paid:inr|outstanding:Outstanding:inr|overdue:Overdue:inr|next_due:Next due:date'), $this->fin->supplierBalances($r->type)->where('outstanding', '>', 0)->sortByDesc('outstanding')->values()],
            'settlements', 'verification' => [$c('date:Date:date|party:Paid by / to|kind:Type|amount:Amount:inr|mode:Mode|ref:Reference|status:Status:status|recorded:Recorded by|verified:Verified by'),
                Payment::whereBetween('paid_at', $w)->when($name === 'settlements', fn ($q) => $q->where('direction', 'out'))->with('supplier', 'trip.customer')->latest('paid_at')->get()->map(fn ($p) => ['date' => $p->paid_at->toDateString(), 'party' => $p->supplier?->name ?? $p->trip?->customer?->name.' · '.$p->trip?->code,
                    'kind' => ['in' => 'Received', 'out' => 'Supplier', 'refund' => 'Refund'][$p->direction], 'amount' => $p->amount, 'mode' => $p->mode, 'ref' => $p->txn_ref, 'status' => $p->status, 'recorded' => $user[$p->recorded_by] ?? '', 'verified' => $user[$p->verified_by] ?? ''])],
            'expenditure' => [$c('head:Head|amount:Amount:inr'), collect(Payable::whereBetween('service_date', $w)->with('supplier')->get()->groupBy('supplier.type')->map(fn ($g, $t) => ['head' => ['hotel' => 'Hotels', 'cab' => 'Transport', 'activity' => 'Activities', 'other' => 'Other suppliers'][$t], 'amount' => $g->sum('amount')])->values()->all())
                ->merge(Expense::whereBetween('spent_on', $w)->get()->groupBy('category')->map(fn ($g, $k) => ['head' => $k, 'amount' => $g->sum('amount')])->values()->all())],
            'trip-profit' => [$c('code:Trip:trip|customer:Customer|revenue:Value excl. tax:inr|hotel_cost:Hotel:inr|transport_cost:Transport:inr|other_cost:Activities:inr|commission:Commission:inr|expenses:Expenses:inr|estimated_profit:Est. profit:inr|actual_profit:Actual profit:inr|margin:Margin:pct'), $this->fin->tripMoney(fn ($q) => $q->whereBetween('converted_at', $w))],
            'brand-profit' => [$c('name:Brand|trips:Trips:num|revenue:Value excl. tax:inr|spent:Recorded cost:inr|estimated_profit:Est. profit:inr|actual_profit:Actual profit:inr|margin:Margin:pct'), $this->fin->tripMoney(fn ($q) => $q->whereBetween('converted_at', $w))->groupBy('brand')
                ->map(fn ($g, $k) => ['name' => $k ?: 'No brand', 'trips' => $g->count(), 'revenue' => $g->sum('revenue'), 'spent' => $g->sum('spent'), 'estimated_profit' => $g->sum('estimated_profit'), 'actual_profit' => $g->sum('actual_profit'), 'margin' => $pct($g->sum('actual_profit'), $g->sum('revenue'))])->values()],
            'commission' => [$c('code:Trip:trip|agent:Agent|customer:Guest|revenue:Value excl. tax:inr|commission:Commission:inr|commission_paid:Paid:inr|due:Due:inr'), $this->fin->tripMoney()->where('commission', '>', 0)->map(fn ($t) => $t + ['due' => $t['commission'] - $t['commission_paid']])->values()],
            default => abort(404),
        };

        return ['columns' => $cols, 'rows' => $rows->values(), 'from' => $w[0]->toDateString(), 'to' => $w[1]->toDateString()];
    }

    private function monthly()
    {
        $out = collect();
        for ($i = 0; $i < 12; $i++) {
            $m = now()->startOfMonth()->subMonths($i);
            $w = [$m, $m->copy()->endOfMonth()];
            $p = Payment::where('status', 'verified')->whereBetween('paid_at', $w)->selectRaw('direction, sum(amount) s')->groupBy('direction')->pluck('s', 'direction');
            $e = (float) Expense::whereBetween('spent_on', $w)->sum('amount');
            $row = ['month' => $m->format('M Y'), 'in' => (float) ($p['in'] ?? 0), 'out' => (float) ($p['out'] ?? 0), 'refunds' => (float) ($p['refund'] ?? 0), 'expenses' => $e];
            $out->push($row + ['net' => $row['in'] - $row['out'] - $row['refunds'] - $e]);
        }

        return $out;
    }

    public function downloads()
    {
        return Download::with('user:id,name')->latest('id')->limit(200)->get();
    }

    public function logDownload(Request $r)
    {
        return Download::create($r->validate(['name' => 'required|string|max:120', 'filters' => 'nullable|string|max:190', 'rows' => 'integer|min:0']) + ['user_id' => $r->user()->id]);
    }
}
