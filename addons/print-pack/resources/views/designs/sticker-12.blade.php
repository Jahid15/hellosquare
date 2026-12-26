{{-- Sticker 12 · 50 × 74 mm framed: boxed order and courier barcodes, rounded COD band. --}}
<div class="col frame2" style="margin:1.5mm;padding:1.5mm;gap:1.1mm;flex:1;font-size:7.5px;border-radius:1.5mm">
    <div class="row between center"><b class="clip" style="font-size:9px">{{ $shop['name'] }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="frame" style="padding:.8mm 1mm"><div class="row between tiny"><b>Invoice</b><span class="mono">{{ $o->number }}</span></div>{{ $k->bc($o->number) }}</div>
    <div class="col" style="gap:.1mm"><b style="font-size:9.5px">{{ $o->name }}</b><b style="font-size:9.5px">{{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    <div class="clamp2"><b>Items:</b> {{ $o->itemsLine() }}</div>
    <div class="row between center" style="border:1.5px solid #000;border-radius:99px;padding:.6mm 2.5mm"><b>{{ $o->isCod() ? 'COD' : 'PAID' }}</b><b style="font-size:10.5px">{{ $k->money($o->due) }}</b></div>
    <div style="flex:1"></div>
    <div class="frame" style="padding:.8mm 1mm"><div class="row between tiny"><b>{{ $o->courier ?? 'Courier' }}</b><span class="mono">{{ $o->consignment ?? 'not booked yet' }}</span></div>@if ($o->consignment){{ $k->bc($o->consignment) }}@else<div style="height:9mm"></div>@endif</div>
</div>
