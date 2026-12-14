@php($parts = ['Part 1 · Case Information' => \App\Services\OfficialBookOfCases::GROUPS['Case Information'], 'Part 2 · Hearings, Actions and Execution' => ['case_number' => 'Case Number', ...\App\Services\OfficialBookOfCases::GROUPS['Hearings and Actions'], ...\App\Services\OfficialBookOfCases::GROUPS['Execution']]])
@foreach($parts as $part => $columns)
<section class="book-print-part">
    <h2>LUPONG TAGAPAMAYAPA OFFICIAL BOOK OF CASES</h2>
    <p>Barangay Colorado · {{ $period }} · {{ $part }}</p>
    <table><thead>
        @if($loop->first)<tr><th rowspan="2">Case Number</th><th rowspan="2">Date of Filing</th><th rowspan="2">Official Receipt Number</th><th rowspan="2">Complainant</th><th rowspan="2">Respondent</th><th rowspan="2">Case Title</th><th colspan="3">Nature of Case</th></tr><tr><th>Criminal</th><th>Civil</th><th>Others</th></tr>
        @else<tr><th rowspan="2">Case Number</th><th rowspan="2">Date Summons Issued</th><th rowspan="2">Date of 1st Hearing</th><th rowspan="2">Date of Final Hearing</th><th colspan="7">Action Taken</th><th colspan="6">Execution</th><th rowspan="2">Remarks</th></tr><tr>@foreach(array_slice($columns, 4, 13) as $label)<th>{{ $label }}</th>@endforeach</tr>@endif
    </thead><tbody>
        @forelse($entries as $entry)<tr>@foreach($columns as $key => $label)<td>{{ $entry[$key] ?? '' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">No cases match the selected reporting period.</td></tr>@endforelse
    </tbody></table>
</section>
@endforeach
