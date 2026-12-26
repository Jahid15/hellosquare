{{-- Invoice 12 · A4: full invoice with a dashed cut line and a tear-off customer receipt below. --}}
<div class="col" style="padding:11mm 14mm 0;gap:4.5mm;font-size:11px;flex:1">
    <div class="row between" style="align-items:flex-start">
        <div class="row center" style="gap:3mm">@include('print.parts.brand', ['brSize' => 13])<div class="col"><b style="font-size:17px">{{ $shop['name'] }}</b>@if ($shop['tagline'])<span class="mute">{{ $shop['tagline'] }}</span>@endif</div></div>
        <div class="col r"><b class="up pa" style="font-size:20px;letter-spacing:.1em">Invoice</b><span class="sb">{{ $o->number }}</span><span class="mute">{{ $k->date($o->date) }}</span></div>
    </div>
    <div class="row" style="gap:8mm">
        <div class="col grow" style="gap:.5mm"><span class="k pa">Bill to</span><b style="font-size:12.5px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
        <div class="col" style="gap:.5mm;min-width:55mm"><span class="k pa">Payment</span><b>{{ $o->method }}</b>@if ($o->courier)<span>{{ $o->courier }}{{ $o->consignment ? ' · '.$o->consignment : '' }}</span>@endif</div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'img', 'name', 'unit', 'qty', 'total'], 'itCls' => 'brand', 'itFrom' => $from, 'itLabels' => ['sl' => 'SL', 'name' => 'Item', 'unit' => 'Unit price', 'total' => 'Amount']])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:2mm">@if ($o->note)<p><b>Order note:</b> {{ $o->note }}</p>@endif<div class="mute">@include('print.parts.shop-lines', ['slSep' => true])</div>@if ($shop['facebook'])<span class="mute">{{ $shop['facebook'] }}</span>@endif</div>
            <div class="col" style="width:70mm;gap:2mm">@include('print.parts.totals', ['totDue' => 'Total'])<div class="row between center pa-bg" style="padding:2.5mm 3.5mm;border-radius:1.5mm"><b>{{ $o->isCod() ? 'Due amount' : 'Paid in full' }}</b><b style="font-size:14px">{{ $k->money($o->due) }}</b></div></div>
        </div>
    @endif
    <div style="flex:1"></div>
    <div class="row between end">@include('print.parts.foot')<span class="page-no">Page {{ $pg }} of {{ $pages }}</span></div>
    @if ($last)
        <div class="row center" style="gap:2mm;margin:1mm -14mm 0;color:var(--mute);font-size:9px"><span style="flex:1;border-top:1.5px dashed var(--mute)"></span>✂ Cut here · Customer receipt<span style="flex:1;border-top:1.5px dashed var(--mute)"></span></div>
        <div class="row" style="gap:6mm;padding:3mm 0 9mm;align-items:center">
            <div class="col grow" style="gap:.5mm"><b>{{ $shop['name'] }}</b><span>Receipt for <b>{{ $o->number }}</b> · {{ $k->date($o->date) }}</span><span>{{ $o->name }} · {{ $o->phone }}</span><span class="mute">{{ $o->pcs() }} item(s) · {{ $o->method }}</span></div>
            <div class="col r" style="gap:.5mm"><span class="k">{{ $o->isCod() ? 'Due' : 'Paid' }}</span><b style="font-size:16px">{{ $k->money($o->due) }}</b></div>
            <div style="width:46mm">{{ $k->bc($o->number) }}</div>
        </div>
    @endif
</div>
