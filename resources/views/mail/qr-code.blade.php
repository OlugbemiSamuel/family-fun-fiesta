<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-Compatible" content="IE=edge">
    <title>Your Family Fun Fiesta Ticket</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F4F1F7; font-family: Arial, Helvetica, sans-serif; color: #4B5563;">

    @php
        $categoryName = $category?->name ?? 'Family Fun Fiesta';
        $isGroupTicket = str_contains(strtolower($categoryName), 'group of');
        $isAttendeeDelivery = isset($booking) && ($booking->attendee_email ?? null);
    @endphp

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
        border="0" style="background-color: #F4F1F7; padding: 30px 12px;">

        <tr>
            <td align="center">

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                    border="0" style="max-width: 600px; background-color: #FFFFFF; border-radius: 12px; overflow: hidden;">

                    <!-- Event Poster -->
                    <tr>
                        <td>
                            <img
                                src="{{ asset('images/2026/event-poster.jpg') }}"
                                alt="Family Fun Fiesta 2026"
                                width="600"
                                style="display: block; width: 100%; max-width: 600px; height: auto; border: 0;"
                            >
                        </td>
                    </tr>

                    <!-- Brand Header -->
                    <tr>
                        <td align="center"
                            style="background-color: #2B1B3D; padding: 18px 20px; color: #FFFFFF; font-size: 13px; font-weight: bold; letter-spacing: 1px;">
                            YOUR FAMILY FUN FIESTA TICKET
                        </td>
                    </tr>

                    <!-- Main Content -->
                    <tr>
                        <td style="padding: 30px 28px 15px;">

                            <h1 style="margin: 0 0 18px; color: #2B1B3D; font-size: 26px; line-height: 1.3;">
                                Your QR pass is ready!
                            </h1>

                            <p style="margin: 0 0 16px; color: #4B5563; font-size: 15px; line-height: 1.7;">
                                Hello {{ $user->name ?? 'Guest' }},
                            </p>

                            <p style="margin: 0 0 20px; color: #4B5563; font-size: 15px; line-height: 1.7;">
                                Thank you for purchasing a ticket to
                                <strong style="color: #2B1B3D;">
                                    {{ $categoryName }}
                                </strong>.
                                {{ $isAttendeeDelivery ? 'Your personal entry pass is attached.' : 'Your QR pass is ready below and attached as PDF(s).' }}
                            </p>

                        </td>
                    </tr>

                    <!-- Ticket Information -->
                    <tr>
                        <td style="padding: 0 28px 20px;">

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                border="0" style="background-color: #FFF1F7; border: 1px solid #FBCFE8; border-left: 5px solid #FF3D9A;">

                                <tr>
                                    <td style="padding: 20px;">

                                        <h2 style="margin: 0 0 16px; color: #2B1B3D; font-size: 20px;">
                                            {{ $categoryName }}
                                        </h2>

                                        <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                            <strong style="color: #2B1B3D;">Booker:</strong>
                                            {{ $user->name ?? 'Guest' }}
                                        </p>

                                        @if ($isAttendeeDelivery && isset($booking->attendee_name))
                                            <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                                <strong style="color: #2B1B3D;">Attendee:</strong>
                                                {{ $booking->attendee_name }}
                                            </p>
                                        @endif

                                        <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                            <strong style="color: #2B1B3D;">Ticket:</strong>
                                            {{ isset($booking) ? $booking->ticketLabel() : 'Ticket 1' }}
                                        </p>

                                        <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                            <strong style="color: #2B1B3D;">Admits:</strong>
                                            {{ (int) ($booking->quantity ?? $admits ?? 1) }}
                                            {{ (int) ($booking->quantity ?? $admits ?? 1) === 1 ? 'person' : 'people' }}
                                        </p>

                                        @if ($isGroupTicket)
                                            <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                                <strong style="color: #2B1B3D;">Includes:</strong>
                                                1 bonus adult per group ticket
                                            </p>
                                        @endif

                                        <p style="margin: 8px 0; font-size: 14px; color: #4B5563;">
                                            <strong style="color: #2B1B3D;">Registered email:</strong>
                                            {{ $user->email ?? $booking->attendee_email ?? 'No email on record' }}
                                        </p>

                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- QR Code -->
                    <tr>
                        <td align="center" style="padding: 15px 28px 30px;">

                            <h2 style="margin: 0 0 18px; color: #2B1B3D; font-size: 20px;">
                                Your Entry Pass
                            </h2>

                            <table role="presentation" cellpadding="0" cellspacing="0"
                                border="0" align="center"
                                style="background-color: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px;">

                                <tr>
                                    <td style="padding: 15px;">

                                        @if ($qrCode && file_exists($qrCode))
                                            <img
                                                src="{{ asset(str_replace(public_path(), '', $qrCode)) }}"
                                                alt="Your Family Fun Fiesta QR entry pass"
                                                width="200"
                                                height="200"
                                                style="display: block; width: 200px; height: 200px; border: 0;"
                                            >
                                        @endif

                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 16px 0 5px; color: #2B1B3D; font-size: 14px; font-weight: bold;">
                                Your QR Entry Pass
                            </p>

                            <p style="margin: 0; color: #6B7280; font-size: 13px; line-height: 1.6;">
                                Scan at the gate or show this email.
                            </p>

                        </td>
                    </tr>

                    <!-- Event Details -->
                    <tr>
                        <td style="padding: 0 28px 25px;">

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                border="0" style="background-color: #F7F2FA; border: 1px solid #E9D5FF;">

                                <tr>
                                    <td style="padding: 20px;">

                                        <h2 style="margin: 0 0 15px; color: #2B1B3D; font-size: 19px;">
                                            Event Details
                                        </h2>

                                        <p style="margin: 8px 0; color: #4B5563; font-size: 14px; line-height: 1.6;">
                                            <strong style="color: #2B1B3D;">Date:</strong>
                                            Saturday, December 26, 2026
                                        </p>

                                        <p style="margin: 8px 0; color: #4B5563; font-size: 14px; line-height: 1.6;">
                                            <strong style="color: #2B1B3D;">Time:</strong>
                                            12PM - 7PM
                                        </p>

                                        <p style="margin: 8px 0; color: #4B5563; font-size: 14px; line-height: 1.6;">
                                            <strong style="color: #2B1B3D;">Venue:</strong>
                                            The Darlington Hall, Plot CDE Industrial Crescent,
                                            Off Town Planning Way, Ilupeju, Lagos.
                                        </p>

                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>

                    <!-- Before You Arrive -->
                    <tr>
                        <td style="padding: 0 28px 25px;">

                            <h2 style="margin: 0 0 14px; color: #2B1B3D; font-size: 19px;">
                                Before You Arrive
                            </h2>

                            <ul style="padding-left: 22px; margin: 0; color: #4B5563; font-size: 14px; line-height: 1.9;">

                                <li>Bring this QR email or a screenshot to the gate.</li>

                                <li>Look for your Tickets and QR in the email provided.</li>

                                <li>Children must be accompanied by a parent or guardian.</li>

                                <li>Scanning your QR at the gate confirms your entry.</li>

                            </ul>

                        </td>
                    </tr>

                    <!-- Contact -->
                    <tr>
                        <td align="center"
                            style="padding: 20px 28px; background-color: #FFF1F7;">

                            <p style="margin: 0 0 10px; color: #FF3D9A; font-size: 14px; font-weight: bold;">
                                Need assistance?
                            </p>

                            <p style="margin: 0; color: #4B5563; font-size: 14px;">
                                Call 081 5421 0122 or 081 0508 8872
                            </p>

                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center"
                            style="padding: 22px 20px; background-color: #2B1B3D;">

                            <p style="margin: 0; color: #FFFFFF; font-size: 13px;">
                                {{ config('app.name', 'Family Fun Fiesta') }}
                            </p>

                            <p style="margin: 8px 0 0; color: #C4B5D0; font-size: 11px;">
                                We look forward to seeing you!
                            </p>

                        </td>
                    </tr>

                </table>

            </td>
        </tr>

    </table>

</body>
</html>
