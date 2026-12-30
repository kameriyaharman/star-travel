<?php

namespace App\Http\Controllers;

use App\Models\Amendment;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\FinanceService;
use App\Services\LeadService;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public const STATUSES = ['pending', 'enquiry_sent', 'on_hold', 'confirmed', 'checked_in', 'checked_out', 'changed', 'cancelled'];

    public const UNCONFIRMED = ['pending', 'enquiry_sent', 'on_hold'];

    public function __construct(private FinanceService $finance) {}

    public function index(Request $r)
    {
        $like = $this->search($r->q);
        $q = Booking::with('trip:id,code,customer_id,destination,stage', 'trip.customer:id,name,phone', 'supplier:id,name,phone', 'payable')
            ->when($r->filled('type'), fn ($q) => $q->whereIn('type', explode(',', $r->type)))
            ->when($r->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $r->supplier_id))
            ->when($r->filled('from'), fn ($q) => $q->where('start_date', '>=', $r->from))->when($r->filled('to'), fn ($q) => $q->where('start_date', '<=', $r->to))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('confirmation_no', 'like', $like)
                ->orWhereHas('trip', fn ($t) => $t->where('code', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)))));
        $counts = (clone $q)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return ['counts' => $counts, 'page' => $q->when($r->filled('status'), fn ($q) => $q->whereIn('status', explode(',', $r->status)))
            ->orderBy('start_date', $r->dir === 'desc' ? 'desc' : 'asc')->orderBy('id')->paginate(min(200, (int) ($r->per_page ?: 10)))];
    }

    private function data(Request $r): array
    {
        $s = 'nullable|string|max:190';

        return $r->validate([
            'title' => 'sometimes|required|string|max:190', 'supplier_id' => 'nullable|exists:suppliers,id', 'city' => $s, 'start_date' => 'nullable|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'qty' => 'nullable|integer|min:1|max:500', 'nights' => 'nullable|integer|min:1|max:90', 'pax' => 'nullable|integer|min:1|max:500', 'room' => 'nullable|string|max:60', 'meal' => 'nullable|string|max:10',
            'quoted_cost' => 'nullable|numeric|min:0', 'actual_cost' => 'nullable|numeric|min:0', 'extra_cost' => 'nullable|numeric|min:0', 'customer_charge' => 'nullable|numeric|min:0',
            'status' => ['nullable', Rule::in(self::STATUSES)], 'confirmation_no' => $s, 'remarks' => 'nullable|string|max:2000', 'details' => 'nullable|array', 'details.*' => 'nullable|max:500',
        ]);
    }

    public function store(Request $r, Trip $trip)
    {
        $type = $r->validate(['type' => 'required|in:hotel,transport,activity,flight,visa,service', 'title' => 'required'])['type'];
        abort_unless($trip->converted_at, 422, 'Confirm the trip before adding bookings.');
        $d = array_filter($this->data($r), fn ($v) => $v !== null);

        return DB::transaction(function () use ($trip, $type, $d) {
            $b = $trip->bookings()->create(['type' => $type, 'pax' => $trip->adults + $trip->children, 'start_date' => $trip->start_date] + $d);
            $b->start_date || $b->update(['start_date' => $trip->start_date]);
            $this->afterSave($b->refresh());
            $trip->log('booking', "{$b->title} added to bookings");

            return $b;
        });
    }

    public function update(Request $r, Booking $booking)
    {
        $d = $this->data($r);
        foreach (['qty', 'nights', 'pax', 'quoted_cost', 'extra_cost', 'customer_charge', 'status'] as $k) {
            if (array_key_exists($k, $d) && $d[$k] === null) {
                unset($d[$k]);
            }
        }
        if (isset($d['details'])) {
            $d['details'] = array_merge($booking->details ?? [], $d['details']);
        }

        return DB::transaction(function () use ($booking, $d) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $was = $booking->status;
            $booking->fill($d);
            if ($booking->status === 'cancelled' && $was !== 'cancelled' && ! array_key_exists('actual_cost', $d)) {
                $booking->fill(['actual_cost' => 0, 'extra_cost' => 0]);
            }
            $booking->save();
            $this->afterSave($booking);
            if ($was !== $booking->status) {
                $booking->trip->log('booking', "{$booking->title}: ".str_replace('_', ' ', $was).' → '.str_replace('_', ' ', $booking->status));
            }

            return $booking->load('supplier:id,name,phone', 'payable');
        });
    }

    private function afterSave(Booking $b): void
    {
        if (! in_array($b->status, self::UNCONFIRMED, true) && $b->status !== 'cancelled') {
            abort_if($b->actual_cost === null, 422, 'Enter the actual cost to confirm this booking.');
            abort_unless($b->supplier_id, 422, 'Select a supplier to confirm this booking.');
            $b->update(['confirmed_at' => $b->confirmed_at ?? now(), 'voucher_no' => $b->voucher_no ?? 'V'.str_pad($b->id, 5, '0', STR_PAD_LEFT)]);
        }
        $this->finance->syncPayable($b);
    }

    public function attach(Request $r, Booking $booking)
    {
        $r->validate(['file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $booking->update(['attachment' => $this->keep($r->file('file'), 'bookings')]);

        return ['attachment' => $booking->attachment];
    }

    public function voucher(Booking $booking)
    {
        abort_unless($booking->voucher_no, 422, 'The voucher is ready once the booking is confirmed.');
        $booking->load('trip.customer', 'trip.brand', 'supplier', 'hotel');

        return Pdf::loadView('pdf.voucher', ['b' => $booking, 'org' => Settings::get('org')])->download("{$booking->voucher_no}.pdf");
    }

    public function dashboard()
    {
        $w = [today()->toDateString(), today()->addDays(7)->toDateString()];
        $b = fn () => Booking::with('trip:id,code,customer_id', 'trip.customer:id,name,phone', 'supplier:id,name');
        $trip = fn () => Trip::with('customer:id,name,phone')->withCount(['bookings', 'bookings as pending_bookings' => fn ($q) => $q->whereIn('status', self::UNCONFIRMED)]);

        return [
            'new_trips' => $trip()->whereIn('stage', ['converted', 'on_trip'])->has('bookings')->orderBy('start_date')->limit(100)->get()->filter(fn ($t) => $t->pending_bookings > 0)->take(8)->values(),
            'cards' => [
                'pending_hotels' => Booking::where('type', 'hotel')->whereIn('status', self::UNCONFIRMED)->count(), 'pending_cabs' => Booking::where('type', 'transport')->whereIn('status', self::UNCONFIRMED)->count(),
                'pending_other' => Booking::whereNotIn('type', ['hotel', 'transport'])->whereIn('status', self::UNCONFIRMED)->count(),
                'checkins' => Booking::where('type', 'hotel')->where('status', '!=', 'cancelled')->whereBetween('start_date', $w)->count(),
                'checkouts' => Booking::where('type', 'hotel')->where('status', '!=', 'cancelled')->whereBetween('end_date', $w)->count(), 'live' => Trip::where('stage', 'on_trip')->count(),
            ],
            'arrivals' => $b()->where('type', 'hotel')->where('status', '!=', 'cancelled')->whereBetween('start_date', $w)->orderBy('start_date')->limit(8)->get(),
            'departures' => $b()->where('type', 'hotel')->where('status', '!=', 'cancelled')->whereBetween('end_date', $w)->orderBy('end_date')->limit(8)->get(),
            'cabs' => $b()->where('type', 'transport')->where('status', '!=', 'cancelled')->where('end_date', '>=', $w[0])->where('start_date', '<=', $w[1])->orderBy('start_date')->limit(8)->get(),
        ];
    }

    public function calendar(Request $r)
    {
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $out = [];
        foreach (Trip::whereIn('stage', Trip::CONFIRMED)->whereBetween('start_date', [$d['from'], $d['to']])->with('customer:id,name')->get() as $t) {
            $out[] = ['date' => $t->start_date->toDateString(), 'kind' => 'trip', 'title' => "{$t->customer->name} · {$t->destination}", 'sub' => $t->code.' starts', 'status' => $t->stage, 'trip_id' => $t->id];
        }
        $q = Booking::where('status', '!=', 'cancelled')->where('start_date', '<=', $d['to'])->where(fn ($w) => $w->where('end_date', '>=', $d['from'])->orWhereNull('end_date'))->with('trip:id,code,customer_id', 'trip.customer:id,name');
        foreach ($q->get() as $b) {
            $who = $b->trip->customer->name;
            $add = function ($date, $kind, $label) use (&$out, $b, $who, $d) {
                if ($date && $date->toDateString() >= date('Y-m-d', strtotime($d['from'])) && $date->toDateString() <= date('Y-m-d', strtotime($d['to']))) {
                    $out[] = ['date' => $date->toDateString(), 'kind' => $kind, 'title' => "$label · {$b->title}", 'sub' => "$who · {$b->trip->code}".(! empty($b->details['driver_name']) ? " · {$b->details['driver_name']}" : ''), 'status' => $b->status, 'trip_id' => $b->trip_id];
                }
            };
            if ($b->type === 'hotel') {
                $add($b->start_date, 'arrival', 'Check-in');
                $add($b->end_date, 'departure', 'Check-out');
            } else {
                $add($b->start_date, $b->type === 'transport' ? 'cab' : 'activity', $b->type === 'transport' ? 'Cab' : ucfirst($b->type));
            }
        }

        return $out;
    }

    /** Change the price of a confirmed trip, or cancel it with a retained charge. */
    public function amend(Request $r, Trip $trip, LeadService $leads)
    {
        abort_unless($trip->converted_at, 422, 'Only confirmed trips can be amended.');
        abort_if($trip->stage === 'cancelled', 422, 'This trip is already cancelled.');
        $d = $r->validate(['type' => 'required|in:amendment,cancellation', 'reason' => 'required|string|max:1000', 'new_amount' => 'required|numeric|min:0', 'start_date' => 'nullable|date']);

        return DB::transaction(function () use ($trip, $d, $leads) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            $received = $trip->payments()->where('status', 'verified')->selectRaw("coalesce(sum(case when direction='in' then amount when direction='refund' then -amount else 0 end),0) s")->value('s');
            $old = $trip->package_amount;
            $rate = $old > 0 ? $trip->tax_amount / $old : 0;
            $a = Amendment::create(['trip_id' => $trip->id, 'user_id' => auth()->id(), 'type' => $d['type'], 'reason' => $d['reason'], 'old_amount' => $old, 'new_amount' => $d['new_amount'], 'refund_due' => max(0, $received - $d['new_amount'])]);
            $trip->update(['package_amount' => $d['new_amount'], 'tax_amount' => round($d['new_amount'] * $rate, 2)]);
            $trip->instalments()->delete();
            $trip->instalments()->create(['label' => $d['type'] === 'cancellation' ? 'Cancellation charge' : 'Revised amount', 'amount' => $d['new_amount'], 'due_date' => today()]);
            if ($d['type'] === 'cancellation') {
                $trip->update(['stage' => 'cancelled', 'commission' => 0]);
                // Unconfirmed services simply drop. Confirmed ones need the supplier's cancellation charge from operations.
                $trip->bookings()->whereIn('status', self::UNCONFIRMED)->update(['status' => 'cancelled', 'actual_cost' => 0, 'customer_charge' => 0]);
                $trip->bookings()->update(['customer_charge' => 0]);
            } elseif (! empty($d['start_date']) && $trip->start_date && $d['start_date'] !== $trip->start_date->toDateString()) {
                $shift = (int) $trip->start_date->diffInDays($d['start_date'], false);
                $trip->update(['start_date' => $d['start_date']]);
                foreach ($trip->bookings()->where('status', '!=', 'cancelled')->get() as $b) {
                    $b->update(['start_date' => $b->start_date?->addDays($shift), 'end_date' => $b->end_date?->addDays($shift), 'status' => in_array($b->status, self::UNCONFIRMED) ? $b->status : 'changed']);
                    $this->finance->syncPayable($b->refresh());
                }
            }
            $trip->log('amendment', ($d['type'] === 'cancellation' ? 'Trip cancelled' : 'Trip amended').": {$d['reason']} · ".Settings::inr($old).' → '.Settings::inr($d['new_amount']));
            $leads->alertModule('finance', $d['type'] === 'cancellation' ? 'Trip cancelled' : 'Trip amended', "{$trip->code} · refund due ".Settings::inr($a->refund_due), "/trips/{$trip->id}?tab=payments");
            $leads->alertModule('operations', $d['type'] === 'cancellation' ? 'Trip cancelled' : 'Trip amended', $trip->code, "/trips/{$trip->id}?tab=bookings");

            return $a;
        });
    }

    public function amendments()
    {
        return Amendment::with('trip:id,code,customer_id,stage', 'trip.customer:id,name', 'user:id,name')->latest('id')->limit(300)->get();
    }
}
