{{-- Shared by Invoice 8 and 9 (200 × 180 mm): logo and contact, barcode, INVOICE chip, three columns, SKU under each item,
     a second barcode beside the totals. Params: $lcBig (true = large logo first, order note and footer line). --}}
<div class="col" style="padding:8mm 9mm 7mm;gap:4mm;font-size:10.5px;flex:1">
    @if (! empty($lcBig))
        <div class="row between center"><div class="row center" style="gap:3mm">@include('print.parts.brand', ['brSize' => 18])<div class="col"><b style="font-size:18px">{{ $shop['name'] }}</b>@if ($shop['tagline'])<span class="mute">{{ $shop['tagline'] }}</span>@endif</div></div><span class="chip" style="font-size:13px">INVOICE</span></div>
        <div class="row between center" style="gap:6mm"><div class="mute">@include('print.parts.shop-lines', ['slSep' => true])</div><div style="width:58mm">{{ $k->bc($o->number) }}</div></div>
    @else
        <div class="row between center" style="gap:6mm">
            <div class="row center" style="gap:2.5mm;min-width:0">@include('print.parts.brand', ['brSize' => 11])<div class="col" style="min-width:0"><b style="font-size:13px">{{ $shop['name'] }}</b><span class="mute clip">{{ implode(' · ', array_filter([$shop['phone'], $shop['email']])) }}</span></div></div>
            <div style="width:55mm;flex:none">{{ $k->bc($o->number) }}</div>
            <span class="chip" style="font-size:12px">INVOICE</span>
        </div>
    @endif
    @if ($shop['header'])<p class="mute">{{ $shop['header'] }}</p>@endif
    <div class="row" style="gap:5mm;padding:3mm 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line)">
        <div class="col grow" style="gap:.4mm"><span class="k">Billing to</span><b style="font-size:12px">{{ $o->name }}</b><b>{{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
        <div class="col" style="gap:.4mm;width:48mm"><span><span class="mute">Invoice no</span> <b>{{ $o->number }}</b></span><span><span class="mute">Date</span> {{ $k->date($o->date) }}</span><span><span class="mute">Total items</span> {{ $o->pcs() }}</span></div>
        <div class="col" style="gap:.4mm;width:48mm"><span><span class="mute">Delivery</span> {{ $o->courier ?? 'Not booked yet' }}</span><span><span class="mute">Tracking</span> <span class="mono">{{ $o->consignment ?? '—' }}</span></span><span><span class="mute">Payment</span> {{ $o->method }}</span></div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'name', 'skuUnder', 'unit', 'qty', 'total'], 'itCls' => 'light', 'itFrom' => $from])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)
        <div class="row between end" style="gap:8mm">
            <div class="col grow" style="gap:2mm">
                @if (! empty($lcBig) && $o->note)<div class="box"><span class="k">Order note</span><p class="clamp2">{{ $o->note }}</p></div>@endif
                <div style="width:60mm">{{ $k->bc($o->consignment ?: $o->number) }}<span class="mono tiny">{{ $o->consignment ?: $o->number }}</span></div>
            </div>
            <div style="width:66mm">@include('print.parts.totals')</div>
        </div>
    @endif
    <div class="row between end hr" style="padding-top:2mm">@include('print.parts.foot', ['ftCls' => ! empty($lcBig) ? 'sb' : 'mute'])<span class="page-no nw">{{ $pg }} / {{ $pages }}</span></div>
</div>
