<!doctype html>
<html lang="{{ $draftLanguage ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <title>CFA-{{ $case->case_number }}</title>
    <style>
        @page {
            size: {{ $paperSize }};
            margin: 20mm 18mm;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            background: #fff;
            color: #171717;
            font-family: Georgia, "Times New Roman", serif;
            font-size: 11pt;
            line-height: 1.55;
        }

        .certificate {
            position: relative;
            min-height: 240mm;
            overflow: hidden;
            padding: 2mm;
        }

        .certificate-form-code {
            position: absolute;
            top: 0;
            left: 2mm;
            margin: 0;
            font-family: Arial, sans-serif;
            font-size: 9pt;
            font-weight: 700;
        }

        .certificate-caption {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(58mm, 1fr);
            gap: 12mm;
            align-items: start;
            margin: 8mm 0 12mm;
        }

        .certificate-parties {
            text-align: center;
        }

        .certificate-party-name {
            display: block;
            min-height: 7mm;
            margin: 0 0 1mm;
            border-bottom: 1px solid #333;
            overflow-wrap: anywhere;
        }

        .certificate-party-label {
            margin: 0 0 5mm;
        }

        .certificate-versus {
            margin: 0 0 5mm;
            text-align: center;
        }

        .certificate-case-details p {
            margin: 0 0 2mm;
            overflow-wrap: anywhere;
        }

        .certificate-body {
            margin-top: 8mm;
        }

        .certificate-body p {
            margin: 0 0 5mm;
            text-align: justify;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .certificate-date {
            margin-top: 10mm !important;
            text-align: left !important;
        }

        .certificate-secretary {
            width: 68mm;
            margin: 10mm 0 0 auto;
            text-align: center;
            white-space: pre-line;
        }

        .certificate-attestation {
            width: 68mm;
            margin: 16mm auto 0 0;
            text-align: left;
        }

        .certificate-signature-line {
            display: block;
            margin-top: 12mm;
            border-top: 1px solid #333;
            padding-top: 1mm;
            text-align: center;
        }

        .certificate-line {
            position: relative;
            z-index: 1;
            overflow-wrap: anywhere;
            margin: 0 0 2mm;
        }

        .certificate-jurisdiction {
            margin-bottom: 0;
            text-align: center;
            line-height: 1.25;
        }

        .certificate-office {
            margin: 6mm 0;
            text-align: center;
            font-weight: 700;
        }

        .certificate-heading {
            margin: 7mm 0 4mm;
            text-align: center;
            font-size: 14pt;
            font-weight: 700;
        }

        .certificate-form-number {
            margin: -3mm 0 7mm;
            text-align: center;
            font-weight: 700;
        }

        .certificate-blank-line {
            height: 3mm;
        }

        .certificate-watermark {
            position: fixed;
            z-index: 0;
            top: 43%;
            left: 8%;
            color: rgba(128, 0, 0, 0.13);
            font-family: Arial, sans-serif;
            font-size: 72pt;
            font-weight: 700;
            letter-spacing: 0.12em;
            transform: rotate(-28deg);
            user-select: none;
        }

        @media screen {
            body {
                padding: 18mm;
                background: #f1f5f9;
            }

            .certificate {
                max-width: 190mm;
                min-height: 250mm;
                margin: 0 auto;
                padding: 20mm 18mm;
                background: #fff;
                box-shadow: 0 1px 5px rgb(15 23 42 / 15%);
            }
        }

        @media print {
            .certificate {
                min-height: 0;
                padding: 0;
            }

            .certificate-watermark {
                position: fixed;
            }
        }
    </style>
</head>
<body>
    @php
        $draftTranslate = fn (string $text): string => ($draftLanguage ?? 'en') === 'ceb' ? ([
            'CERTIFICATION TO FILE ACTION' => 'PAMATUOD ALANG SA PAGPASAKA OG AKSYON',
            'OFFICE OF THE LUPONG TAGAPAMAYAPA' => 'BUHATAN SA LUPONG TAGAPAMAYAPA',
            'Complainant/s' => 'Nagsumbong', 'Respondent/s' => 'Sinumbong', '- against -' => '- batok kang -',
            'This is to certify that:' => 'Kini nagpamatuod nga:',
            'Lupon Secretary' => 'Kalihim sa Lupon', 'Pangkat Secretary' => 'Kalihim sa Pangkat',
            'Lupon Chairman' => 'Pangulo sa Lupon', 'Pangkat Chairman' => 'Pangulo sa Pangkat',
            'Attested:' => 'Gipamatud-an:', 'Attested by:' => 'Gipamatud-an ni:',
            '1. There has been a personal confrontation between the parties before the Punong Barangay/Pangkat ng Tagapagkasundo.' => '1. Nag-atubang ang mga hingtungdan sa atubangan sa Punong Barangay/Pangkat ng Tagapagkasundo.',
            '2. A settlement was reached.' => '2. Nakab-ot ang kasabutan.',
            '1. There was a personal confrontation between the parties before the Punong Barangay but mediation failed.' => '1. Nag-atubang ang mga hingtungdan sa Punong Barangay apan wala magmalampuson ang pagpataliwala.',
            '1. There has been a personal confrontation between the parties before the Punong Barangay but mediation failed;' => '1. Nag-atubang ang mga hingtungdan sa Punong Barangay apan wala magmalampuson ang pagpataliwala;',
            '2. The Punong Barangay set the meeting of the parties for the constitution of the Pangkat.' => '2. Gitakda sa Punong Barangay ang panagtigom sa mga hingtungdan aron maporma ang Pangkat.',
            '2. The Pangkat ng Tagapagkasundo was constituted but the personal confrontation before the Pangkat likewise did not result into a settlement; and' => '2. Naporma ang Pangkat ng Tagapagkasundo apan ang pag-atubang sa Pangkat wala usab mosangpot sa kasabutan; ug',
            '3. The respondent/s willfully failed or refused to appear without justifiable reason at the conciliation proceedings before the Pangkat.' => '3. Ang sinumbong tinuyong wala motunga o midumili sa pagtunga nga walay makataronganong hinungdan sa paghusay sa Pangkat.',
            '3. Therefore, the corresponding complaint for the dispute may now be filed in court/government office.' => '3. Busa, ang katugbang nga reklamo mahimo nang ipasaka sa korte/buhatan sa gobyerno.',
            '4. Therefore, the corresponding complaint for the dispute may now be filed in court/government office.' => '4. Busa, ang katugbang nga reklamo mahimo nang ipasaka sa korte/buhatan sa gobyerno.',
            '3. The settlement has been repudiated in a statement sworn to before the Punong Barangay by ______________________________ on the ground of ______________________________.' => '3. Ang kasabutan gisalikway pinaagi sa sinumpaang pamahayag atubangan sa Punong Barangay ni ______________________________ tungod sa ______________________________.',
        ][$text] ?? $text) : $text;
        $lines = explode("\n", str_replace("\r", '', $caseCertificate->rendered_text));
        $lineIndex = fn (callable $matches): ?int => collect($lines)->search($matches);
        $officeIndex = $lineIndex(fn (string $line): bool => trim($line) === 'OFFICE OF THE LUPONG TAGAPAMAYAPA');
        $complainantLabelIndex = $lineIndex(fn (string $line): bool => trim($line) === 'Complainant/s');
        $versusIndex = $lineIndex(fn (string $line): bool => trim($line) === '- against -');
        $respondentLabelIndex = $lineIndex(fn (string $line): bool => trim($line) === 'Respondent/s');
        $headingIndex = $lineIndex(fn (string $line): bool => trim($line) === 'CERTIFICATION TO FILE ACTION');
        $caseNumberIndex = $lineIndex(fn (string $line): bool => str_starts_with(trim($line), 'Barangay Case No.'));
        $subjectIndex = $lineIndex(fn (string $line): bool => str_starts_with(trim($line), 'For:'));
        $dateIndex = $lineIndex(fn (string $line): bool => preg_match('/^This (?:\d+|_+) day of /', trim($line)) === 1);
        $secretaryIndex = $lineIndex(fn (string $line): bool => str_ends_with(trim($line), 'Secretary'));
        $attestedIndex = $lineIndex(fn (string $line): bool => in_array(trim($line), ['Attested:', 'Attested by:'], true));
        $chairmanIndex = $lineIndex(fn (string $line): bool => str_ends_with(trim($line), 'Chairman'));
        $formNumber = $headingIndex !== false && isset($lines[$headingIndex + 1]) ? trim($lines[$headingIndex + 1]) : '';
        $structured = $officeIndex !== false && $complainantLabelIndex !== false && $versusIndex !== false
            && $respondentLabelIndex !== false && $headingIndex !== false && $caseNumberIndex !== false
            && $subjectIndex !== false && $dateIndex !== false;
        $partyNames = function (int $labelIndex) use ($lines): array {
            $names = [];
            for ($index = $labelIndex - 1; $index >= 0 && trim($lines[$index]) !== ''; $index--) {
                $names[] = trim($lines[$index]);
            }

            return array_reverse($names);
        };
    @endphp
    <article class="certificate">
        @if($caseCertificate->status === 'Draft' || ! $templateApproved)
            <div class="certificate-watermark" aria-hidden="true">DRAFT</div>
        @endif
        @if($structured)
            @if(str_starts_with($formNumber, 'KP Form No.'))
                <p class="certificate-form-code">{{ $formNumber }}</p>
            @endif
            @foreach(array_slice($lines, 0, $officeIndex) as $line)
                @if(trim($line) !== '')
                    <p class="certificate-line certificate-jurisdiction">{{ $draftTranslate(trim($line)) }}</p>
                @endif
            @endforeach
            <p class="certificate-line certificate-office">{{ $draftTranslate(trim($lines[$officeIndex])) }}</p>

            <section class="certificate-caption" aria-label="Case caption">
                <div class="certificate-parties">
                    @foreach($partyNames($complainantLabelIndex) as $name)
                        <span class="certificate-party-name">{{ $name }}</span>
                    @endforeach
                    <p class="certificate-party-label">{{ $draftTranslate(trim($lines[$complainantLabelIndex])) }}</p>
                    <p class="certificate-versus">{{ $draftTranslate(trim($lines[$versusIndex])) }}</p>
                    @foreach($partyNames($respondentLabelIndex) as $name)
                        <span class="certificate-party-name">{{ $name }}</span>
                    @endforeach
                    <p class="certificate-party-label">{{ $draftTranslate(trim($lines[$respondentLabelIndex])) }}</p>
                </div>
                <div class="certificate-case-details">
                    <p>{{ $draftTranslate(trim($lines[$caseNumberIndex])) }}</p>
                    <p>{{ $draftTranslate(trim($lines[$subjectIndex])) }}</p>
                </div>
            </section>

            <h1 class="certificate-heading">{{ $draftTranslate(trim($lines[$headingIndex])) }}</h1>
            <div class="certificate-body">
                @foreach(array_slice($lines, $headingIndex + 2, $dateIndex - $headingIndex - 2) as $line)
                    @if(trim($line) !== '')
                        <p>{{ $draftTranslate(trim($line)) }}</p>
                    @endif
                @endforeach
                <p class="certificate-date">{{ $draftTranslate(trim($lines[$dateIndex])) }}</p>
            </div>

            @if($secretaryIndex !== false)
                <div class="certificate-secretary">
                    <span class="certificate-signature-line">{{ $draftTranslate(trim($lines[$secretaryIndex])) }}</span>
                </div>
            @endif
            @if($attestedIndex !== false)
                <div class="certificate-attestation">
                    <p>{{ $draftTranslate(trim($lines[$attestedIndex])) }}</p>
                    @if($chairmanIndex !== false)
                        <span class="certificate-signature-line">{{ $draftTranslate(trim($lines[$chairmanIndex])) }}</span>
                    @endif
                </div>
            @endif
        @else
            @foreach($lines as $line)
                @php($trimmedLine = trim($line))
                @if(str_starts_with($trimmedLine, 'Republic of ') || str_starts_with($trimmedLine, 'Province of ') || str_starts_with($trimmedLine, 'CITY OF ') || str_starts_with($trimmedLine, 'Barangay of '))
                    <p class="certificate-line certificate-jurisdiction">{{ $trimmedLine }}</p>
                @elseif($trimmedLine === 'OFFICE OF THE LUPONG TAGAPAMAYAPA')
                    <p class="certificate-line certificate-office">{{ $trimmedLine }}</p>
                @elseif($trimmedLine === 'CERTIFICATION TO FILE ACTION')
                    <h1 class="certificate-heading">{{ $trimmedLine }}</h1>
                @elseif(str_starts_with($trimmedLine, 'KP Form No.'))
                    <p class="certificate-form-number">{{ $trimmedLine }}</p>
                @elseif($trimmedLine === '')
                    <div class="certificate-blank-line" aria-hidden="true"></div>
                @else
                    <p class="certificate-line">{{ $line }}</p>
                @endif
            @endforeach
        @endif
    </article>
</body>
</html>
