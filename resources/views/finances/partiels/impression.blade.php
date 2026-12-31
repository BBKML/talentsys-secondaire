{{-- Couleur du campus (Paramètres › Apparence), comme les listes imprimées. --}}
@php($teintes = app(\App\Domaine\Socle\Services\Apparence::class)->teintes($entite?->id))
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #f3f4f6; color: #172033; font: 13px/1.45 Arial, sans-serif; }
    .page { width: 210mm; min-height: 280mm; margin: 24px auto; padding: 14mm; background: #fff; border: 1px solid #dfe3e8; }
    .toolbar { width: 210mm; margin: 16px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
    button { border: 0; border-radius: 6px; background: {{ $teintes[600] }}; color: #fff; padding: 10px 18px; font: inherit; font-weight: 700; cursor: pointer; }
    header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid {{ $teintes[600] }}; padding-bottom: 10px; margin-bottom: 14px; }
    h1 { margin: 0; font-size: 19px; } h2 { margin: 18px 0 8px; font-size: 15px; }
    p { margin: 2px 0; } .muted { color: #586477; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 6px 6px; border-bottom: 1px solid #e3e7ec; text-align: left; vertical-align: top; }
    th { background: {{ $teintes[50] }}; font-weight: 700; }
    .nombre { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    tfoot td { font-weight: 700; border-top: 2px solid #c9d2df; }
    .annule { color: #9c2f35; text-decoration: line-through; }
    th.large { width: 22%; }
    @media print { .saut { break-before: page; } }
    @media print { @page { size: A4 portrait; margin: 12mm; } body { background: #fff; } .toolbar { display: none; } .page { width: auto; min-height: 0; margin: 0; padding: 0; border: 0; } }
</style>
