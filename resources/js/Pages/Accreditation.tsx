import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageLink from '@/Components/PageLink';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { PageProps } from '@/types';
import { ToastContainer, toast } from 'react-toastify';

type Booking = {
    code: string;
    ticket_number: number | null;
    group_label: string | null;
    attendee_name: string | null;
    attendee_email: string | null;
    status: string | null;
    checked_in_at: string | null;
    booker: {
        name: string | null;
        email: string | null;
    };
    category: {
        name: string | null;
    } | null;
};

type RecentCheckIn = {
    code: string;
    ticket_label: string;
    booker_name: string;
    attendee_name: string;
    category: string;
    checked_in_at: string | null;
};

type AccreditationPageProps = PageProps & {
    bookings: {
        data: Booking[];
        links: Array<{ active: boolean; label: string; url: string | null }>;
        total: number;
    };
    recentCheckIns: RecentCheckIn[];
    filters: { search: string };
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            email_verified_at: string;
        };
    };
    status?: string | null;
    error?: string | null;
};

const ticketLabel = (booking: Booking): string => {
    const number = booking.ticket_number ?? 1;
    const label = booking.group_label ?? (booking.category?.name ?? 'Standard');
    return `Ticket ${number} of ${label}`;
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

export default function Accreditation({
    bookings,
    recentCheckIns,
    filters,
    auth,
    status,
    error,
}: AccreditationPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [modalBooking, setModalBooking] = useState<Booking | null>(null);
    const [scannerEnabled, setScannerEnabled] = useState(false);
    const videoRef = useRef<HTMLVideoElement>(null);
    const scannerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const [checkInStatus, setCheckInStatus] = useState<'idle' | 'success' | 'error'>('idle');
    const [checkInMessage, setCheckInMessage] = useState('');

    const { post, processing } = useForm<{
        code: string;
    }>({
        code: '',
    });

    const searchBookers = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            route('accreditation'),
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const clearSearch = () => {
        setSearch('');
        router.get(
            route('accreditation'),
            { search: undefined },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const openScanner = () => {
        setScannerEnabled(true);
    };

    const closeScanner = () => {
        setScannerEnabled(false);
        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }
        if (scannerRef.current) {
            clearTimeout(scannerRef.current);
        }
    };

    const checkInTicket = async (code: string) => {
        setCheckInStatus('idle');
        setCheckInMessage('');

        try {
            await post(route('accreditation.check-in', code), {
                preserveScroll: true,
                onSuccess: () => {
                    setCheckInStatus('success');
                    setCheckInMessage(`Ticket ${code} checked in successfully.`);
                    setModalBooking(null);
                    router.get(route('accreditation'), {}, { preserveState: true, preserveScroll: true });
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

    // Simple QR scanner using the browser's BarcodeDetector API when available,
    // otherwise fall back to camera stream display (staff can read QR visually).
    useEffect(() => {
        if (!scannerEnabled || !videoRef.current) return;

        const startScanner = async () => {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
                });
                videoRef.current!.srcObject = stream;
                videoRef.current!.play();

                if ('BarcodeDetector' in window) {
                    const detector = new (window as any).BarcodeDetector();
                    const scan = async () => {
                        if (!videoRef.current) return;
                        try {
                            const barcodes = await detector.detect(videoRef.current);
                            if (barcodes.length > 0) {
                                const raw = barcodes[0].rawValue;
                                // QR data URLs look like https://app/t/CODE or just CODE
                                const match = raw?.match(/\/t\/([A-Za-z0-9_-]+)/);
                                const code = match ? match[1] : raw;
                                if (code) {
                                    closeScanner();
                                    // Find the booking and open modal
                                    const booking = bookings.data.find((b) => b.code === code);
                                    if (booking) {
                                        setModalBooking(booking);
                                    } else {
                                        toast.error(`Ticket ${code} not found in current search results.`);
                                    }
                                }
                            }
                        } catch {
                            // ignore scan errors
                        }
                        scannerRef.current = setTimeout(scan, 1000);
                    };
                    scan();
                } else {
                    toast.info(
                        'BarcodeDetector not supported in this browser. Show the QR code to the camera and read the URL manually, then search by ticket code.'
                    );
                }
            } catch {
                toast.error('Could not access the camera. Please use manual search instead.');
                setScannerEnabled(false);
            }
        };

        startScanner();

        return () => closeScanner();
    }, [scannerEnabled, bookings.data]);

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-candy text-white font-display font-bold text-lg shadow-lg shadow-candy/30">
                        AI
                    </div>
                    <div>
                        <h2 className="font-display text-xl font-bold text-ink">Accredit Interactive</h2>
                        <p className="text-xs text-ink/50">Staff check-in &amp; ticket verification</p>
                    </div>
                </div>
            }
        >
            <Head title="Accreditation" />
            <ToastContainer position="top-center" theme="colored" limit={3} />

            <div className="py-8">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    {status && (
                        <div role="status" className="mb-6 rounded-2xl border border-mint/30 bg-mint/10 px-4 py-3 text-sm font-medium text-mint">
                            {status}
                        </div>
                    )}
                    {error && (
                        <div role="alert" className="mb-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                            {error}
                        </div>
                    )}

                    {/* Search + Scanner header */}
                    <div className="mb-8 rounded-2xl border border-ink/10 bg-white p-6 sm:p-8 shadow-sm">
                        <div className="flex flex-col lg:flex-row lg:items-center gap-4">
                            <form onSubmit={searchBookers} className="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                                <div className="relative flex-1">
                                    <label className="sr-only" htmlFor="accreditation-search">
                                        Search booker name or email
                                    </label>
                                    <input
                                        id="accreditation-search"
                                        type="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Search booker name or email…"
                                        className="w-full rounded-xl border border-ink/10 bg-white px-4 py-3 text-[15px] text-ink shadow-sm focus:ring-4 focus:ring-candy/15 focus:border-candy outline-none"
                                    />
                                    {search && (
                                        <button
                                            type="button"
                                            onClick={clearSearch}
                                            className="absolute right-2 top-2 rounded-lg p-1.5 text-ink/40 hover:text-ink transition"
                                        >
                                            ×
                                        </button>
                                    )}
                                </div>
                                <button
                                    type="submit"
                                    className="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-lg transition hover:-translate-y-0.5 bg-candy hover:bg-[#e62e87]"
                                >
                                    Search
                                </button>
                            </form>

                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={openScanner}
                                    disabled={scannerEnabled}
                                    className="flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold uppercase tracking-[0.12em] text-white shadow-md transition disabled:opacity-40 disabled:hover:bg-candy bg-candy hover:bg-[#e62e87]"
                                >
                                    <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                        <path d="M21 21l-6-6m2-4a7 7 0 11-14 0 7 7 0 0114 0Z" />
                                    </svg>
                                    Live scanner
                                </button>
                            </div>
                        </div>

                        {scannerEnabled && (
                            <div className="mt-4 flex flex-col items-center gap-3">
                                <div className="relative w-full max-w-md rounded-xl border-2 border-ink/20 overflow-hidden bg-black">
                                    <video
                                        ref={videoRef}
                                        autoPlay
                                        playsInline
                                        className="w-full h-auto"
                                        aria-label="Live camera feed for QR scanning"
                                    />
                                    <div className="absolute inset-0 flex items-center justify-center text-white">
                                        <p className="font-semibold">Point camera at a QR code</p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={closeScanner}
                                    className="rounded-xl px-4 py-2 text-xs font-bold uppercase tracking-[0.12em] text-red-600 border border-red-200 bg-red-50 transition hover:bg-red-100"
                                >
                                    Close scanner
                                </button>
                            </div>
                        )}
                    </div>

                    {/* Search results */}
                    <div className="grid lg:grid-cols-[1fr_320px] gap-8">
                        <div>
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="font-display text-lg font-bold text-ink">
                                    Results ({bookings.total})
                                </h3>
                                {bookings.total === 0 && search && (
                                    <p className="text-sm text-ink/50">No tickets found for this booker.</p>
                                )}
                            </div>

                            <div className="space-y-3">
                                {bookings.data.map((booking) => {
                                    const isCheckedIn = Boolean(booking.checked_in_at);
                                    return (
                                        <div
                                            key={booking.code}
                                            className={`rounded-xl border p-4 transition ${isCheckedIn ? 'border-mint/20 bg-mint/5' : 'border-ink/10 bg-white hover:border-ink/20 hover:shadow-md cursor-pointer group'}`}
                                            onClick={() => setModalBooking(booking)}
                                        >
                                            <div className="flex items-center justify-between mb-2">
                                                <p className="font-display font-bold text-ink">{booking.code}</p>
                                                {isCheckedIn ? (
                                                    <span className="rounded-full px-2 py-0.5 text-[10px] font-bold text-mint bg-mint/10">
                                                        Checked in
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full px-2 py-0.5 text-[10px] font-bold text-ink bg-ink/5">
                                                        Valid
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-sm font-medium text-ink mb-1">
                                                {booking.booker?.name ?? 'Unknown booker'}
                                            </p>
                                            <p className="text-xs text-ink/50 truncate max-w-xs">
                                                {booking.booker?.email ?? 'No email'}
                                            </p>
                                            <p className="mt-1 text-xs font-semibold text-candy">
                                                {ticketLabel(booking)}
                                            </p>
                                            {booking.attendee_name && (
                                                <p className="mt-0.5 text-xs text-ink/60">
                                                    Attendee: {booking.attendee_name}
                                                </p>
                                            )}
                                            <p className="mt-1 text-xs text-ink/40">
                                                {booking.category?.name ?? 'Standard'}
                                            </p>
                                        </div>
                                    );
                                })}

                                {bookings.data.length === 0 && (
                                    <div className="rounded-2xl border border-dashed border-ink/20 bg-white/70 px-6 py-14 text-center">
                                        <p className="font-display text-lg font-semibold text-ink">
                                            No tickets found
                                        </p>
                                        <p className="mt-2 text-sm leading-6 text-ink/55">
                                            Search by booker name or email to find their tickets across all orders.
                                        </p>
                                    </div>
                                )}
                            </div>

                            <div className="mt-6 px-4">
                                <PageLink links={bookings.links} />
                            </div>
                        </div>

                        {/* Recent check-ins */}
                        <div className="lg:col-span-1">
                            <div className="rounded-2xl border border-ink/10 bg-white p-6 shadow-sm sticky lg:top-24">
                                <h3 className="font-display text-lg font-bold text-ink mb-4">
                                    Recent check-ins
                                </h3>
                                <div className="space-y-3">
                                    {recentCheckIns.length === 0 ? (
                                        <p className="text-sm text-ink/50 text-center py-4">
                                            No recent check-ins.
                                        </p>
                                    ) : (
                                        recentCheckIns.map((checkIn) => (
                                            <div
                                                key={`${checkIn.code}-${checkIn.checked_in_at}`}
                                                className="p-3 rounded-xl border border-ink/5 bg-ink/2"
                                            >
                                                <p className="text-sm font-semibold text-ink">
                                                    {checkIn.attendee_name || checkIn.booker_name}
                                                </p>
                                                <p className="text-xs font-bold text-candy">
                                                    {checkIn.ticket_label}
                                                </p>
                                                <p className="text-xs text-ink/50">
                                                    {checkIn.booker_name} · {formatDateTime(checkIn.checked_in_at)}
                                                </p>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Ticket check-in modal */}
            {modalBooking && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/60 backdrop-blur-sm" role="dialog" aria-modal="true">
                    <div className="relative w-full max-w-md rounded-[2rem] border border-ink/10 bg-white shadow-[0_25px_70px_-25px_rgba(43,27,61,0.25)] overflow-hidden">
                        <div className="p-6 sm:p-8">
                            <div className="flex items-center justify-between mb-6">
                                <h2 className="font-display text-xl font-bold text-ink">
                                    {modalBooking.code}
                                </h2>
                                <button
                                    type="button"
                                    onClick={() => setModalBooking(null)}
                                    className="rounded-lg p-2 text-ink/40 hover:text-ink hover:bg-ink/5 transition"
                                    aria-label="Close"
                                >
                                    <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                        <path d="M6 6l12 12M12 6l-12 12" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                            </div>

                            <dl className="space-y-3 mb-6">
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Booker
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {modalBooking.booker?.name ?? 'Unknown'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Email
                                    </dt>
                                    <dd className="font-sans text-[12px] text-ink truncate max-w-xs">
                                        {modalBooking.booker?.email ?? 'No email'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Attendee
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {modalBooking.attendee_name ?? modalBooking.booker?.name ?? '—'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Ticket
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {ticketLabel(modalBooking)}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3 bg-ink/5 rounded-2xl">
                                    <dt className="text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40">
                                        Status
                                    </dt>
                                    <dd className="font-display font-bold text-ink">
                                        {Boolean(modalBooking.checked_in_at) ? 'Checked In' : 'Valid'}
                                    </dd>
                                </div>
                            </dl>

                            {Boolean(modalBooking.checked_in_at) ? (
                                <div className="rounded-2xl bg-red-50 border border-red-100 px-4 py-4">
                                    <div className="flex items-center gap-3">
                                        <span className="text-red-600">⚠</span>
                                        <div>
                                            <p className="font-display font-bold text-red-600">Already Checked In</p>
                                            <p className="text-[11px] text-red-500/70">
                                                {formatDateTime(modalBooking.checked_in_at)}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => checkInTicket(modalBooking.code)}
                                    disabled={processing}
                                    className={`w-full rounded-2xl px-6 py-3.5 text-xs font-bold uppercase tracking-[0.16em] transition shadow-md ${
                                        processing
                                            ? 'bg-ink/20 text-ink/40 border border-ink/10 cursor-not-allowed'
                                            : 'bg-candy text-white border border-transparent shadow-lg shadow-candy/25 hover:bg-[#e62e87] hover:shadow-candy/35 focus:outline-none focus:ring-2 focus:ring-candy/40 focus:ring-offset-2 active:bg-[#e62e87]'
                                    }`}
                                >
                                    {processing ? (
                                        <>
                                            <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white mr-2" />
                                            Verifying…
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
                                        checkInStatus === 'success' ? 'text-mint' : 'text-red-600'
                                    }`}
                                >
                                    {checkInMessage}
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
