{{-- Shared by Invoice 4 and 7 (A4): order and shipping notes over a contact card, against the totals.
     Params: $anBar (true = centred barcode with item count, courier and tracking, plus a thank-you line). --}}
<div class="col" style="padding:13mm 14mm 10mm;gap:6mm;font-size:11.5px;flex:1">
    <div class="row between" style="align-items:flex-start">
        <div class="row center" style="gap:3mm">@include('print.parts.brand', ['brSize' => 13])<div class="col"><b style="font-size:17px">{{ $shop['name'] }}</b>@if ($shop['tagline'])<span class="mute">{{ $shop['tagline'] }}</span>@endif</div></div>
        <div class="col r"><b style="font-size:22px;letter-spacing:.08em" class="up">Invoice</b><span>{{ $o->number }}</span><span class="mute">{{ $k->date($o->date) }}</span></div>
    </div>
    @if (! empty($anBar))
        <div class="col center" style="gap:1.5mm;margin:0 auto;width:80mm">{{ $k->bc($o->number) }}<span class="mono sb">{{ $o->number }}</span></div>
        <div class="row soft" style="padding:3mm 4mm;border-radius:2mm;gap:6mm"><div class="col grow"><span class="k">Total items</span><b>{{ $o->pcs() }}</b></div><div class="col grow"><span class="k">Delivery</span><b>{{ $o->courier ?? 'Not booked yet' }}</b></div><div class="col grow"><span class="k">Tracking ID</span><b class="mono">{{ $o->consignment ?? '—' }}</b></div><div class="col grow"><span class="k">Payment</span><b>{{ $o->method }}</b></div></div>
    @endif
    <div class="row" style="gap:10mm">
        <div class="col grow" style="gap:.6mm"><span class="k">Bill to</span><b style="font-size:13px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
        @if (empty($anBar))<div class="col" style="gap:.6mm;min-width:55mm"><span class="k">Payment</span><b>{{ $o->method }}</b>@if ($o->courier)<span>{{ $o->courier }}{{ $o->consignment ? ' · '.$o->consignment : '' }}</span>@endif</div>@endif
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'name', 'unit', 'qty', 'total'], 'itCls' => 'light', 'itFrom' => $from])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:3mm">
                <div class="box"><span class="k">Order note</span><p>{{ $o->note ?? '—' }}</p></div>
                <div class="box"><span class="k">Shipping note</span><p>{{ $shop['shippingNote'] !== '' ? $shop['shippingNote'] : '—' }}</p></div>
                <div class="soft col" style="padding:3mm 4mm;border-radius:2mm;gap:.5mm"><span class="k">Contact us</span><b>{{ $shop['shop'] }}</b>@include('print.parts.shop-lines', ['slSep' => true])</div>
            </div>
            <div style="width:72mm">@include('print.parts.totals')</div>
        </div>
        @if (! empty($anBar))<p class="c b pa" style="font-size:14px">Thank you for your purchase!</p>@endif
    @endif
    <div style="flex:1"></div>
    <div class="row between end">@include('print.parts.foot')<span class="page-no">Page {{ $pg }} of {{ $pages }}</span></div>
</div>
