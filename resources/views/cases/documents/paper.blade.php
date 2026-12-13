@php
    $defaultLanguage = in_array($type, ['summons', 'return'], true) ? 'en' : 'ceb';
    $documentLanguageCode = $s['document_language'] ?? $s['settlement_language'] ?? $defaultLanguage;
    $english = $documentLanguageCode === 'en';
    $filipino = $documentLanguageCode === 'fil';
    $cebuano = $documentLanguageCode === 'ceb';
    $documentLanguage = $english ? 'en' : ($filipino ? 'fil' : 'ceb');
    $commonWording = $s['wording']['common'];
    $templateWording = $s['wording']['template'];
    $date = fn ($value, $format = 'j') => $value ? \Illuminate\Support\Carbon::parse($value)->format($format) : '________';
    $monthName = fn ($value) => $value
        ? ($filipino
            ? [1 => 'Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo', 'Agosto', 'Setyembre', 'Oktubre', 'Nobyembre', 'Disyembre'][(int) \Illuminate\Support\Carbon::parse($value)->format('n')]
            : ($cebuano
                ? [1 => 'Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo', 'Agosto', 'Setyembre', 'Oktubre', 'Nobyembre', 'Disyembre'][(int) \Illuminate\Support\Carbon::parse($value)->format('n')]
                : $date($value, 'F')))
        : '________';
    $documentDate = fn ($value) => $english
        ? 'the '.$date($value).' day of '.$monthName($value).', '.$date($value, 'Y')
        : ($filipino
            ? 'ika-'.$date($value).' ng '.$monthName($value).', '.$date($value, 'Y')
            : 'ika-'.$date($value).' nga adlaw sa '.$monthName($value).', '.$date($value, 'Y'));
    $summonsDate = fn ($value) => $english
        ? $date($value).' day of '.$monthName($value).', '.$date($value, 'Y')
        : $documentDate($value);
    $hearingDate = fn ($value) => $english
        ? $date($value, 'F j, Y')
        : ($filipino
            ? $date($value).' ng '.$monthName($value).', '.$date($value, 'Y')
            : ($cebuano ? $date($value).' sa '.$monthName($value).', '.$date($value, 'Y') : $date($value, 'F j, Y')));
    $dateTimeText = fn ($value) => $english
        ? $date($value, 'F j, Y g:i A')
        : ($filipino
            ? $date($value).' ng '.$monthName($value).', '.$date($value, 'Y g:i A')
            : ($cebuano ? $date($value).' sa '.$monthName($value).', '.$date($value, 'Y g:i A') : $date($value, 'F j, Y g:i A')));
    $noticeDateSeparator = ($templateWording['date_separator'] ?? '') === ','
        ? ', '
        : (filled($templateWording['date_separator'] ?? null) ? ' '.$templateWording['date_separator'].' ' : ' ');
    $filed = $s['complaint_date'];
    $prepared = $s['prepared_date'];
    $hearing = $s['hearing_at'];
    $service = $s['service'] ?? null;
    $barangayName = preg_replace('/^barangay\s+/i', '', (string) $s['barangay']);
    $names = fn ($parties) => collect($parties)->pluck('full_name')->implode(', ');
    $returnMethods = [
        'personal' => $templateWording['method_personal'] ?? '',
        'refused' => $templateWording['method_refused'] ?? '',
        'dwelling' => $templateWording['method_dwelling'] ?? '',
        'office' => $templateWording['method_office'] ?? '',
    ];
    $documentTitle = $templateWording['heading'];
    $settlementMonth = $monthName;
    $settlementAttestorTitle = match ($s['settlement_attestor_role'] ?? '') {
        'lupon_chairperson' => $commonWording['lupon_chairperson'],
        'pangkat_chairperson' => $commonWording['pangkat_chairperson'],
        default => $s['official_title'] ?? '',
    };
    $paperCss = $s['paper'] === 'Folio' ? '215.9mm 330.2mm' : $s['paper'];
@endphp
<!doctype html>
<html lang="{{ $documentLanguage }}">
<head><meta charset="utf-8"><title>{{ $documentTitle }} — {{ $s['case_number'] }}</title>
<style>
@page { size: {{ $paperCss }}; margin: 20mm 18mm; }
* { box-sizing: border-box; }
body { margin: 0; color: #000; background: #fff; font: 11pt {{ $english ? "'Times New Roman', serif" : 'Arial, sans-serif' }}; line-height: 1.45; }
.paper { max-width: 180mm; margin: auto; overflow-wrap: anywhere; }
header { text-align: center; margin: 2mm 0 8mm; line-height: 1.3; }
h1 { text-align: center; font-size: 12pt; font-weight: normal; margin: 6mm 0; }
.caption { display: flex; gap: 15mm; justify-content: space-between; margin: 5mm 0 6mm; }
.caption > div { width: 48%; }
.caption .parties { text-align: center; }
.party-name { display: block; width: fit-content; max-width: 100%; margin-inline: auto; border-bottom: 1px solid #000; padding: 1mm 0; font-weight: bold; }
.case-caption-line, .subject-caption-line { display: block; min-width: 0; border: 0; text-align: left; vertical-align: baseline; overflow-wrap: anywhere; }
.case-caption-line { white-space: nowrap; }
.caption-details-row { display: grid; grid-template-columns: max-content minmax(0, 1fr); align-items: baseline; gap: 2mm; }
.versus { margin: 4mm 0; }
p { margin: 5mm 0; text-align: justify; text-indent: 10mm; orphans: 3; widows: 3; }
.content { white-space: pre-wrap; margin: 4mm 8mm; min-height: 13mm; line-height: 1.6; }
.signatures { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8mm; margin-top: 14mm; }
.signature { min-width: 55mm; max-width: 100%; text-align: center; break-inside: avoid; padding-top: 5mm; }
.signature .line { border-top: 1px solid #000; padding-top: 1mm; font-weight: bold; }
.reklamo .complainant-signature .line { border-top: 0; }
.official { text-align: center; margin: 14mm 0 8mm auto; width: 75mm; max-width: 100%; break-inside: avoid; }
.official strong { display: block; padding: 0; }
.official .signature-line { display: block; width: 82%; margin: 1mm auto; border-top: 1px solid #555; }
.tear { border: 0; border-top: 1px dashed #000; margin: 8mm 0 6mm; }
.receipt { display: flex; align-items: baseline; gap: 8mm; margin-top: 12mm; break-inside: avoid; }
.blank { display: inline-block; border-bottom: 1px solid #000; min-width: 42mm; min-height: 6mm; vertical-align: bottom; }
.blank--day { min-width: 18mm; }
.blank--month { min-width: 34mm; }
.blank--time { min-width: 27mm; }
.blank--name { min-width: 90mm; }
.document-detail { font-weight: bold; }
.form-code { margin-top: 24mm; font-size: 8pt; }
.notice { padding-top: 5mm; }
.notice h1 { margin-bottom: 10mm; }
.notice p { text-align: left; text-indent: 0; }
.notice .notice-text { margin-top: 12mm; }
.notice-recipient { display: grid; grid-template-columns: max-content max-content; column-gap: 2mm; width: fit-content; max-width: 100%; }
.notice-recipient-label { grid-column: 2; text-align: center; }
.conciliation_notice h1 { font-weight: bold; margin-bottom: 7mm; }
.conciliation-notice-parties { display: grid; grid-template-columns: max-content 1fr 1fr; gap: 4mm; margin: 5mm 0 8mm; }
.conciliation-notice-party { min-width: 0; text-align: center; }
.conciliation-notice-name { display: block; overflow-wrap: anywhere; margin: 1mm 0; }
.conciliation-notice-text { text-align: left; text-indent: 0; }
.conciliation-notice .official { margin-top: 10mm; }
.conciliation-notified { margin-top: 12mm; break-inside: avoid; }
.conciliation-notified-title { margin: 5mm 0; }
.conciliation-notified-parties { display: grid; grid-template-columns: 1fr 1fr; gap: 8mm; }
.conciliation-notified-role { margin-bottom: 2mm; text-align: center; font-weight: bold; }
.conciliation-signature { display: block; margin-top: 7mm; border-top: 1px solid #000; padding-top: 1mm; text-align: center; }
.return { padding-top: 25mm; }
.return h1, .summons h1 { font-weight: bold; }
.summons .recipient { margin: 0 0 5mm; line-height: 1.5; }
.summons header { margin-bottom: 8mm; }
.summons .caption { align-items: flex-start; gap: 12mm; margin: 9mm 0 8mm; }
.summons .caption > div { width: 50%; }
.summons .caption > div:last-child { padding-top: 1mm; }
.summons .caption .party-name { min-height: 7mm; }
.summons .caption .party-name { width: fit-content; max-width: 74%; margin-inline: auto; text-align: center; }
.summons .caption .versus { margin: 5mm 0; }
.summons h1 { margin: 8mm 0 9mm; font-size: 14pt; letter-spacing: 0.18em; }
.summons .recipient { display: grid; grid-template-columns: max-content max-content; align-items: start; column-gap: 3mm; margin: 0 0 6mm; }
.summons .recipient-to { grid-column: 1; grid-row: 1; }
.summons .recipient-lines { grid-column: 2; grid-row: 1; min-height: 17mm; min-width: 0; }
.summons .recipient-line { display: block; width: fit-content; max-width: 100%; min-height: 8mm; margin-inline: auto; text-align: center; }
.summons .recipient-name { margin-inline: auto; }
.summons .recipient-line--filled { border-bottom: 1px solid #000; font-weight: bold; }
.summons .recipient-line + .recipient-line { margin-top: 2mm; }
.summons .recipient-label { display: block; margin-top: 3mm; text-align: center; }
.summons .recipient-to { text-transform: uppercase; }
.summons .blank { min-width: 16mm; text-align: center; vertical-align: bottom; }
.summons p { text-indent: 0; }
.summons .official { padding-top: 3mm; margin-top: 12mm; }
.summons .official strong { border: 0; }
.return .methods { margin-top: 10mm; }
.return .blank { min-width: 70mm; }
.return .blank--name { min-width: 95mm; }
.return .signature { width: 75mm !important; }
.blank.blank--filled { min-width: 0; min-height: 0; max-width: 100%; border-bottom: 0; vertical-align: baseline; text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 1px; overflow-wrap: anywhere; font-weight: bold; }
.summons .recipient-line--filled { width: fit-content; max-width: 96%; }
.method { margin: 2mm 0; padding-left: 8mm; text-indent: -8mm; break-inside: avoid; }
.service-note { font-size: 10pt; white-space: pre-wrap; }
.attestation { break-inside: avoid; }
@media screen { body { padding: 12mm; background: #eef1f5; } .paper { min-height: 260mm; padding: 18mm; background: #fff; box-shadow: 0 2mm 8mm #0002; } }
@media print { body { background: #fff; } .paper { max-width: none; min-height: 0; padding: 0; box-shadow: none; } }
</style></head>
<body><main class="paper {{ $type }}">
<header>
    Republic of the Philippines<br>
    Province of {{ $s['province'] }}<br>
    CITY OF {{ mb_strtoupper($s['city']) }}<br>
    Barangay of {{ $barangayName }}
</header>
@if(in_array($type, ['reklamo', 'summons', 'settlement'], true))
<div class="caption">
    <div class="parties">
        @foreach($s['complainants'] as $party)<span class="party-name">{{ $party['full_name'] }}</span>@endforeach
        {{ $commonWording['complainant_label'] }}
        <div class="versus">{{ $commonWording['versus'] }}</div>
        @foreach($s['respondents'] as $party)<span class="party-name">{{ $party['full_name'] }}</span>@endforeach
        {{ $commonWording['respondent_label'] }}
    </div>
    <div class="caption-details">
        <div class="caption-details-row"><span>{{ $commonWording['case_number_label'] }}</span><span class="case-caption-line">{{ $s['case_number'] }}</span></div>
        <div class="caption-details-row"><span>{{ $commonWording['subject_label'] }}</span><span class="subject-caption-line">{{ $s['subject'] }}</span></div>
    </div>
</div>
@endif
@if($type === 'reklamo')
<h1>{{ $templateWording['heading'] }}</h1>
<p>{{ $templateWording['opening'] }}</p>
<div class="content">{{ $s['complaint'] }}</div>
<p>{{ $templateWording['relief_opening'] }}</p>
<div class="content">{{ $s['relief'] }}</div>
<p>{{ $templateWording['executed_prefix'] }} <span class="{{ filled($filed) ? 'document-detail' : '' }}">{{ $documentDate($filed) }}</span>.</p>
<div class="signatures">@foreach($s['complainants'] as $party)<div class="signature complainant-signature"><div class="line">{{ $party['full_name'] }}</div>{{ $templateWording['signature_label'] }}@if(filled($party['capacity'] ?? null))<br>{{ $party['capacity'] }}@endif</div>@endforeach</div>
<hr class="tear">
<p>{{ $templateWording['received_prefix'] }} <span class="{{ filled($s['received_at']) ? 'document-detail' : '' }}">{{ $documentDate($s['received_at']) }}</span>.</p>
@elseif($type === 'notice')
<h1>{{ $templateWording['heading'] }}<br>({{ $templateWording['chairperson_label'] }})</h1>
<div class="notice-recipient"><span>{{ $templateWording['to_label'] }}</span><span class="blank blank--name {{ filled($names($s['complainants'])) ? 'blank--filled' : '' }}">{{ $names($s['complainants']) }}</span><span class="notice-recipient-label">{{ $templateWording['recipient_label'] }}</span></div>
<p class="notice-text">
    {{ $templateWording['opening_before_time'] }}
    <span class="{{ filled($hearing) ? 'document-detail' : '' }}">{{ $date($hearing, 'g:i') }} {{ $templateWording['time_prefix'] }} {{ $hearing && \Illuminate\Support\Carbon::parse($hearing)->hour < 12 ? $templateWording['time_morning'] : $templateWording['time_afternoon'] }}{{ $noticeDateSeparator }}{{ $hearingDate($hearing) }}</span>
    {{ $templateWording['hearing_purpose'] }}
</p>
<p>{{ $templateWording['issued_prefix'] }} <span class="{{ filled($prepared) ? 'document-detail' : '' }}">{{ $documentDate($prepared) }}</span>.</p>
@elseif($type === 'conciliation_notice')
<h1>{{ $templateWording['heading'] }}<br>{{ $templateWording['proceedings_label'] }}</h1>
<div class="conciliation-notice-parties">
    <span>{{ $templateWording['to_label'] }}</span>
    <div class="conciliation-notice-party">
        @foreach($s['complainants'] as $party)<span class="conciliation-notice-name">{{ $party['full_name'] }}</span>@endforeach
        {{ $commonWording['complainant_label'] }}
    </div>
    <div class="conciliation-notice-party">
        @foreach($s['respondents'] as $party)<span class="conciliation-notice-name">{{ $party['full_name'] }}</span>@endforeach
        {{ $commonWording['respondent_label'] }}
    </div>
</div>
<p class="conciliation-notice-text">
    {{ $templateWording['appearance_before_date'] }}
    <span class="{{ filled($hearing) ? 'document-detail' : '' }}">{{ $hearingDate($hearing) }}</span>
    {{ $templateWording['date_time_prefix'] }}
    <span class="{{ filled($hearing) ? 'document-detail' : '' }}">{{ $date($hearing, 'g:i') }}</span>
    {{ $templateWording['time_period_prefix'] }}
    {{ $hearing && \Illuminate\Support\Carbon::parse($hearing)->hour < 12 ? $templateWording['time_morning'] : $templateWording['time_afternoon'] }}
    {{ $templateWording['appearance_after_time'] }}
</p>
<p class="conciliation-notice-text">{{ $templateWording['date_statement_prefix'] }} <span class="document-detail">{{ $documentDate($prepared) }}</span>.</p>
<div class="official"><strong>{{ $s['pangkat_chairperson_name'] ?? '' }}</strong><span class="signature-line"></span>{{ $commonWording['pangkat_chairperson'] }}</div>
<div class="conciliation-notified">
    <p class="conciliation-notice-text">{{ $templateWording['notified_prefix'] }} __________ {{ $templateWording['notified_date_suffix'] }}</p>
    <div class="conciliation-notified-parties">
        <div>
            <div class="conciliation-notified-role">{{ $commonWording['complainant_label'] }}</div>
            @foreach($s['complainants'] as $party)<span class="conciliation-signature">{{ $party['full_name'] }}</span>@endforeach
        </div>
        <div>
            <div class="conciliation-notified-role">{{ $commonWording['respondent_label'] }}</div>
            @foreach($s['respondents'] as $party)<span class="conciliation-signature">{{ $party['full_name'] }}</span>@endforeach
        </div>
    </div>
</div>
@elseif($type === 'summons')
<h1>{{ $templateWording['heading'] }}</h1>
<div class="recipient">
    <span class="recipient-to">{{ $templateWording['to_label'] }}</span>
    <div class="recipient-lines">
        @if(filled($s['recipient'] ?? null))
        <span class="recipient-line recipient-name recipient-line--filled"><strong>{{ $s['recipient'] }}</strong></span>
        @endif
        @if(filled($s['recipient_address'] ?? null))
        <span class="recipient-line recipient-line--filled">{{ $s['recipient_address'] }}</span>
        @endif
        <span class="recipient-label">{{ $templateWording['recipient_label'] }}</span>
    </div>
</div>
<p>{{ $templateWording['opening_before_date'] }} <span class="{{ filled($hearing) ? 'document-detail' : '' }}">{{ $documentDate($hearing) }}</span> {{ $templateWording['date_time_prefix'] }} <span class="blank blank--time {{ filled($hearing) ? 'blank--filled' : '' }}">{{ $date($hearing, 'g:i') }}</span> {{ $templateWording['time_period_prefix'] }} <span class="{{ filled($hearing) ? 'document-detail' : '' }}">{{ $hearing && \Illuminate\Support\Carbon::parse($hearing)->hour < 12 ? $templateWording['time_morning'] : $templateWording['time_afternoon'] }}</span>{{ $templateWording['opening_after_time'] }}</p>
<p>{{ $templateWording['warning'] }}</p>
<p style="text-indent:0; text-align:center; font-weight:bold; letter-spacing:0.08em">{{ $templateWording['fail_not'] }}</p>
<p style="text-indent:0">{{ $templateWording['date_statement_prefix'] }} <span class="{{ filled($prepared) ? 'document-detail' : '' }}">{{ $summonsDate($prepared) }}</span>.</p>
@elseif($type === 'return')
<h1>{{ $templateWording['heading'] }}</h1>
@if(! $service || $service['status'] === 'Completed')
<p>{{ $templateWording['served_prefix'] }} <strong>{{ $s['recipient'] }}</strong> {{ $templateWording['served_on'] }} <span class="{{ filled($service['attempted_at'] ?? null) ? 'document-detail' : '' }}">{{ $documentDate($service['attempted_at'] ?? null) }}</span>.</p>
@else
<p>{{ $templateWording['status_prefix'] }}{{ match($service['status']) { 'Pending' => $templateWording['status_pending'], 'Unsuccessful' => $templateWording['status_unsuccessful'], 'Completed' => $templateWording['status_completed'], default => $service['status'] } }}. {{ $templateWording['no_completed_service'] }}</p>
@endif
<div class="methods">{{ $templateWording['method_intro'] }}<br><br>({{ $templateWording['method_instructions'] }})<br>{{ $templateWording['respondent_label'] }}
@foreach($returnMethods as $method => $text)
@php($recipient = in_array($method, ['dwelling', 'office'], true) && ($service['method'] ?? null) === $method ? $service['recipient'] : '________________________________')
<div class="method">{{ ($service['status'] ?? null) === 'Completed' && ($service['method'] ?? null) === $method ? $s['recipient'] : '____' }} {{ str_replace(':recipient', $recipient, $text) }}</div>
@endforeach
</div>
<div class="signature" style="width:65mm;margin-top:14mm"><div class="line">{{ $service['officer'] ?? '' }}</div>{{ $templateWording['officer_label'] }}</div>
<p style="text-indent:0">{{ $templateWording['received_by'] }}</p>
<div class="blank" style="width:85mm"></div><br>{{ $templateWording['signature_date'] }}<br><div class="blank" style="width:85mm;margin-top:4mm"></div><br>{{ $templateWording['signature_date'] }}
<div class="service-note">
    @if(!empty($service['attempted_at']))
        <p>{{ $templateWording['recorded_date_label'] }} <span class="document-detail">{{ $dateTimeText($service['attempted_at']) }}</span></p>
    @endif
    @if(!empty($service['acknowledgment']))
        {{ $templateWording['acknowledgment_label'] }} {{ $service['acknowledgment'] }}
    @endif
    @if(!empty($service['remarks']))
        <br>{{ $templateWording['remarks_label'] }} {{ $service['remarks'] }}
    @endif
</div>
@elseif($type === 'settlement')
<h1><strong>{{ $templateWording['heading'] }}</strong></h1>
<p>{{ $templateWording['introduction'] }}</p>
<div class="content">{{ $s['terms'] }}</div>
<p>{{ $templateWording['promise'] }}</p>
<p>{{ $templateWording['date_prefix'] }}{{ $english ? ' ' : '' }}<span class="{{ filled($s['settlement_date']) ? 'document-detail' : '' }}">{{ $date($s['settlement_date']) }} {{ $templateWording['date_to_month'] }} {{ $settlementMonth($s['settlement_date']) }}, {{ $date($s['settlement_date'], 'Y') }}{{ $templateWording['date_suffix'] }}</span></p>
<div class="signatures">@foreach(['complainants' => $templateWording['complainant_label'], 'respondents' => $templateWording['respondent_label']] as $role => $label)@foreach($s[$role] as $party)<div class="signature"><div class="line">{{ $party['full_name'] }}</div>{{ $label }}@if(filled($party['capacity'] ?? null))<br>{{ $party['capacity'] }}@endif</div>@endforeach @endforeach</div>
<div class="attestation"><hr class="tear"><h1>{{ $templateWording['attestation_title'] }}</h1>
<p>{{ $templateWording['attestation'] }}</p>
@endif
@if($type !== 'return' && $type !== 'conciliation_notice')
<div class="official"><strong>{{ $type === 'settlement' ? ($s['settlement_attestor_name'] ?? $s['official_name']) : $s['official_name'] }}</strong><span class="signature-line"></span>{{ $type === 'settlement' ? $settlementAttestorTitle : $s['official_title'] }}</div>
@endif
@if($type === 'settlement')</div>@endif
@if($type === 'notice')
<hr class="tear"><div class="receipt">{{ $templateWording['receipt_label'] }}<span><span class="blank {{ filled($s['receipt']['actual_at'] ?? null) ? 'blank--filled' : '' }}">{{ isset($s['receipt']) ? $dateTimeText($s['receipt']['actual_at']) : '' }}</span><br><span class="blank {{ filled($s['receipt']['details'] ?? null) ? 'blank--filled' : '' }}">{{ $s['receipt']['details'] ?? '' }}</span></span></div>
<div class="form-code">KP #8</div>
@endif
@if($type === 'conciliation_notice')<div class="form-code">KP #12</div>@endif
</main></body></html>
