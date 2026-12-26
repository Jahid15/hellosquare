{{-- Sticker 20 · 75 × 100 mm: full-width name band, both barcodes, COD band, order note. --}}
<div class="col" style="flex:1;font-size:9px">
    <div class="inv col" style="padding:1.8mm 2.5mm;gap:.2mm"><b style="font-size:13px" class="clip">{{ $o->name }}</b><b style="font-size:12px">{{ $o->phone }}</b></div>
    <div class="col" style="padding:2mm 2.5mm;gap:1.4mm;flex:1">
        <span class="clamp2">{{ $o->fullAddress() }}</span>
        <div class="row" style="gap:2mm"><div class="grow"><div class="tiny b">Order {{ $o->number }}</div>{{ $k->bc($o->number) }}</div><div class="grow"><div class="tiny b">{{ $o->courier ?? 'Courier' }} {{ $o->consignment ?? '' }}</div>@if ($o->consignment){{ $k->bc($o->consignment) }}@else<div class="frame c" style="height:9mm;display:grid;place-items:center">Not booked yet</div>@endif</div></div>
        @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => true, 'siCls' => 'grid'])
        @include('print.parts.continued')
        <div style="flex:1"></div>
        @if ($last)<div class="row between center frame2" style="padding:1.2mm 2mm"><b>{{ $o->isCod() ? 'COLLECT (COD)' : 'PAID' }}</b><b style="font-size:15px">{{ $k->money($o->due) }}</b></div>@endif
        <div class="frame" style="padding:1mm 1.5mm"><b>Order note:</b> {{ $o->note ?? '—' }}</div>
        <div class="row between tiny"><b>{{ $shop['name'] }}</b><span>{{ $shop['phone'] }}</span></div>
    </div>
</div>
