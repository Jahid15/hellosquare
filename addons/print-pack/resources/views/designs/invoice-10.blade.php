{{-- Invoice 10 · A4: bordered bill-to card with delivery and tracking, barcode, product photos, note boxes, page count. --}}
<div class="col" style="padding:12mm 14mm 10mm;gap:5mm;font-size:11.5px;flex:1">
    <div class="row between center"><div class="row center" style="gap:3mm">@include('print.parts.brand', ['brSize' => 13])<div class="col"><b style="font-size:17px" class="pa">{{ $shop['name'] }}</b><span class="mute">@include('print.parts.shop-lines', ['slSep' => true])</span></div></div><b class="up pa" style="font-size:22px;letter-spacing:.1em">Invoice</b></div>
    @if ($shop['header'])<p class="pa-soft" style="padding:2mm 3mm;border-radius:1.5mm">{{ $shop['header'] }}</p>@endif
    <div class="row" style="gap:6mm;align-items:stretch">
        <div class="col grow" style="gap:.6mm;border:1.5px solid var(--pa);border-radius:2.5mm;padding:3.5mm 4mm"><span class="k pa">Bill to</span><b style="font-size:13px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span><span style="margin-top:1mm"><span class="mute">Delivery</span> {{ $o->courier ?? 'Not booked yet' }} @if ($o->consignment)<span class="mute">· Tracking</span> <span class="mono">{{ $o->consignment }}</span>@endif</span></div>
        <div class="col" style="width:66mm;gap:1mm;justify-content:center"><span><span class="mute">Invoice</span> <b>{{ $o->number }}</b></span><span><span class="mute">Date</span> {{ $k->date($o->date) }}</span><span><span class="mute">Payment</span> {{ $o->method }}</span><div style="margin-top:1.5mm">{{ $k->bc($o->number) }}</div></div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'img', 'name', 'unit', 'qty', 'total'], 'itCls' => 'brand', 'itFrom' => $from])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:3mm"><div class="box"><span class="k">Shipping note</span><p>{{ $shop['shippingNote'] !== '' ? $shop['shippingNote'] : '—' }}</p></div><div class="box"><span class="k">Order note</span><p>{{ $o->note ?? '—' }}</p></div></div>
            <div class="col" style="width:72mm;gap:3mm">@include('print.parts.totals', ['totDue' => 'Total amount'])</div>
        </div>
    @endif
    <div style="flex:1"></div>
    <div class="row between end">@include('print.parts.foot')<span class="page-no">Page {{ $pg }} of {{ $pages }}</span></div>
</div>
