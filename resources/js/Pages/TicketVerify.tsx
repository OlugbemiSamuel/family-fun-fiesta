import { Head, Link } from '@inertiajs/react';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Booker = {
    name: string | null;
    email: string | null;
};

type Category = {
    name: string | null;
    admits: number;
    bonus_adult: number;
    total_admits: number;
};

type Booking = {
    code: string;
    status: string;
    is_checked_in: boolean;
    checked_in_at: string | null;
    booker: Booker;
    category: Category;
    quantity: number;
    ticket_number: number | null;
    group_label: string | null;
    attendee_name: string | null;
    attendee_email: string | null;
};

type TicketVerifyPageProps = {
    booking: Booking;
    flash?: string | null;
    event: {
        title: string;
        date: string;
        time: string;
        venue: string;
        address: string;
        logo: string | null;
        enquiries: string[];
        tagline: string;
        social: string;
    };
};

const ticketLabel = (booking: Booking): string => {
    const number = booking.ticket_number ?? 1;
    const label = booking.group_label ?? (booking.category.name ?? 'Standard');
    return `Ticket ${number} of ${label}`;
};

const statusColor = (status: string): string => {
    switch (status.toLowerCase()) {
        case 'paid':
        case 'valid':
            return 'bg-mint/10 text-mint border-mint/20';
        case 'failed':
            return 'bg-red-100 text-red-600 border-red-200';
        case 'pending':
            return 'bg-tang/10 text-tang border-tang/20';
        default:
            return 'bg-ink/5 text-ink border-ink/20';
    }
};

const formatDateTime = (iso: string | null): string => {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('en-NG', {
        weekday: 'short',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

export default function TicketVerify({
    booking,
    flash,
    event,
}: TicketVerifyPageProps) {
    const { post, processing, errors } = useForm<{
        code: string;
    }>({
        code: booking.code,
    });

    const [checkInStatus, setCheckInStatus] = useState<'idle' | 'success' | 'error'>('idle');
    const [checkInMessage, setCheckInMessage] = useState('');

    const checkIn = async () => {
        setCheckInStatus('idle');
        setCheckInMessage('');

        try {
            await post(`/dashboard/check-in/${booking.code}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setCheckInStatus('success');
                    setCheckInMessage('Guest checked in successfully.');
                },
                onError: () => {
                    setCheckInStatus('error');
                    setCheckInMessage('Check-in failed. Please try again.');
                },
            });
        } catch {
            setCheckInStatus('error');
            setCheckInMessage('Check-in failed. Please try again.');
        }
    };

    const isCheckedIn = booking.is_checked_in;

    return (
        <>
            <Head title={`Ticket ${booking.code} — ${event.title}`} />

            {/* Fiesta brand header gradient */}
            <div className="h-2 w-full bg-[linear-gradient(90deg,#FF3D9A_0_14%,#FFD600_14%_28%,#22B573_28%_42%,#30B5F5_42%_56%,#7B2CBF_56%_70%,#FF7A00_70%_84%,#FF3D9A_84%_100%)]" />

            <div className="min-h-screen bg-cream text-ink">
                <div className="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8 py-8">
                    {/* Header */}
                    <div className="text-center mb-10">
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 text-candy font-display font-bold text-lg hover:text-candy/80 transition"
                        >
                            <span className="text-2xl">🎪</span>
                            {event.title}
                        </Link>
                        <h1 className="mt-3 font-display text-3xl font-bold text-ink leading-tight">
                            Ticket Verification
                        </h1>
                        <p className="mt-2 text-sm text-ink/50">
                            {event.tagline}
                        </p>
                    </div>

                    {flash && (
                        <div className="mb-6 rounded-2xl border border-mint/30 bg-mint/10 px-4 py-3 text-sm font-medium text-mint">
                            {flash}
                        </div>
                    )}

                    {/* Ticket Modal */}
                    <div className="rounded-[2rem] border border-ink/10 bg-white shadow-[0_25px_70px_-25px_rgba(43,27,61,0.15)] overflow-hidden">
                        {/* Top accent gradient */}
                        <div className="h-1.5 bg-[linear-gradient(90deg,#FF3D9A_0_16%,#FFD600_16%_32%,#22B573_32%_48%,#30B5F5_48%_64%,#7B2CBF_64%_80%,#FF7A00_80%_100%)]" />

                        <div className="p-6 sm:p-8">
                            <div className="flex items-center justify-between mb-6">
                                <div>
                                    <h2 className="font-display text-2xl font-bold text-ink tracking-tight">{booking.code}</h2>
                                    <p className="mt-1 text-[10px] font-bold uppercase tracking-[0.2em] text-candy">
                                        Family Fun Fiesta 2026
                                    </p>
                                </div>
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-[0.14em] ${statusColor(booking.status)}`}
                                >
                                    {booking.status.charAt(0).toUpperCase() + booking.status.slice(1)}
                                </span>
                            </div>

                            <dl className="space-y-3">
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Booker
                                    </dt>
                                    <dd className="font-display font-bold text-ink">{booking.booker.name}</dd>
                                </div>

                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Email
                                    </dt>
                                    <dd className="font-sans text-[12px] text-ink truncate max-w-xs">{booking.booker.email}</dd>
                                </div>

                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Attendee
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {booking.attendee_name || booking.booker.name}
                                    </dd>
                                </div>

                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Ticket
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {ticketLabel(booking)}
                                    </dd>
                                </div>

                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Tier
                                    </dt>
                                    <dd className="font-display font-bold text-ink">{booking.category.name ?? 'Standard'}</dd>
                                </div>

                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Status
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {isCheckedIn ? 'Checked In' : 'Valid'}
                                    </dd>
                                </div>

                                {booking.checked_in_at && (
                                    <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                        <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Checked In At
                                        </dt>
                                        <dd className="font-sans text-[12px] text-ink">
                                            {formatDateTime(booking.checked_in_at)}
                                        </dd>
                                    </div>
                                )}
                            </dl>

                            {/* Check-in section */}
                            <div className="mt-8 pt-6 border-t border-ink/10">
                                <h3 className="text-[10px] font-bold uppercase tracking-[0.2em] text-ink/40 mb-4">
                                    Gate Action
                                </h3>

                                {isCheckedIn ? (
                                    <div className="rounded-2xl bg-red-50 border border-red-100 px-4 py-4">
                                        <div className="flex items-center gap-3">
                                            <span className="text-red-600">⚠</span>
                                            <div>
                                                <p className="font-display font-bold text-red-600">Already Checked In</p>
                                                <p className="text-[11px] text-red-500/70">
                                                    This ticket has already been checked in at the gate.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={checkIn}
                                        disabled={processing || checkInStatus === 'success'}
                                        className={`w-full rounded-2xl px-6 py-3.5 text-xs font-bold uppercase tracking-[0.16em] transition shadow-md ${
                                            processing || checkInStatus === 'success'
                                                ? 'bg-ink/20 text-ink/40 border border-ink/10 cursor-not-allowed'
                                                : 'bg-candy text-white border border-transparent shadow-lg shadow-candy/25 hover:bg-[#e62e87] hover:shadow-candy/35 focus:outline-none focus:ring-2 focus:ring-candy/40 focus:ring-offset-2 active:bg-[#e62e87]'
                                        }`}
                                    >
                                        {processing ? (
                                            <>
                                                <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white mr-2" />
                                                Checking in…
                                            </>
                                        ) : (
                                            <>
                                                <svg
                                                    className="h-4 w-4 mr-2"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    strokeWidth="2"
                                                    viewBox="0 0 24 24"
                                                >
                                                    <path
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                        d="M5 13l4 4L19 7"
                                                    />
                                                </svg>
                                                Verify Ticket
                                            </>
                                        )}
                                    </button>
                                )}

                                {checkInMessage && (
                                    <p
                                        className={`mt-3 text-[11px] text-center font-medium ${
                                            checkInStatus === 'success'
                                                ? 'text-mint'
                                                : 'text-red-600'
                                        }`}
                                    >
                                        {checkInMessage}
                                    </p>
                                )}
                            </div>
                        </div>

                        {/* Footer */}
                        <div className="bg-ink/90 rounded-b-[2rem] px-6 sm:p-8">
                            <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 text-xs text-white/60 leading-5">
                                <div>
                                    <p className="font-display font-bold text-white">{event.title}</p>
                                    <p className="mt-0.5">{event.date} · {event.time}</p>
                                    <p className="mt-0.5">{event.venue}</p>
                                </div>
                                <div className="flex gap-4 text-white">
                                    {event.enquiries.map((phone, i) => (
                                        <span key={i} className="flex items-center gap-1">
                                            📞 {phone}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Error messages */}
                    {Object.values(errors).find(Boolean) && (
                        <div className="mt-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-[11px] font-medium text-red-700">
                            {Object.values(errors).find(Boolean)}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
