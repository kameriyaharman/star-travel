<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\VendorBill;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinanceService
{
    /** Confirmed cost always lands in the supplier ledger, exactly once per booking. */
    public function syncPayable(Booking $b): void
    {
        $payable = Payable::where('booking_id', $b->id)->first();
        $committed = $payable ? round($payable->paid + $payable->in_verification, 2) : 0;

        if (in_array($b->status, ['pending', 'enquiry_sent', 'on_hold'], true)) {
            abort_if($committed > 0, 422, 'A payment is already recorded against this booking, so it cannot go back to an unconfirmed status.');
            $payable?->delete();

            return;
        }

        // A cancelled booking keeps only the cancellation charge the supplier retained.
        $amount = round((float) $b->actual_cost + (float) $b->extra_cost, 2);
        abort_if($amount < $committed, 422, 'The cost cannot be lower than '.Settings::inr($committed).', which is already paid to this supplier.');
        if ($amount <= 0) {
            $payable?->delete();

            return;
        }
        abort_unless($b->supplier_id, 422, 'Select a supplier before confirming this booking.');
        abort_if($payable && $committed > 0 && $payable->supplier_id !== $b->supplier_id, 422, 'This booking is already paid, so its supplier cannot be changed.');

        $supplier = $b->supplier;
        $end = $b->end_date ?? $b->start_date ?? today();
        Payable::updateOrCreate(['booking_id' => $b->id], [
            'supplier_id' => $b->supplier_id, 'trip_id' => $b->trip_id, 'description' => $b->title, 'amount' => $amount,
            'service_date' => $b->start_date, 'due_date' => $end->copy()->addDays($supplier->settlement_days),
        ]);
    }

    /** @param array<int,float> $allocations payable id => amount */
    public function settle(Supplier $supplier, array $data, array $allocations): Payment
    {
        return DB::transaction(function () use ($supplier, $data, $allocations) {
            // Lock the supplier first so two people cannot settle the same dues together.
            Supplier::whereKey($supplier->id)->lockForUpdate()->first();
            $total = 0;
            foreach ($allocations as $id => $amount) {
                $p = Payable::find($id);
                abort_unless($p && $p->supplier_id === $supplier->id, 422, 'A selected booking does not belong to this supplier.');
                abort_if($p->disputed, 422, "{$p->description} is marked as disputed. Clear the dispute before paying.");
                abort_if($amount <= 0, 422, 'Every selected booking needs an amount above zero.');
                abort_if(round($amount, 2) > $p->payableNow(), 422, "{$p->description}: only ".Settings::inr($p->payableNow()).' is open for payment.');
                $total += $amount;
            }
            abort_if(abs($total - (float) $data['amount']) > 0.01, 422, 'The allocated total must match the payment amount.');

            $payment = Payment::create($data + ['direction' => 'out', 'supplier_id' => $supplier->id, 'recorded_by' => auth()->id()]);
            foreach ($allocations as $id => $amount) {
                $payment->allocations()->create(['payable_id' => $id, 'amount' => $amount]);
            }

            return $payment;
        });
    }

    /** Compare an incoming bill with bookings, earlier bills and past payments. */
    public function findDuplicateBills(array $b): Collection
    {
        $hits = collect();
        $sameInvoice = fn ($x) => ! empty($b['invoice_no']) && strcasecmp(trim((string) $x), trim($b['invoice_no'])) === 0;
        $sameAmount = fn ($x) => abs((float) $x - (float) $b['amount']) < 1;

        foreach (VendorBill::where('supplier_id', $b['supplier_id'])->where('status', '!=', 'rejected')->with('trip.customer', 'payable')->get() as $old) {
            $why = [];
            $sameInvoice($old->invoice_no) && $why[] = 'Same invoice number';
            ! empty($b['payable_id']) && $old->payable_id == $b['payable_id'] && $why[] = 'Same booking';
            ! empty($b['service_from']) && $old->service_from?->toDateString() === $b['service_from'] && $sameAmount($old->amount) && $why[] = 'Same service date and amount';
            ! empty($b['customer_name']) && strcasecmp((string) $old->customer_name, $b['customer_name']) === 0 && $sameAmount($old->amount) && $why[] = 'Same customer and amount';
            $why && $hits->push($this->hit('bill', $why, $old->payable, $old->invoice_no, $old->customer_name, $old->amount));
        }

        $q = Payable::where('supplier_id', $b['supplier_id'])->with('trip.customer', 'allocations.payment');
        foreach ($q->get() as $p) {
            if ($p->paid + $p->in_verification <= 0) {
                continue;
            }
            $why = [];
            $sameInvoice($p->invoice_no) && $why[] = 'Same invoice number';
            ! empty($b['payable_id']) && $p->id == $b['payable_id'] && $why[] = 'Booking already has a payment';
            ! empty($b['trip_id']) && $p->trip_id == $b['trip_id'] && $sameAmount($p->amount) && $why[] = 'Same trip and amount';
            ! empty($b['customer_name']) && strcasecmp((string) $p->trip?->customer?->name, $b['customer_name']) === 0 && $sameAmount($p->amount) && $why[] = 'Same customer and amount';
            if ($why && ! $hits->contains(fn ($h) => $h['payable_id'] === $p->id)) {
                $hits->push($this->hit('payment', $why, $p, $p->invoice_no, $p->trip?->customer?->name, $p->amount));
            }
        }

        return $hits->values();
    }

    private function hit(string $kind, array $why, ?Payable $p, ?string $invoice, ?string $customer, float $amount): array
    {
        $payment = $p?->allocations()->with('payment')->get()->pluck('payment')->where('status', '!=', 'rejected')->sortByDesc('paid_at')->first();

        return [
            'kind' => $kind, 'reasons' => $why, 'payable_id' => $p?->id, 'invoice_no' => $invoice, 'customer' => $customer, 'amount' => $amount,
            'trip' => $p?->trip?->code, 'state' => $p?->state, 'paid' => $p?->paid ?? 0, 'balance' => $p?->balance,
            'payment_date' => $payment?->paid_at?->toDateString(), 'txn_ref' => $payment?->txn_ref, 'proof' => $payment?->proof, 'payment_status' => $payment?->status,
        ];
    }

    /** Money position of confirmed trips, one row each. */
    public function tripMoney(?callable $filter = null): Collection
    {
        $q = Trip::whereNotNull('converted_at')->with('customer:id,name,phone', 'brand:id,name', 'agent:id,agency_name', 'user:id,name')
            ->withSum(['payments as received' => fn ($q) => $q->where(['direction' => 'in', 'status' => 'verified'])], 'amount')
            ->withSum(['payments as in_verification' => fn ($q) => $q->where(['direction' => 'in', 'status' => 'pending'])], 'amount')
            ->withSum(['payments as refunded' => fn ($q) => $q->where(['direction' => 'refund', 'status' => 'verified'])], 'amount')
            ->withSum('expenses as expense_total', 'amount')
            ->withMax('amendments as last_amended', 'id')
            ->with('bookings:id,trip_id,type,status,quoted_cost,actual_cost,extra_cost,customer_charge', 'instalments');
        $filter && $filter($q);

        return $q->orderByDesc('converted_at')->orderByDesc('id')->get()->map(fn ($t) => $this->position($t));
    }

    private function position(Trip $t): array
    {
        $live = $t->bookings->where('status', '!=', 'cancelled');
        $extra = $live->sum('customer_charge');
        $done = $t->bookings->filter(fn ($b) => ! in_array($b->status, ['pending', 'enquiry_sent', 'on_hold']));
        $cost = fn ($type) => (float) $done->whereIn('type', (array) $type)->sum(fn ($b) => (float) $b->actual_cost + $b->extra_cost);
        $hotel = $cost('hotel');
        $cab = $cost('transport');
        $other = $cost(['activity', 'flight', 'visa', 'service']);
        $billed = $t->package_amount + $extra;
        $received = (float) $t->received - (float) $t->refunded;
        $revenue = $billed - $t->tax_amount;
        $spent = $hotel + $cab + $other + $t->commission + (float) $t->expense_total;
        $actual = round($revenue - $spent, 2);
        $outstanding = round($billed - $received, 2);

        // Oldest instalment not yet covered by what has been received.
        $cover = $received;
        $due = null;
        foreach ($t->instalments->sortBy('due_date') as $i) {
            $cover -= $i->amount;
            if ($cover < -0.01) {
                $due = $i->due_date?->toDateString();
                break;
            }
        }

        return [
            'id' => $t->id, 'code' => $t->code, 'customer' => $t->customer->name, 'phone' => $t->customer->phone, 'brand' => $t->brand?->name, 'brand_id' => $t->brand_id,
            'agent' => $t->agent?->agency_name, 'user' => $t->user?->name, 'user_id' => $t->user_id, 'segment' => $t->segment, 'destination' => $t->destination,
            'stage' => $t->stage, 'start_date' => $t->start_date?->toDateString(), 'converted_at' => $t->converted_at->toDateString(),
            'billed' => $billed, 'tax' => $t->tax_amount, 'revenue' => $revenue, 'received' => $received, 'in_verification' => (float) $t->in_verification,
            'outstanding' => $outstanding, 'due_date' => $outstanding > 0 ? $due : null,
            'state' => match (true) {
                $outstanding <= 0 => 'paid', $t->in_verification > 0 => 'verification', $received > 0 => 'partial', $due && $due > today()->toDateString() => 'upcoming', default => 'unpaid'
            },
            'hotel_cost' => $hotel, 'transport_cost' => $cab, 'other_cost' => $other, 'commission' => $t->commission, 'commission_paid' => $t->commission_paid,
            'expenses' => (float) $t->expense_total, 'spent' => $spent, 'estimated_profit' => round($revenue - $t->estimated_cost - $t->commission, 2),
            'actual_profit' => $actual, 'margin' => $revenue > 0 ? round($actual / $revenue * 100, 2) : 0,
            'costs_final' => $live->count() > 0 && $live->every(fn ($b) => $b->actual_cost !== null) || $t->stage === 'cancelled',
        ];
    }

    public function supplierBalances(?string $type = null): Collection
    {
        $rows = Payable::with('supplier')->when($type, fn ($q) => $q->whereHas('supplier', fn ($s) => $s->where('type', $type)))->get()->groupBy('supplier_id');
        $suppliers = Supplier::when($type, fn ($q) => $q->where('type', $type))->withCount('bookings')->orderBy('name')->get();

        return $suppliers->map(function ($s) use ($rows) {
            $p = $rows[$s->id] ?? collect();
            $open = $p->filter(fn ($x) => $x->balance > 0);
            $overdue = $open->filter(fn ($x) => $x->due_date && $x->due_date->isPast() && ! $x->due_date->isToday());

            return [
                'id' => $s->id, 'name' => $s->name, 'type' => $s->type, 'phone' => $s->phone, 'settlement_days' => $s->settlement_days, 'bookings' => $p->count(),
                'total' => round($p->sum('amount'), 2), 'paid' => round($p->sum('paid'), 2), 'in_verification' => round($p->sum('in_verification'), 2),
                'outstanding' => round($p->sum('balance'), 2), 'overdue' => round($overdue->sum('balance'), 2), 'overdue_count' => $overdue->count(),
                'next_due' => $open->min(fn ($x) => $x->due_date?->toDateString()),
            ];
        });
    }

    public static function month(?string $m): ?array
    {
        if (! $m || ! preg_match('/^\d{4}-\d{2}$/', $m)) {
            return null;
        }
        $c = Carbon::parse("$m-01");

        return [$c->copy()->startOfMonth(), $c->copy()->endOfMonth()];
    }
}
