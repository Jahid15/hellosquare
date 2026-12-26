{{-- Sticker 1 · 2 × 3 in: shop banner, parcel ID, customer, COD badge, SKUs, note, order barcode. --}}
<div class="col" style="flex:1">
    <div class="inv c b clip" style="padding:1.2mm 2mm;font-size:11px">{{ $shop['name'] }}</div>
    <div class="col" style="padding:1.5mm 2mm;gap:1mm;flex:1">
        <div class="row between center"><span><span class="k">ID</span> <b class="mono" style="font-size:10px">{{ $o->parcelId() }}</b></span><span class="tiny">{{ $k->date($o->date) }}</span></div>
        <div class="col" style="gap:.2mm"><b style="font-size:11px" class="clip">{{ $o->name }}</b><b style="font-size:12px">{{ $o->phone }}</b><span class="clamp3">{{ $o->fullAddress() }}</span></div>
        <div class="row between center" style="border-top:1px solid #000;border-bottom:1px solid #000;padding:1mm 0"><span class="b">{{ $o->isCod() ? 'COD' : 'PAID' }}</span><span class="cod" style="font-size:12px">{{ $k->money($o->due) }}</span></div>
        <div class="clamp3"><b>Items:</b> {{ collect($o->items)->map(fn ($i) => ($i['sku'] ?? $i['name']).' ×'.$i['qty'])->implode(', ') }}</div>
        @if ($o->note)<div class="clamp2"><b>Note:</b> {{ $o->note }}</div>@endif
        <div style="flex:1"></div>
        <div>{{ $k->bc($o->number) }}<div class="c mono tiny">{{ $o->number }}</div></div>
    </div>
</div>
