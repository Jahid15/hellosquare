{{-- Invoice 15 · 7.8 × 2.6 in courier label: ruled bands, products on one line, COD amount, consignment and order barcodes. --}}
<div class="col frame2" style="margin:2mm;flex:1;font-size:8.5px;color:#000">
    <div class="row" style="gap:0;border-bottom:1.5px solid #000;flex:none">
        <div class="row center" style="gap:2mm;width:42%;padding:1.5mm 2mm;border-right:1.5px solid #000">@include('print.parts.brand', ['brSize' => 8])<div class="col" style="min-width:0"><b style="font-size:10px">{{ $shop['name'] }}</b><span class="clip">{{ $shop['phone'] }}</span><span class="clamp2">{{ $shop['address'] }}</span></div></div>
        <div class="col grow" style="padding:1.5mm 2mm;gap:.2mm"><span class="k" style="color:#000">Shipped to</span><b style="font-size:11px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    </div>
    <div style="padding:1.2mm 2mm;border-bottom:1px solid #000" class="clamp2"><b>Product description:</b> {{ $o->itemsLine(true) }}</div>
    <div class="row" style="gap:0;border-bottom:1px solid #000">
        <div style="padding:1.2mm 2mm;border-right:1px solid #000;width:42%"><b>{{ $o->isCod() ? 'COD amount' : 'Paid' }}:</b> <b style="font-size:12px">{{ $k->money($o->due) }}</b></div>
        <div class="grow clip" style="padding:1.2mm 2mm"><b>Special instruction:</b> {{ $o->note ?? ($shop['shippingNote'] !== '' ? $shop['shippingNote'] : '—') }}</div>
    </div>
    <div class="row grow" style="gap:0;align-items:stretch">
        <div class="col grow" style="padding:1.2mm 2mm;justify-content:center;border-right:1px solid #000"><span class="tiny"><b>Consignment ID</b> {{ $o->consignment ?? 'not booked yet' }}</span>@if ($o->consignment){{ $k->bc($o->consignment) }}@endif</div>
        <div class="col c" style="width:22%;padding:1.2mm 2mm;justify-content:center;border-right:1px solid #000"><span class="tiny">Order date</span><b>{{ $k->date($o->date) }}</b>@if ($o->courier)<span>{{ $o->courier }}</span>@endif<span style="font-size:6px;margin-top:.8mm">{{ $shop['credit'] }}</span></div>
        <div class="col grow" style="padding:1.2mm 2mm;justify-content:center"><span class="tiny"><b>Merchant order ID</b> {{ $o->number }}</span>{{ $k->bc($o->number) }}</div>
    </div>
</div>
