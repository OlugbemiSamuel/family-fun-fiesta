<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $category->name ?? 'Family Fun Fiesta' }} - Ticket {{ $ticketNumber }} of {{ $groupLabel }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            background: #F4F1F7;
            color: #4B5563;
            font-size: 11px;
            line-height: 1.4;
        }
        .page {
            width: 210mm;
            height: 297mm;
            background: #FFFFFF;
            padding: 20mm 15mm;
            position: relative;
            page-break-after: always;
        }
        .page:last-child { page-break-after: auto; }
        .header {
            background: #2B1B3D;
            color: #FFFFFF;
            padding: 12mm 10mm;
            text-align: center;
            border-radius: 6px 6px 0 0;
        }
        .header h1 {
            font-size: 16px;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin: 0;
        }
        .header .event {
            font-size: 11px;
            opacity: 0.85;
            margin-top: 2mm;
        }
        .content {
            padding: 10mm 12mm;
        }
        .ticket-info {
            background: #FFF1F7;
            border: 1px solid #FBCFE8;
            border-left: 5px solid #FF3D9A;
            padding: 8mm;
            border-radius: 6px;
            margin-bottom: 8mm;
        }
        .ticket-info h2 {
            color: #2B1B3D;
            font-size: 14px;
            margin: 0 0 4mm 0;
        }
        .ticket-info p {
            margin: 2mm 0;
            font-size: 10.5px;
        }
        .ticket-info .label {
            color: #2B1B3D;
            font-weight: bold;
        }
        .qr-section {
            text-align: center;
            margin: 6mm 0;
        }
        .qr-section h2 {
            color: #2B1B3D;
            font-size: 12px;
            margin: 0 0 3mm 0;
        }
        .qr-image {
            border: 1px solid #E5E7EB;
            border-radius: 6px;
            padding: 4mm;
            background: #FFFFFF;
            display: inline-block;
        }
        .qr-image img {
            width: 50mm;
            height: 50mm;
            display: block;
        }
        .ticket-label {
            margin-top: 3mm;
            font-size: 11px;
            font-weight: bold;
            color: #2B1B3D;
        }
        .footer {
            margin-top: 8mm;
            padding: 5mm 10mm;
            background: #F7F2FA;
            border: 1px solid #E9D5FF;
            border-radius: 6px;
            font-size: 9.5px;
        }
        .footer h3 {
            color: #2B1B3D;
            font-size: 11px;
            margin: 0 0 3mm 0;
        }
        .footer p { margin: 1.5mm 0; }
        .footer .label { color: #2B1B3D; font-weight: bold; }
        .notice {
            margin-top: 6mm;
            font-size: 9px;
            color: #6B7280;
            text-align: center;
            line-height: 1.6;
        }
        .notice strong { color: #FF3D9A; }
    </style>
</head>
<body>
    @php
        $totalQRs = (int) ($admitsPerTicket ?? 1);
        $qrDataUri = null;
        if ($qrPath && file_exists($qrPath)) {
            $qrDataUri = 'data:image/png;base64,'.base64_encode(file_get_contents($qrPath));
        }
    @endphp

    @for ($i = 1; $i <= $totalQRs; $i++)
        <div class="page">
            <div class="header">
                <h1>{{ $category->name ?? 'Family Fun Fiesta' }}</h1>
                <div class="event">Family Fun Fiesta 2026 &middot; Saturday, December 26, 2026 &middot; 12PM &ndash; 7PM</div>
            </div>

            <div class="content">
                <div class="ticket-info">
                    <h2>Your Entry Pass</h2>
                    <p><span class="label">Booker:</span> {{ $attendeeName }}</p>
                    <p><span class="label">Email:</span> {{ $attendeeEmail }}</p>
                    <p><span class="label">Ticket:</span> Ticket {{ $i }} of {{ $groupLabel }}</p>
                    <p><span class="label">Tier:</span> {{ $category->name ?? 'Standard' }}</p>
                    <p><span class="label">Admits:</span> 1 person</p>
                </div>

                <div class="qr-section">
                    <h2>Scan at the Gate</h2>
                    <div class="qr-image">
                        <img src="{{ $qrDataUri }}" alt="QR Entry Pass">
                    </div>
                    <div class="ticket-label">Ticket {{ $i }} of {{ $groupLabel }}</div>
                    <p style="margin-top: 2mm; font-size: 9px; color: #6B7280;">Show this QR at the gate for entry.</p>
                </div>
            </div>

            <div class="footer">
                <h3>Before You Arrive</h3>
                <p><span class="label">Look for your Tickets and QR in the email provided.</span></p>
                <p>Bring this PDF or a screenshot to the gate. Each page is a unique, scannable entry pass.</p>
                <p>Children must be accompanied by a parent or guardian.</p>
            </div>
        </div>
    @endfor

    <style>
        @page { margin: 0; }
    </style>
</body>
</html>
