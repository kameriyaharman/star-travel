<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf.style')</head><body>@php($inr = fn($n) => \App\Support\Settings::inr($n))
@include('pdf.head', ['brandName' => $t->brand?->name ?? $org['name'], 'title' => 'Invoice', 'meta' => e($t->code).'<br>'.$t->converted_at->format('d M Y')])
<table><tr><td><span class="muted">Billed to</span><br><b>{{ $t->agent?->agency_name ?? $t->customer->name }}</b><br>{{ $t->agent?->address ?? $t->customer->address }} @if($t->agent?->gstin)<br>GSTIN {{ $t->agent->gstin }}@endif</td>
<td><span class="muted">Trip</span><br><b>{{ $t->destination }} · {{ $t->nights }}N/{{ $t->nights + 1 }}D</b><br>{{ $t->start_date?->format('d M Y') }} · {{ $t->adults }} adults @if($t->children)+ {{ $t->children }} children @endif</td></tr></table><br>
<table class="list"><tr><th>Particulars</th><th class="r">Amount</th></tr><tr><td>Tour package, {{ $t->destination }}</td><td class="r">{{ $inr($t->package_amount - $t->tax_amount) }}</td></tr>
@foreach($t->bookings->where('customer_charge', '>', 0)->where('status', '!=', 'cancelled') as $b)<tr><td>{{ $b->title }}</td><td class="r">{{ $inr($b->customer_charge) }}</td></tr>@endforeach
@if($t->tax_amount > 0)<tr><td>GST</td><td class="r">{{ $inr($t->tax_amount) }}</td></tr>@endif
<tr class="sum"><td>Total</td><td class="r">{{ $inr($m['billed']) }}</td></tr><tr><td>Received</td><td class="r">{{ $inr($m['received']) }}</td></tr><tr class="sum"><td>Balance due</td><td class="r">{{ $inr($m['outstanding']) }}</td></tr></table>
@if($org['bank'])<h2>Bank details</h2>{!! nl2br(e($org['bank'])) !!}@endif</body></html>
