<!doctype html>
<html lang="en">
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

        .certificate-heading {
            margin: 0 0 14mm;
            text-align: center;
            font-size: 15pt;
            font-weight: 700;
        }

        .certificate-content {
            position: relative;
            z-index: 1;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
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
    <article class="certificate">
        @if($caseCertificate->status === 'Draft' || ! $templateApproved)
            <div class="certificate-watermark" aria-hidden="true">DRAFT</div>
        @endif
        <h1 class="certificate-heading">Certificate to File Action</h1>
        <div class="certificate-content">{{ $caseCertificate->rendered_text }}</div>
    </article>
</body>
</html>
