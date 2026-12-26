{{-- Sticker 21 · 50 × 75 mm: tracking QR, rounded COD band, full-width courier barcode. --}}
<div class="col" style="padding:2mm;gap:1.2mm;flex:1;font-size:7.8px">
    <div class="row between center"><b class="clip" style="font-size:9px">{{ $shop['name'] }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="row" style="gap:1.5mm;align-items:flex-start">
        {{ $k->qr($o->trackUrl) }}
        <div class="col grow" style="gap:.2mm;min-width:0"><b class="mono">{{ $o->number }}</b><b style="font-size:9.5px" class="clamp2">{{ $o->name }}</b><b style="font-size:9.5px">{{ $o->phone }}</b></div>
    </div>
    <span class="clamp3">{{ $o->fullAddress() }}</span>
    <div class="clamp2"><b>Items:</b> {{ $o->itemsLine() }}</div>
    <div class="row between center" style="border:1.5px solid #000;border-radius:99px;padding:.7mm 2.5mm"><b>{{ $o->isCod() ? 'COD' : 'PAID' }}</b><b style="font-size:11px">{{ $k->money($o->due) }}</b></div>
    <div style="flex:1"></div>
    <div><div class="tiny b">{{ $o->courier ?? 'Parcel' }} {{ $o->parcelId() }}</div>{{ $k->bc($o->parcelId()) }}</div>
</div>
