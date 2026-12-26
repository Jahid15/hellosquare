{{-- Shared by Invoice 3 and 6 (200 × 148 mm): sender panel beside the barcode, big phone, simple table, totals bottom right.
     Params: $hsNote (true = shipping note across the foot). --}}
<div class="col" style="padding:7mm 8mm 6mm;gap:3.5mm;font-size:10px;flex:1">
    <div class="row" style="gap:5mm;align-items:stretch">
        <div class="box col" style="gap:.4mm;width:62mm"><span class="k">Sent from</span><b style="font-size:12px">{{ $shop['name'] }}</b><div class="mute">@include('print.parts.shop-lines')</div></div>
        <div class="col grow" style="justify-content:center;gap:1mm">{{ $k->bc($o->number) }}<span class="c mono sb">{{ $o->number }}</span></div>
    </div>
    <div class="row between end" style="gap:5mm">
        <div class="col" style="gap:.4mm;min-width:0"><span class="k">Deliver to</span><b style="font-size:12px">{{ $o->name }}</b><b style="font-size:17px;letter-spacing:.02em">{{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
        <div class="col r" style="gap:.4mm;flex:none"><span class="b up" style="font-size:12px">Invoice # {{ $o->number }}</span><span class="mute">{{ $k->date($o->date) }} · {{ $o->method }}</span>@if ($o->courier)<span>{{ $o->courier }}{{ $o->consignment ? ' · '.$o->consignment : '' }}</span>@endif</div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'name', 'unit', 'qty', 'total'], 'itCls' => '', 'itFrom' => $from])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)
        <div class="row between end" style="gap:8mm">
            <div class="col grow" style="gap:1mm">@if ($o->note)<p class="clamp2"><b>Note:</b> {{ $o->note }}</p>@endif @include('print.parts.foot')</div>
            <div style="width:64mm">@include('print.parts.totals')</div>
        </div>
    @else
        @include('print.parts.foot')
    @endif
    @if (! empty($hsNote) && $shop['shippingNote'])
        <p class="soft" style="margin:0 -8mm -6mm;padding:2.5mm 8mm;border-top:1px solid var(--line)"><b>Shipping note:</b> {{ $shop['shippingNote'] }}</p>
    @endif
</div>
