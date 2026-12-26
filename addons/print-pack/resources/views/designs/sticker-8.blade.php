{{-- Sticker 8 · 70 × 88 mm: four products per label, continues on the next label. --}}
<div class="col" style="padding:2.2mm;gap:1.4mm;flex:1;font-size:8.5px">
    <div class="row between center" style="border-bottom:1.5px solid #000;padding-bottom:1mm"><b class="clip" style="font-size:10.5px">{{ $shop['name'] }}</b><span class="b">{{ $pg }}/{{ $pages }}</span></div>
    <div class="row between"><b class="mono">{{ $o->number }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="col" style="gap:.2mm"><b style="font-size:11px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => true, 'siCls' => 'grid'])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)<div class="row between center" style="border-top:1.5px solid #000;padding-top:1mm"><b>{{ $o->isCod() ? 'COD' : 'Paid' }} · {{ $o->pcs() }} pcs</b><b style="font-size:13px">{{ $k->money($o->due) }}</b></div>@endif
    <div>{{ $k->bc($o->parcelId()) }}<div class="c mono tiny">{{ $o->parcelId() }}</div></div>
</div>
