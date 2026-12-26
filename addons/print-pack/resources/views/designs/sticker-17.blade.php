{{-- Sticker 17 · 38 × 25 mm: order barcode and COD amount only. --}}
<div class="col" style="padding:1.2mm 1.5mm;gap:.5mm;flex:1;font-size:7px;justify-content:center">
    <div class="row between"><b class="clip">{{ $shop['name'] }}</b><b>{{ $o->isCod() ? 'COD' : 'PAID' }}</b></div>
    {{ $k->bc($o->number) }}
    <div class="row between center"><span class="mono">{{ $o->number }}</span><b style="font-size:10px">{{ $k->money($o->due) }}</b></div>
</div>
