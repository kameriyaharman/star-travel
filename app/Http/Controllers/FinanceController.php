<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Expense;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\VendorBill;
use App\Services\FinanceService;
use App\Services\LeadService;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinanceController extends Controller
{
    public function __construct(private FinanceService $fin) {}

    public function summary()
    {
        $trips = $this->fin->tripMoney();
        $sup = $this->fin->supplierBalances();
        $of = fn ($t) => round($sup->whereIn('type', (array) $t)->sum('outstanding'), 2);

        return [
            'receivable' => round($trips->where('outstanding', '>', 0)->sum('outstanding'), 2), 'received' => round($trips->sum('received'), 2),
            'refund_due' => round(-$trips->where('outstanding', '<', 0)->sum('outstanding'), 2),
            'hotel_payable' => $of('hotel'), 'cab_payable' => $of('cab'), 'other_payable' => $of(['activity', 'other']),
            'vendor_paid' => round($sup->sum('paid'), 2), 'pending_settlements' => $sup->where('outstanding', '>', 0)->count(), 'overdue' => round($sup->sum('overdue'), 2),
            'overdue_count' => $sup->sum('overdue_count'), 'commission' => round($trips->sum('commission'), 2), 'commission_due' => round($trips->sum('commission') - $trips->sum('commission_paid'), 2),
            'estimated_profit' => round($trips->sum('estimated_profit'), 2), 'actual_profit' => round($trips->where('costs_final', true)->sum('actual_profit'), 2),
            'to_verify' => Payment::where('status', 'pending')->count(), 'bills_to_review' => VendorBill::where('status', 'review')->count(),
            'top_suppliers' => $sup->where('outstanding', '>', 0)->sortByDesc('outstanding')->take(6)->values(),
            'top_customers' => $trips->where('outstanding', '>', 0)->sortByDesc('outstanding')->take(6)->values(),
        ];
    }

    public function receivables()
    {
        return $this->fin->tripMoney();
    }

    private function paymentRules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01|max:999999999', 'paid_at' => 'required|date', 'mode' => 'required|string|max:30', 'txn_ref' => 'nullable|string|max:100', 'upi_ref' => 'nullable|string|max:100',
            'bank_account' => 'nullable|string|max:190', 'remarks' => 'nullable|string|max:1000', 'proof' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192', 'bill' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
        ];
    }

    /** The same bank reference twice is almost always the same payment entered twice. */
    private function refUnused(?string $ref): void
    {
        $old = $ref ? Payment::where('txn_ref', $ref)->where('status', '!=', 'rejected')->first() : null;
        abort_if($old, 422, 'Transaction '.$ref.' is already recorded on '.$old?->paid_at->format('d M Y').' for '.Settings::inr($old?->amount).'.');
    }

    /** Customer payments: sales may record, only finance may verify. */
    public function receive(Request $r, Trip $trip)
    {
        $this->guardTrip($trip);
        abort_unless($trip->converted_at, 422, 'Confirm the trip before recording a payment.');
        $d = $r->validate($this->paymentRules() + ['direction' => 'nullable|in:in,refund']);
        $dir = $d['direction'] ?? 'in';
        abort_if($dir === 'refund' && ! $r->user()->allowed('finance'), 403);
        $this->refUnused($d['txn_ref'] ?? null);

        return DB::transaction(function () use ($r, $trip, $d, $dir) {
            Trip::whereKey($trip->id)->lockForUpdate()->first();
            $m = $this->fin->tripMoney(fn ($q) => $q->whereKey($trip->id))->first();
            if ($dir === 'refund') {
                $open = $trip->payments()->where(['direction' => 'refund', 'status' => 'pending'])->sum('amount');
                abort_if($d['amount'] > -$m['outstanding'] - $open + 0.01, 422, 'The refund is more than the '.Settings::inr(max(0, -$m['outstanding'] - $open)).' due to this customer.');
            }
            $p = Payment::create(collect($d)->except('proof', 'bill', 'direction')->all() + ['direction' => $dir, 'trip_id' => $trip->id, 'recorded_by' => $r->user()->id, 'proof' => $this->keep($r->file('proof'), 'customer-proofs')]);
            $trip->log('payment', ($dir === 'refund' ? 'Refund' : 'Payment').' of '.Settings::inr($p->amount).' recorded, waiting for verification');
            app(LeadService::class)->alertModule('finance', 'Payment to verify', "{$trip->code} · ".Settings::inr($p->amount), '/finance/transactions?status=pending');

            return $p;
        });
    }

    public function verify(Request $r, Payment $payment)
    {
        $d = $r->validate(['status' => 'required|in:verified,rejected', 'txn_ref' => 'nullable|string|max:100', 'remarks' => 'nullable|string|max:500']);
        abort_unless($payment->status === 'pending', 422, 'This payment is already '.$payment->status.'.');
        if (! empty($d['txn_ref']) && $d['txn_ref'] !== $payment->txn_ref) {
            $this->refUnused($d['txn_ref']);
            $payment->txn_ref = $d['txn_ref'];
        }
        abort_if($d['status'] === 'verified' && $payment->mode !== 'Cash' && ! $payment->txn_ref, 422, 'Enter the transaction reference before verifying.');
        $payment->fill(['status' => $d['status'], 'verified_by' => $r->user()->id, 'verified_at' => now()]);
        ! empty($d['remarks']) && $payment->remarks = trim($payment->remarks."\n".$d['remarks']);
        $payment->save();
        $payment->trip?->log('payment', 'Payment of '.Settings::inr($payment->amount).' '.$d['status']);
        app(LeadService::class)->alert($payment->trip?->user_id, 'Customer payment '.$d['status'], $payment->trip?->code.' · '.Settings::inr($payment->amount), "/trips/{$payment->trip_id}?tab=payments");

        return $payment;
    }

    /** A screenshot can be added later from the phone. */
    public function addProof(Request $r, Payment $payment)
    {
        $r->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $payment->update(['proof' => $this->keep($r->file('proof'), $payment->direction === 'out' ? 'proofs' : 'customer-proofs')]);

        return ['proof' => $payment->proof];
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->trip, 404);
        $this->guardTrip($payment->trip);
        abort_unless($payment->status === 'verified', 422, 'The receipt is ready once the payment is verified.');
        $payment->load('trip.customer', 'trip.brand');

        return Pdf::loadView('pdf.receipt', ['p' => $payment, 'org' => Settings::get('org'), 'm' => $this->fin->tripMoney(fn ($q) => $q->whereKey($payment->trip_id))->first()])->download("Receipt-{$payment->id}.pdf");
    }

    public function invoice(Trip $trip)
    {
        $this->guardTrip($trip);
        abort_unless($trip->converted_at, 422, 'The invoice is ready once the trip is confirmed.');

        return Pdf::loadView('pdf.invoice', ['t' => $trip->load('customer', 'brand', 'agent', 'bookings'), 'org' => Settings::get('org'), 'm' => $this->fin->tripMoney(fn ($q) => $q->whereKey($trip->id))->first()])->download("Invoice-{$trip->code}.pdf");
    }

    public function instalments(Request $r, Trip $trip)
    {
        $d = $r->validate(['rows' => 'required|array|min:1|max:24', 'rows.*.label' => 'required|string|max:120', 'rows.*.amount' => 'required|numeric|min:1', 'rows.*.due_date' => 'required|date']);
        $billed = $this->fin->tripMoney(fn ($q) => $q->whereKey($trip->id))->first()['billed'] ?? 0;
        abort_if(abs(collect($d['rows'])->sum('amount') - $billed) > 1, 422, 'Instalments must add up to '.Settings::inr($billed).'.');
        DB::transaction(function () use ($trip, $d) {
            $trip->instalments()->delete();
            $trip->instalments()->createMany($d['rows']);
        });

        return ['ok' => true];
    }

    // ---- suppliers ----

    public function suppliers(Request $r)
    {
        return $this->fin->supplierBalances($r->type);
    }

    public function ledger(Request $r, Supplier $supplier)
    {
        $range = FinanceService::month($r->month);
        $items = Payable::where('supplier_id', $supplier->id)->with('trip:id,code,customer_id', 'trip.customer:id,name', 'booking', 'allocations.payment:id,paid_at,txn_ref,proof,status,mode')
            ->when($range, fn ($q) => $q->whereBetween('service_date', $range))->orderByDesc('service_date')->orderByDesc('id')->get();

        return [
            'supplier' => $supplier, 'summary' => $this->fin->supplierBalances()->firstWhere('id', $supplier->id), 'items' => $items,
            // Dues from before the selected month carry forward automatically.
            'carried' => $range ? round(Payable::where('supplier_id', $supplier->id)->where('service_date', '<', $range[0])->get()->sum('balance'), 2) : 0,
            'payments' => $supplier->payments()->with('recorder:id,name', 'verifier:id,name', 'allocations')->latest('paid_at')->limit(200)->get(),
            'bills' => VendorBill::where('supplier_id', $supplier->id)->with('trip:id,code')->latest('id')->limit(100)->get(),
        ];
    }

    public function statement(Request $r, Supplier $supplier)
    {
        return Pdf::loadView('pdf.statement', $this->ledger($r, $supplier) + ['org' => Settings::get('org'), 'month' => $r->month])->download('Statement-'.\Illuminate\Support\Str::slug($supplier->name).'.pdf');
    }

    public function settle(Request $r, Supplier $supplier)
    {
        $d = $r->validate($this->paymentRules() + ['allocations' => 'required|json']);
        $alloc = collect(json_decode($d['allocations'], true))->mapWithKeys(fn ($v, $k) => [(int) $k => (float) $v])->all();
        abort_unless($alloc, 422, 'Select at least one booking.');
        $this->refUnused($d['txn_ref'] ?? null);

        return $this->fin->settle($supplier, collect($d)->except('proof', 'bill', 'allocations')->all() + ['proof' => $this->keep($r->file('proof'), 'proofs'), 'bill' => $this->keep($r->file('bill'), 'bills')], $alloc);
    }

    public function dispute(Request $r, Payable $payable)
    {
        $payable->newQueryWithoutScopes()->whereKey($payable->id)->update($r->validate(['disputed' => 'required|boolean']));

        return ['ok' => true];
    }

    public function opening(Request $r)
    {
        $d = $r->validate(['rows' => 'required|array|min:1|max:1000', 'rows.*.supplier' => 'required|string|max:120', 'rows.*.type' => 'nullable|in:hotel,cab,activity,other', 'rows.*.amount' => 'required|numeric|min:1', 'rows.*.date' => 'nullable|date', 'rows.*.description' => 'nullable|string|max:190', 'rows.*.invoice_no' => 'nullable|string|max:80']);
        DB::transaction(function () use ($d) {
            foreach ($d['rows'] as $x) {
                $s = Supplier::where('name', $x['supplier'])->first() ?? Supplier::create(['name' => $x['supplier'], 'type' => $x['type'] ?? 'other']);
                $on = \Illuminate\Support\Carbon::parse($x['date'] ?? today());
                Payable::create(['supplier_id' => $s->id, 'description' => ($x['description'] ?? '') ?: 'Opening balance', 'amount' => $x['amount'], 'service_date' => $on, 'due_date' => $on->copy()->addDays($s->settlement_days), 'invoice_no' => $x['invoice_no'] ?? null, 'opening' => true]);
            }
        });

        return ['created' => count($d['rows'])];
    }

    // ---- bills ----

    private function billData(Request $r): array
    {
        $d = $r->validate(['supplier_id' => 'required|exists:suppliers,id', 'payable_id' => 'nullable|exists:payables,id', 'invoice_no' => 'nullable|string|max:80', 'booking_ref' => 'nullable|string|max:80', 'customer_name' => 'nullable|string|max:120',
            'service_from' => 'nullable|date', 'service_to' => 'nullable|date', 'amount' => 'required|numeric|min:1', 'file' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        if (! empty($d['payable_id'])) {
            $p = Payable::with('trip.customer')->find($d['payable_id']);
            abort_unless($p->supplier_id == $d['supplier_id'], 422, 'That booking belongs to another supplier.');
            $d['trip_id'] = $p->trip_id;
            $d['customer_name'] ??= $p->trip?->customer?->name;
        }

        return $d;
    }

    public function checkBill(Request $r)
    {
        return $this->fin->findDuplicateBills($this->billData($r));
    }

    public function saveBill(Request $r)
    {
        $d = $this->billData($r);
        $hits = $this->fin->findDuplicateBills($d);
        $bill = VendorBill::create(collect($d)->except('file')->all() + ['file' => $this->keep($r->file('file'), 'bills'), 'user_id' => $r->user()->id, 'matches' => $hits->all(), 'status' => $hits->isEmpty() ? 'accepted' : 'review']);
        if ($hits->isEmpty() && $bill->payable_id && $bill->invoice_no) {
            Payable::withoutGlobalScopes()->whereKey($bill->payable_id)->whereNull('invoice_no')->update(['invoice_no' => $bill->invoice_no]);
        }

        return ['bill' => $bill, 'matches' => $hits];
    }

    public function bills()
    {
        return VendorBill::with('supplier:id,name', 'trip:id,code', 'user:id,name')->orderByRaw("status = 'review' desc")->latest('id')->limit(300)->get();
    }

    public function reviewBill(Request $r, VendorBill $bill)
    {
        abort_unless($bill->status === 'review', 422, 'This bill has already been reviewed.');
        $bill->update($r->validate(['status' => 'required|in:accepted,rejected']));

        return $bill;
    }

    // ---- transactions, expenses, commission ----

    public function transactions(Request $r)
    {
        $like = $this->search($r->q);
        $q = Payment::with('trip:id,code,customer_id', 'trip.customer:id,name', 'supplier:id,name,type', 'recorder:id,name', 'verifier:id,name', 'allocations.payable:id,trip_id,description', 'allocations.payable.trip:id,code,customer_id', 'allocations.payable.trip.customer:id,name')
            ->when($r->filled('direction'), fn ($q) => $q->where('direction', $r->direction))->when($r->filled('status'), fn ($q) => $q->where('status', $r->status))
            ->when($r->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $r->supplier_id))
            ->when($r->filled('from'), fn ($q) => $q->where('paid_at', '>=', $r->from))->when($r->filled('to'), fn ($q) => $q->where('paid_at', '<=', $r->to.' 23:59:59'))
            ->when(FinanceService::month($r->month), fn ($q, $m) => $q->whereBetween('paid_at', $m))
            ->when($like, function ($q) use ($like, $r) {
                $trip = fn ($t) => $t->where('code', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like));
                $q->where(fn ($w) => $w->where('txn_ref', 'like', $like)->orWhere('upi_ref', 'like', $like)->when(is_numeric(str_replace(',', '', $r->q)), fn ($x) => $x->orWhere('amount', str_replace(',', '', $r->q)))
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))->orWhereHas('trip', $trip)
                    ->orWhereHas('allocations.payable', fn ($p) => $p->where(fn ($pw) => $pw->where('invoice_no', 'like', $like)->orWhereHas('trip', $trip)->orWhereHas('booking', fn ($b) => $b->where('confirmation_no', 'like', $like)))));
            });
        $totals = (clone $q)->where('status', 'verified')->selectRaw('direction, sum(amount) s')->groupBy('direction')->pluck('s', 'direction');

        return ['totals' => $totals, 'page' => $q->latest('paid_at')->latest('id')->paginate(min(200, (int) ($r->per_page ?: 10)))];
    }

    public function expenses(Request $r)
    {
        return Expense::with('trip:id,code', 'user:id,name')->when(FinanceService::month($r->month), fn ($q, $m) => $q->whereBetween('spent_on', $m))->latest('spent_on')->latest('id')->limit(500)->get();
    }

    public function saveExpense(Request $r)
    {
        $d = $r->validate(['trip_id' => 'nullable|exists:trips,id', 'category' => 'required|string|max:60', 'amount' => 'required|numeric|min:1', 'spent_on' => 'required|date', 'remarks' => 'nullable|string|max:190', 'proof' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $e = Expense::create(['proof' => $this->keep($r->file('proof'), 'proofs'), 'user_id' => $r->user()->id] + collect($d)->except('proof')->all());
        $e->trip?->log('payment', "Expense added: {$e->category} ".Settings::inr($e->amount));

        return $e;
    }

    public function deleteExpense(Expense $expense)
    {
        $expense->trip?->log('payment', "Expense removed: {$expense->category} ".Settings::inr($expense->amount));
        $expense->delete();

        return ['ok' => true];
    }

    public function payCommission(Request $r, Trip $trip)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:1']);
        abort_if($d['amount'] > $trip->commission - $trip->commission_paid + 0.01, 422, 'Only '.Settings::inr($trip->commission - $trip->commission_paid).' commission is due.');
        $trip->update(['commission_paid' => $trip->commission_paid + $d['amount']]);
        $trip->log('payment', 'Commission paid: '.Settings::inr($d['amount']));

        return ['ok' => true];
    }
}
