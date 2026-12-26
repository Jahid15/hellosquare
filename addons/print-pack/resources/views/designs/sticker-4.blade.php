{{-- Sticker 4 · 3 × 4 in: parcel-ID band with barcode, striped product table, boxed order note. --}}
<div class="col" style="flex:1;font-size:9px">
    <div class="inv row between center" style="padding:1.5mm 2.5mm"><b style="font-size:11px" class="clip">{{ $shop['name'] }}</b><b class="mono" style="font-size:11px">{{ $o->parcelId() }}</b></div>
    <div class="col" style="padding:2mm 2.5mm;gap:1.5mm;flex:1">
        <div>{{ $k->bc($o->parcelId()) }}</div>
        <div class="row" style="gap:2mm"><div class="col grow" style="gap:.2mm"><b style="font-size:11.5px">{{ $o->name }}</b><b style="font-size:11.5px">{{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div><div class="col r" style="gap:.2mm"><span class="k">{{ $o->isCod() ? 'COD' : 'Paid' }}</span><b style="font-size:14px">{{ $k->money($o->due) }}</b><span class="tiny">{{ $o->number }}</span></div></div>
        @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => true, 'siCls' => 'stripe'])
        @include('print.parts.continued')
        <div style="flex:1"></div>
        <div class="frame" style="padding:1.2mm 1.5mm;min-height:9mm"><b>Order note:</b> {{ $o->note ?? '—' }}</div>
    </div>
</div>
