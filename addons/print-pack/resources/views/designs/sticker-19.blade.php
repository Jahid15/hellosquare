{{-- Sticker 19 · 45 × 35 mm: shop, customer phone, product names and the parcel barcode. --}}
<div class="col" style="padding:1.5mm;gap:.6mm;flex:1;font-size:6.8px">
    <div class="row between"><b class="clip" style="font-size:8px">{{ $shop['name'] }}</b><b>{{ $o->isCod() ? $k->money($o->due) : 'PAID' }}</b></div>
    <b style="font-size:9px">{{ $o->phone }}</b>
    <span class="clamp2">{{ collect($o->items)->map(fn ($i) => $i['name'].' ×'.$i['qty'])->implode(', ') }}</span>
    <div style="flex:1"></div>
    <div>{{ $k->bc($o->parcelId()) }}<div class="c mono" style="font-size:6px">{{ $o->parcelId() }}</div></div>
</div>
