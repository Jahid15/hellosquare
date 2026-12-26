{{-- Sticker 5 · 3 × 4 in, no barcode: oversized parcel ID, customer, products, boxed shipping note. --}}
<div class="col" style="padding:2.5mm;gap:1.6mm;flex:1;font-size:9px">
    <div class="row between center"><b class="clip" style="font-size:11px">{{ $shop['name'] }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="frame2 c" style="padding:1.5mm"><span class="k">Parcel ID</span><div class="huge mono" style="font-size:22px">{{ $o->parcelId() }}</div>@if ($o->courier)<span class="b">{{ $o->courier }}</span>@endif</div>
    <div class="col" style="gap:.2mm"><b style="font-size:12px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => false])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    <div class="row between center" style="border-top:1.5px solid #000;padding-top:1mm"><b>{{ $o->isCod() ? 'Collect (COD)' : 'Paid' }}</b><b style="font-size:15px">{{ $k->money($o->due) }}</b></div>
    <div class="frame" style="padding:1.2mm 1.5mm"><b>Shipping note:</b> {{ $shop['shippingNote'] !== '' ? $shop['shippingNote'] : ($o->note ?? '—') }}</div>
</div>
