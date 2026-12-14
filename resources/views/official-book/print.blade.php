<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Official Book of Cases</title>
<style>
@page { size: A3 landscape; margin: 12mm; @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt Arial; } }
body { font: 10pt Arial, sans-serif; color: #172033; } h2 { text-align: center; font-size: 15pt; } p { text-align: center; }
table { border-collapse: collapse; width: 100%; table-layout: fixed; } th, td { border: 1px solid #64748b; padding: 2mm; font-size: 8pt; overflow-wrap: anywhere; white-space: pre-wrap; } th { background: #f1f5f9; } thead { display: table-header-group; } tr { break-inside: avoid; } .book-print-part + .book-print-part { break-before: page; margin-top: 12mm; }
.controls { padding: 12px; background: #fffbeb; } @media print { .controls { display: none; } }
</style></head><body>
<div class="controls"><button onclick="window.print()">Print / Save as PDF</button> A3 landscape review layout. Confirm paper size and format with the barangay before replacing the physical book.</div>
@php($period = collect($filters)->except('section')->filter()->map(fn($value, $key) => ucfirst($key).': '.$value)->join(' · ') ?: 'All saved filing dates')
@include('official-book._print-tables')
</body></html>
