<!DOCTYPE html><html><head><meta charset="utf-8">@include('pdf.style')</head><body>
@php($inr = fn($n) => \App\Support\Settings::inr($n)) @php($img = fn($p) => \App\Support\PdfImage::src($p))
@php($lines = fn($s) => array_filter(array_map('trim', explode("\n", (string) $s))))
@if($q['brand'])<div class="foot">{{ collect([$q['brand']['name'], $q['brand']['phone'], $q['brand']['email']])->filter()->implode(' · ') }}<span style="float:right">{{ $q['code'] }} · Q{{ $q['version'] }}</span></div>@endif
<table class="head"><tr>
<td>@if($q['brand'] && $img($q['brand']['logo']))<img src="{{ $img($q['brand']['logo']) }}" style="height:66px">@elseif($q['brand'])<b style="font-size:16px">{{ $q['brand']['name'] }}</b>@endif</td>
<td class="r muted">Quotation {{ $q['code'] }} · Q{{ $q['version'] }}<br>Prepared for <b style="color:#1f2430">{{ $q['guest'] }}</b></td></tr></table>
@if($q['options']['photos'] && $img($q['photo']))<div style="height:190px;overflow:hidden;margin-bottom:14px"><img src="{{ $img($q['photo']) }}" style="width:100%;margin-top:-110px"></div>@else<div class="rule"></div>@endif
<table><tr><td><h1>{{ $q['destination'] }}@if($q['tagline']) — {{ $q['tagline'] }}@endif</h1>
<span class="muted">{{ $q['nights'] }} Nights / {{ $q['nights'] + 1 }} Days · {{ $q['cities'] }}<br>{{ $q['adults'] }} Adults @if($q['children']) + {{ $q['children'] }} Children @endif @if($q['start_date']) · Starts {{ \Illuminate\Support\Carbon::parse($q['start_date'])->format('d M Y') }}@endif</span></td>
@if($q['price'])<td style="width:190px"><div class="price r">Package price @if($q['gst']) (incl. GST) @endif<br><b>{{ $inr($q['price']) }}</b>@if($q['per_person'])<br>{{ $inr($q['per_person']) }} per person approx.@endif</div></td>@endif</tr></table>
@if($q['days'])<h2>Day-wise itinerary</h2>
@foreach($q['days'] as $i => $d)<table style="margin-bottom:9px;page-break-inside:avoid"><tr>
@if($q['options']['photos'] && $img($d['photo'] ?? null))<td style="width:132px"><img src="{{ $img($d['photo']) }}" style="width:120px"></td>@endif
<td style="border-bottom:1px solid #e6e8ec;padding-bottom:8px"><h3>Day {{ $i + 1 }} — {{ $d['title'] ?? '' }}</h3>{{ $d['description'] ?? '' }}<br><span class="small muted">{{ collect([$d['transfer'] ?? '', $d['activity'] ?? '', !empty($d['city']) ? 'Stay: '.$d['city'] : '', !empty($d['meals']) ? 'Meals: '.$d['meals'] : ''])->filter()->implode('  ·  ') }}</span></td></tr></table>@endforeach @endif
@if(count($q['hotels']))<h2>Hotels</h2><table class="list"><tr><th>City</th><th>Hotel</th><th>Nights</th><th>Rooms</th><th>Room and meal</th></tr>
@foreach($q['hotels'] as $h)<tr><td>{{ $h['city'] ?? '' }}</td><td>{{ ($h['hotel'] ?? '') ?: 'To be confirmed' }} @if(!empty($h['star'])) · {{ $h['star'] }}★@endif</td><td>{{ $h['nights'] ?? 1 }}</td><td>{{ $h['rooms'] ?? 1 }}</td><td>{{ $h['room'] ?? '' }} · {{ $h['meal'] ?? '' }}</td></tr>@endforeach</table>@endif
@if(count($q['activities']) || count($q['others']))<h2>Activities and services</h2>{{ collect($q['activities'])->map(fn($a) => ($a['name'] ?? '').(($a['qty'] ?? 1) > 1 ? ' × '.$a['qty'] : ''))->merge($q['others'])->filter()->implode(' · ') }}@endif
@if($q['remarks'])<h2>Please note</h2>{!! nl2br(e($q['remarks'])) !!}@endif
@if($q['inclusions'] || $q['exclusions'])<table style="margin-top:14px"><tr><td style="width:50%;padding-right:14px"><h2 style="margin-top:0;color:#15803D">Inclusions</h2>@foreach($lines($q['inclusions']) as $l)✓ {{ $l }}<br>@endforeach</td><td><h2 style="margin-top:0;color:#B91C1C">Exclusions</h2>@foreach($lines($q['exclusions']) as $l)✕ {{ $l }}<br>@endforeach</td></tr></table>@endif
@if($q['terms'])<h2>Terms and conditions</h2><div class="small">@foreach($lines($q['terms']) as $i => $l){{ $loop->iteration }}. {{ $l }}<br>@endforeach</div>@endif
@if($q['bank'])<h2>Bank details</h2>{!! nl2br(e($q['bank'])) !!}@endif
</body></html>
