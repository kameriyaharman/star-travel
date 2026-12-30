@php($logo = \App\Support\PdfImage::src($brandLogo ?? '/img/logo.png'))
<table class="head"><tr>
<td style="width:110px">@if($logo)<img src="{{ $logo }}" style="height:62px">@endif</td>
<td><b style="font-size:14px">{{ $brandName }}</b><br><span class="muted">{{ $org['address'] ?? '' }}<br>{{ collect([$org['phone'] ?? '', $org['email'] ?? ''])->filter()->implode(' · ') }}@if(!empty($org['gstin']))<br>GSTIN {{ $org['gstin'] }}@endif</span></td>
<td class="r"><b style="font-size:16px;color:#7E140C">{{ $title }}</b><br><span class="muted">{!! $meta !!}</span></td>
</tr></table><div class="rule"></div>
