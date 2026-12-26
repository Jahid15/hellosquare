{{-- Sticker 22 · 70 × 88 mm: products and quantity only, no prices anywhere, continues on more labels. --}}
<div class="col" style="padding:2.2mm;gap:1.4mm;flex:1;font-size:8.5px">
    <div class="row between center" style="border-bottom:1.5px solid #000;padding-bottom:1mm"><b class="clip" style="font-size:10.5px">{{ $shop['name'] }}</b><span class="b">{{ $pg }}/{{ $pages }}</span></div>
    <div class="row between"><b class="mono">{{ $o->number }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="col" style="gap:.2mm"><b style="font-size:11px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => false, 'siCls' => 'grid'])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    <div class="row between"><b>{{ $o->pcs() }} unit(s)</b><span>{{ $o->courier ?? '' }}</span></div>
    {{ $k->bc($o->parcelId()) }}
</div>
