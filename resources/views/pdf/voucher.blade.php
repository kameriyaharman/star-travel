<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf.style')</head><body>
@php($t = $b->trip) @php($x = $b->details ?? [])
@include('pdf.head', ['brandName' => $t->brand?->name ?? $org['name'], 'brandLogo' => $t->brand?->logo ?: '/img/logo.png', 'title' => $b->type === 'hotel' ? 'Hotel voucher' : ($b->type === 'transport' ? 'Transport voucher' : 'Service voucher'), 'meta' => e($b->voucher_no).'<br>Trip '.e($t->code)])
<table class="list">
@foreach(array_filter([
 'Guest' => trim($t->customer->salutation.' '.$t->customer->name).' · '.$t->customer->phone, 'Travellers' => "{$t->adults} adults".($t->children ? " + {$t->children} children" : ''), 'Service' => $b->title.($b->city ? " · {$b->city}" : ''),
 'Provided by' => collect([$b->supplier?->name, $b->supplier?->phone])->filter()->implode(' · '), 'Confirmation number' => $b->confirmation_no,
 ($b->type === 'hotel' ? 'Check-in' : 'From') => $b->start_date?->format('D, d M Y'), ($b->type === 'hotel' ? 'Check-out' : 'To') => $b->end_date?->format('D, d M Y'),
 'Rooms' => $b->type === 'hotel' ? "{$b->qty} × ".($b->room ?: 'Room').($b->meal ? " · {$b->meal} meal plan" : '')." · {$b->nights} nights" : null,
 'Vehicle' => $b->type === 'transport' ? "{$b->qty} × {$b->title}".(!empty($x['vehicle_no']) ? " · {$x['vehicle_no']}" : '') : null, 'Driver' => collect([$x['driver_name'] ?? '', $x['driver_phone'] ?? ''])->filter()->implode(' · '),
 'Pickup' => collect([$x['pickup'] ?? '', $x['pickup_time'] ?? ''])->filter()->implode(' · '), 'Drop' => collect([$x['drop'] ?? '', $x['drop_time'] ?? ''])->filter()->implode(' · '), 'Route' => $x['route'] ?? null,
 'Flight / PNR' => collect([$x['airline'] ?? '', $x['flight_no'] ?? '', $x['pnr'] ?? ''])->filter()->implode(' · '), 'Special request' => $x['special'] ?? null]) as $k => $v)
<tr><td style="width:150px" class="muted">{{ $k }}</td><td><b>{{ $v }}</b></td></tr>@endforeach</table>
<p class="muted">Please show this voucher on arrival with a valid photo ID. For help during the trip call {{ $t->brand?->phone ?: $org['phone'] ?: 'our office' }}.</p></body></html>
