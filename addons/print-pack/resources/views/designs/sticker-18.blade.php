{{-- Sticker 18 · 3 × 4 in: heavy black frame, parcel-ID band, ruled product and quantity table, unit count. --}}
<div class="col" style="margin:1.5mm;border:2.5px solid #000;flex:1;font-size:9px">
    <div class="inv row between center" style="padding:1.5mm 2mm"><span class="b">PARCEL</span><b class="mono" style="font-size:13px">{{ $o->parcelId() }}</b></div>
    <div class="col" style="padding:2mm;gap:1.5mm;flex:1">
        <div class="row between"><b class="clip">{{ $shop['name'] }}</b><span>{{ $o->courier ?? '' }}</span></div>
        <div class="col" style="gap:.2mm;border-bottom:1.5px solid #000;padding-bottom:1.2mm"><b style="font-size:12px">{{ $o->name }}</b><b style="font-size:12px">{{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
        @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => false, 'siCls' => 'grid'])
        @include('print.parts.continued')
        <div style="flex:1"></div>
        <div class="row between center"><b style="font-size:11px">{{ $o->pcs() }} unit(s)</b><b style="font-size:13px">{{ $o->isCod() ? 'COD '.$k->money($o->due) : 'PAID' }}</b></div>
        {{ $k->bc($o->parcelId()) }}
    </div>
</div>
