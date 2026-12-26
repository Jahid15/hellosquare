{{-- Invoice 11 · A4: three-part head (bill to, centred logo and shop, big invoice number with barcode), product photos, note boxes. --}}
<div class="col" style="padding:12mm 14mm 10mm;gap:6mm;font-size:11.5px;flex:1">
    <div class="row" style="gap:6mm;align-items:flex-start;border-bottom:2px solid var(--pa);padding-bottom:5mm">
        <div class="col grow" style="gap:.6mm"><span class="k pa">Bill to</span><b style="font-size:13px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
        <div class="col center c grow" style="gap:1mm">@include('print.parts.brand', ['brSize' => 15])<b style="font-size:15px">{{ $shop['name'] }}</b><div class="mute">@include('print.parts.shop-lines')</div></div>
        <div class="col r grow" style="gap:1mm;align-items:flex-end"><b style="font-size:22px">Invoice</b><b class="pa" style="font-size:14px">{{ $o->number }}</b><span class="mute">{{ $k->date($o->date) }} · {{ $o->method }}</span><div style="width:52mm">{{ $k->bc($o->number) }}</div></div>
    </div>
    @if ($shop['header'])<p>{{ $shop['header'] }}</p>@endif
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'img', 'name', 'unit', 'qty', 'total'], 'itCls' => 'brand stripe', 'itFrom' => $from, 'itLabels' => ['sl' => 'SL', 'unit' => 'Unit price']])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:3mm"><div class="box"><span class="k">Shipping note</span><p>{{ $shop['shippingNote'] !== '' ? $shop['shippingNote'] : '—' }}</p></div><div class="box"><span class="k">Order note</span><p>{{ $o->note ?? '—' }}</p></div>@if ($o->courier)<p><span class="mute">Courier</span> <b>{{ $o->courier }}</b>{{ $o->consignment ? ' · '.$o->consignment : '' }}</p>@endif</div>
            <div style="width:72mm">@include('print.parts.totals')</div>
        </div>
    @endif
    <div style="flex:1"></div>
    <div class="row between end">@include('print.parts.foot')<span class="page-no">Page {{ $pg }} of {{ $pages }}</span></div>
</div>
