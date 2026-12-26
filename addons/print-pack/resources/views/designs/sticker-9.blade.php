{{-- Sticker 9 · 50 × 75 mm: SKU-led product rows, totals beside, shipping note. --}}
<div class="col" style="padding:2mm;gap:1.1mm;flex:1;font-size:7.5px">
    <div class="row between center"><b class="clip" style="font-size:9px">{{ $shop['name'] }}</b><b class="mono">{{ $o->number }}</b></div>
    <div class="col" style="gap:.1mm"><b style="font-size:9.5px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => false, 'siSku' => true, 'siCls' => 'grid'])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)
        <div class="row" style="gap:1.5mm;align-items:stretch">
            <div class="tot grow" style="gap:.2mm"><div><span>Subtotal</span><span>{{ $k->money($o->subtotal) }}</span></div><div><span>Delivery</span><span>{{ $k->money($o->delivery) }}</span></div>@if ($o->discount)<div><span>Discount</span><span>−{{ $k->money($o->discount) }}</span></div>@endif</div>
            <div class="inv col center" style="justify-content:center;padding:.5mm 1.5mm"><span class="tiny">{{ $o->isCod() ? 'COD' : 'PAID' }}</span><b style="font-size:10px">{{ $k->money($o->due) }}</b></div>
        </div>
    @endif
    @if ($shop['shippingNote'])<div class="clamp2 frame" style="padding:.6mm 1mm"><b>Note:</b> {{ $shop['shippingNote'] }}</div>@endif
    {{ $k->bc($o->parcelId()) }}
</div>
