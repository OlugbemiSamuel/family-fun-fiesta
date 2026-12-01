import CheckoutForm from '@/Components/CheckoutForm';
import FiestaLayout from '@/Components/FiestaLayout';
import {
    DEFAULT_EVENT,
    assetUrl,
    categoryAdmissionsPerTicket,
    categoryImage,
    categoryIsGroup,
    categoryRemaining,
    categorySlug,
    formatNaira,
} from '@/lib/fiesta';
import type { FiestaBookingCount, FiestaCategory, FiestaEvent, FiestaCheckoutFormData } from '@/types/fiesta';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ChangeEvent, FormEvent, ReactNode } from 'react';
import { ToastContainer, toast } from 'react-toastify';

type TicketProps = {
    status?: string;
    categories?: FiestaCategory[];
    bookings?: FiestaBookingCount[];
    event?: Partial<FiestaEvent> | null;
};

type Accent = {
    ring: string;
    button: string;
    softButton: string;
    chip: string;
    text: string;
    border: string;
    gradient: string;
};

const ACCENTS: Record<'pink' | 'orange' | 'green', Accent> = {
    pink: {
        ring: 'ring-candy',
        button: 'bg-candy hover:bg-[#e62e87]',
        softButton: 'bg-candy/10 text-candy hover:bg-candy/20',
        chip: 'bg-candy/10 text-candy',
        text: 'text-candy',
        border: 'border-candy/20',
        gradient: 'from-candy to-[#ff8bc1]',
    },
    orange: {
        ring: 'ring-tang',
        button: 'bg-tang hover:bg-[#e66d00]',
        softButton: 'bg-tang/10 text-tang hover:bg-tang/20',
        chip: 'bg-tang/10 text-tang',
        text: 'text-tang',
        border: 'border-tang/20',
        gradient: 'from-tang to-[#ffb15c]',
    },
    green: {
        ring: 'ring-mint',
        button: 'bg-mint hover:bg-[#189a5f]',
        softButton: 'bg-mint/10 text-mint hover:bg-mint/20',
        chip: 'bg-mint/10 text-mint',
        text: 'text-mint',
        border: 'border-mint/20',
        gradient: 'from-mint to-[#5cdf9f]',
    },
};

const EVENT_FALLBACK: FiestaEvent = {
    ...DEFAULT_EVENT,
    date: 'Saturday, December 26, 2026',
    time: '12PM – 7PM',
    venue: 'The Darlington Hall',
    address: 'Plot CDE Industrial Crescent, Off Town Planning Way, Ilupeju, Lagos.',
};

function mergeEvent(event?: Partial<FiestaEvent> | null): FiestaEvent {
    return {
        ...EVENT_FALLBACK,
        ...(event ?? {}),
        images: event?.images?.length ? event.images : EVENT_FALLBACK.images,
        enquiries: event?.enquiries?.length ? event.enquiries : EVENT_FALLBACK.enquiries,
    };
}

function accentFor(category: FiestaCategory): Accent {
    const slug = categorySlug(category);

    if (slug.includes('group-of-3') || slug.includes('group of 3')) return ACCENTS.orange;
    if (slug.includes('group-of-5') || slug.includes('group of 5')) return ACCENTS.green;

    return ACCENTS.pink;
}

function ticketDescription(category: FiestaCategory): string | undefined {
    if (category.description && /\b(?:one|single)\s+qr(?:\s+code)?\b/i.test(category.description)) {
        return `${categoryAdmissionsPerTicket(category)} guest admissions, each with a unique QR pass.`;
    }

    return category.description ?? undefined;
}

function TicketImage({
    src,
    fallback,
    alt,
    className,
    priority = false,
}: {
    src: string;
    fallback: string;
    alt: string;
    className?: string;
    priority?: boolean;
}) {
    const [currentSrc, setCurrentSrc] = useState(src);

    useEffect(() => {
        setCurrentSrc(src);
    }, [src]);

    return (
        <img
            src={currentSrc}
            alt={alt}
            loading={priority ? 'eager' : 'lazy'}
            fetchPriority={priority ? 'high' : 'auto'}
            decoding="async"
            className={className}
            onError={() => {
                if (currentSrc !== fallback) setCurrentSrc(fallback);
            }}
        />
    );
}

function QuantityButton({
    label,
    onClick,
    disabled,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled: boolean;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            className="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-ink shadow-sm ring-1 ring-ink/10 transition hover:bg-ink hover:text-white disabled:cursor-not-allowed disabled:opacity-35 disabled:hover:bg-white disabled:hover:text-ink"
        >
            {children}
        </button>
    );
}

const Ticket = ({ status, categories = [], bookings = [], event }: TicketProps) => {
    const details = mergeEvent(event);
    const [quantities, setQuantities] = useState<Record<number, number>>({});
    const [isCheckout, setCheckout] = useState(false);
    const [collectAttendeeDetails, setCollectAttendeeDetails] = useState(false);

    const { data, setData, post, processing, errors, transform } = useForm<FiestaCheckoutFormData>({
        firstname: '',
        lastname: '',
        email: '',
        phone: '',
        quantity: 1,
        category_id: '',
        tickets: [],
        amount: 0,
        coupon: '',
        invitees: [],
        collect_attendee_details: false,
        attendees: [],
    });

    const selectedCategory = categories.find((category) => (quantities[category.id] ?? 0) > 0) ?? null;
    const selectedQuantity = selectedCategory ? quantities[selectedCategory.id] ?? 0 : 0;
    const totalAmount = selectedCategory ? Math.round(Number(selectedCategory.amount) * selectedQuantity) : 0;
    const totalTickets = selectedQuantity;
    const admissionsPerTicket = categoryAdmissionsPerTicket(selectedCategory);
    const isGroupTier = categoryIsGroup(selectedCategory);
    // Every admission gets its own unique QR: Standard 1, Group of 3 = 4,
    // Group of 5 = 6, multiplied by the number of tickets bought.
    const totalAdmits = admissionsPerTicket * selectedQuantity;

    // The booker is always attendee #1, so only (totalAdmits - 1) extra forms
    // are shown — the buyer never has to re-enter their own name/email.
    const additionalAttendeesNeeded = Math.max(0, totalAdmits - 1);

    // One attendee form per unique QR when the toggle is on. Index 0 is the booker.
    const attendeesCount = data.attendees.length;
    const needsMoreAttendees = collectAttendeeDetails && attendeesCount < totalAdmits;
    const hasTooManyAttendees = collectAttendeeDetails && attendeesCount > totalAdmits;

    transform((form) => ({
        ...form,
        tickets: selectedCategory && selectedQuantity > 0
            ? [{ total: selectedQuantity, model: selectedCategory }]
            : [],
        category_id: selectedCategory ? String(selectedCategory.id) : '',
        quantity: selectedQuantity,
        amount: totalAmount,
        collect_attendee_details: collectAttendeeDetails,
        attendees: collectAttendeeDetails ? data.attendees.slice(0, totalAdmits) : [],
    }));

    useEffect(() => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }, [isCheckout]);

    // Sync attendee count with the number of unique QRs when toggle is on.
    // Index 0 stays as the booker; extra slots are empty guest forms.
    useEffect(() => {
        if (!collectAttendeeDetails) return;

        if (attendeesCount < totalAdmits) {
            const next = [...data.attendees];
            // Make sure the booker is always attendee #1
            if (next.length === 0) {
                next.push({
                    name: (data.firstname + ' ' + data.lastname).trim(),
                    email: data.email,
                });
            } else {
                next[0] = {
                    name: (data.firstname + ' ' + data.lastname).trim() || next[0]?.name,
                    email: data.email || next[0]?.email,
                };
            }
            while (next.length < totalAdmits) {
                next.push({ name: '', email: '' });
            }
            setData((prev) => ({ ...prev, attendees: next }));
        } else if (attendeesCount > totalAdmits) {
            setData((prev) => ({ ...prev, attendees: data.attendees.slice(0, totalAdmits) }));
        }
    }, [totalAdmits, collectAttendeeDetails, attendeesCount, data.firstname, data.lastname, data.email]);

    const increment = (category: FiestaCategory) => {
        const currentQuantity = quantities[category.id] ?? 0;
        const remaining = categoryRemaining(category, bookings);

        if (selectedCategory && selectedCategory.id !== category.id) {
            toast.info('One ticket type per order. Remove your current selection first.');
            return;
        }

        if (remaining !== null && currentQuantity >= remaining) {
            toast.warn(`${category.name} is sold out.`);
            return;
        }

        setQuantities((current) => ({ ...current, [category.id]: currentQuantity + 1 }));
    };

    const decrement = (category: FiestaCategory) => {
        const currentQuantity = quantities[category.id] ?? 0;

        if (currentQuantity <= 0) return;

        setQuantities((current) => {
            const next = { ...current };

            if (currentQuantity <= 1) {
                delete next[category.id];
            } else {
                next[category.id] = currentQuantity - 1;
            }

            return next;
        });
    };

    const clearSelection = () => {
        setQuantities({});
        setCollectAttendeeDetails(false);
        setData((prev) => ({ ...prev, attendees: [], collect_attendee_details: false }));
    };

    const onChange = (event: ChangeEvent<HTMLInputElement>) => {
        const { name, value } = event.target;

        setData((previous) => ({ ...previous, [name]: value } as FiestaCheckoutFormData));
    };

    const onAttendeeChange = (index: number, field: 'name' | 'email', value: string) => {
        setData((prev) => {
            const next = [...prev.attendees];
            next[index] = { ...next[index], [field]: value };
            return { ...prev, attendees: next };
        });
    };

    const onToggleAttendeeDetails = () => {
        setCollectAttendeeDetails((prev) => {
            const next = !prev;
            if (next) {
                // One form per unique QR in the order. Index 0 is always the booker.
                const bookerName = (data.firstname + ' ' + data.lastname).trim();
                const nextAttendees = [
                    { name: bookerName, email: data.email },
                    ...data.attendees.slice(1),
                ];
                while (nextAttendees.length < totalAdmits) {
                    nextAttendees.push({ name: '', email: '' });
                }
                setData((p) => ({ ...p, attendees: nextAttendees.slice(0, totalAdmits), collect_attendee_details: true }));
            } else {
                setData((p) => ({ ...p, attendees: [], collect_attendee_details: false }));
            }
            return next;
        });
    };

    const onAddAttendee = () => {
        if (data.attendees.length < totalAdmits) {
            setData((prev) => ({
                ...prev,
                attendees: [...prev.attendees, { name: '', email: '' }],
            }));
        }
    };

    const onRemoveAttendee = (index: number) => {
        setData((prev) => ({
            ...prev,
            attendees: prev.attendees.filter((_, i) => i !== index),
        }));
    };

    const onContinue = () => {
        if (!selectedCategory || selectedQuantity < 1) {
            toast.warn('Choose a ticket type and quantity to continue.');
            return;
        }

        if (collectAttendeeDetails && data.attendees.length < totalAdmits) {
            toast.warn(`Please enter details for all ${totalAdmits} guests in your order.`);
            return;
        }

        setCheckout(true);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!selectedCategory || selectedQuantity < 1) {
            toast.error('Your ticket selection has expired. Please choose a ticket again.');
            setCheckout(false);
            return;
        }

        if (collectAttendeeDetails && data.attendees.length < totalAdmits) {
            toast.error('Please complete attendee details before continuing.');
            setCheckout(false);
            return;
        }

        post('/bookings', {
            preserveScroll: true,
            onError: (formErrors) => {
                const message = Object.values(formErrors).find(Boolean);

                toast.error(typeof message === 'string' ? message : 'We could not start checkout. Please check your details and try again.');
            },
        });
    };

    const firstError = Object.values(errors).find(Boolean);
    const checkoutError = typeof firstError === 'string' ? firstError : null;

    if (isCheckout && selectedCategory) {
        const accent = accentFor(selectedCategory);
        const ticketImage = categoryImage(selectedCategory);

        return (
            <FiestaLayout event={details}>
                <Head title={`Checkout — ${details.title}`} />
                <ToastContainer position="top-center" theme="colored" limit={2} />

                <section className="relative overflow-hidden px-4 py-8 md:py-12">
                    <div className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_8%_0%,rgba(255,61,154,0.14),transparent_30%),radial-gradient(circle_at_92%_8%,rgba(255,214,0,0.18),transparent_28%),radial-gradient(circle_at_50%_100%,rgba(48,181,245,0.12),transparent_36%)]" />

                    <div className="mx-auto max-w-7xl">
                        <button
                            type="button"
                            onClick={() => setCheckout(false)}
                            className="inline-flex items-center gap-2 rounded-full border border-ink/10 bg-white px-4 py-2 text-sm font-semibold text-ink/70 shadow-sm transition hover:border-ink/20 hover:text-ink"
                        >
                            <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <path d="m15 18-6-6 6-6" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                            Back to tickets
                        </button>

                        <div className="mt-5 flex flex-wrap items-center gap-2 text-xs font-semibold text-ink/40">
                            <span className="inline-flex items-center gap-2 text-mint">
                                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-mint text-[10px] text-white">✓</span>
                                Tickets
                            </span>
                            <span className="h-px w-8 bg-ink/15" />
                            <span className="inline-flex items-center gap-2 text-candy">
                                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-candy text-[10px] text-white">2</span>
                                Your details
                            </span>
                            <span className="h-px w-8 bg-ink/15" />
                            <span className="inline-flex items-center gap-2">
                                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-ink/10 text-[10px] text-ink/50">3</span>
                                Payment
                            </span>
                        </div>

                        <div className="mt-7 grid items-start gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(320px,0.75fr)]">
                            <div className="relative overflow-hidden rounded-[1.75rem] border border-ink/10 bg-white p-5 shadow-[0_20px_70px_-30px_rgba(43,27,61,0.25)] sm:p-7 md:p-9">
                                <div className="absolute inset-x-0 top-0 h-1.5 bg-[linear-gradient(90deg,#FF3D9A_0_16%,#FFD600_16%_32%,#22B573_32%_48%,#30B5F5_48%_64%,#7B2CBF_64%_80%,#FF7A00_80%_100%)]" />

                                {checkoutError ? (
                                    <div role="alert" className="mb-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                                        {checkoutError}
                                    </div>
                                ) : null}

                                <form id="checkout-form" onSubmit={submit}>
                                    <CheckoutForm
                                        data={data}
                                        errors={errors as Record<string, string>}
                                        onChange={onChange}
                                        onAttendeeChange={onAttendeeChange}
                                        onToggleAttendeeDetails={onToggleAttendeeDetails}
                                        onAddAttendee={onAddAttendee}
                                        onRemoveAttendee={onRemoveAttendee}
                                        admits={admissionsPerTicket}
                                        totalTickets={totalTickets}
                                        totalAdmissions={totalAdmits}
                                        isGroupTier={isGroupTier}
                                        collectAttendeeDetails={collectAttendeeDetails}
                                    />

                                    <button
                                        type="submit"
                                        disabled={processing || needsMoreAttendees || hasTooManyAttendees}
                                        className={`mt-8 flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-4 text-sm font-bold text-white shadow-lg transition disabled:cursor-wait disabled:opacity-60 lg:hidden ${accent.button}`}
                                    >
                                        {processing ? (
                                            <>
                                                <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                                                Redirecting to Paystack…
                                            </>
                                        ) : (
                                            <>Pay {formatNaira(totalAmount)} securely</>
                                        )}
                                    </button>
                                </form>
                            </div>

                            <aside className="h-fit rounded-[1.75rem] border border-ink/10 bg-white p-5 shadow-[0_20px_70px_-30px_rgba(43,27,61,0.25)] sm:p-6 lg:sticky lg:top-24">
                                <div className="flex items-center justify-between gap-3">
                                    <h2 className="font-display text-xl font-semibold text-ink">Order summary</h2>
                                    <span className="rounded-full bg-mint/10 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.14em] text-mint">
                                        Reserved
                                    </span>
                                </div>

                                <div className="mt-5 flex gap-3 rounded-2xl bg-cream p-3">
                                    <TicketImage
                                        src={ticketImage}
                                        fallback={assetUrl('images/2026/tickets/standard-optimized.jpg')}
                                        alt={`${selectedCategory.name} ticket`}
                                        className="h-20 w-28 shrink-0 rounded-xl object-cover ring-1 ring-ink/10"
                                    />
                                    <div className="min-w-0">
                                        <p className="font-display text-lg font-semibold leading-tight text-ink">{selectedCategory.name}</p>
                                        <p className="mt-1 text-xs font-semibold text-candy">
                                            Admits {totalAdmits} {totalAdmits === 1 ? 'person' : 'people'}
                                        </p>
                                        <p className="mt-2 text-sm font-semibold text-ink">
                                            {selectedQuantity} × {formatNaira(selectedCategory.amount)}
                                        </p>
                                    </div>
                                </div>

                                <div className="mt-3 flex items-center gap-2 rounded-2xl border border-mint/15 bg-mint/5 px-3 py-2 text-[11px] font-semibold text-mint">
                                    <svg viewBox="0 0 24 24" className="h-4 w-4 shrink-0" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                        <rect x="3" y="3" width="7" height="7" rx="1" />
                                        <rect x="14" y="3" width="7" height="7" rx="1" />
                                        <rect x="3" y="14" width="7" height="7" rx="1" />
                                        <path d="M14 14h3v3h-3zM20 14h1M14 20h1M20 20h1" strokeLinecap="round" />
                                    </svg>
                                    {collectAttendeeDetails
                                        ? 'Each attendee gets one single-page PDF with their unique QR'
                                        : 'One PDF per ticket, with one page per admission'}
                                </div>

                                <dl className="mt-5 space-y-3 text-sm">
                                    <div className="flex items-center justify-between text-ink/60">
                                        <dt>Subtotal</dt>
                                        <dd>{formatNaira(totalAmount)}</dd>
                                    </div>
                                    <div className="flex items-center justify-between text-ink/60">
                                        <dt>Service fee</dt>
                                        <dd className="text-mint">Included</dd>
                                    </div>
                                    <div className="flex items-center justify-between border-t border-ink/10 pt-3">
                                        <dt className="font-semibold text-ink">Total</dt>
                                        <dd className="font-display text-2xl font-semibold text-ink">{formatNaira(totalAmount)}</dd>
                                    </div>
                                </dl>

                                <button
                                    type="submit"
                                    form="checkout-form"
                                    disabled={processing || needsMoreAttendees || hasTooManyAttendees}
                                    className={`mt-5 hidden w-full items-center justify-center gap-2 rounded-2xl px-5 py-4 text-sm font-bold text-white shadow-lg transition disabled:cursor-wait disabled:opacity-60 lg:flex ${accent.button}`}
                                >
                                    {processing ? (
                                        <>
                                            <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                                            Redirecting to Paystack…
                                        </>
                                    ) : (
                                        <>
                                            <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                                <rect x="5" y="10" width="14" height="10" rx="2" />
                                                <path d="M8 10V7a4 4 0 0 1 8 0v3" strokeLinecap="round" />
                                            </svg>
                                            Pay {formatNaira(totalAmount)} securely
                                        </>
                                    )}
                                </button>

                                <div className="mt-5 rounded-2xl bg-ink p-4 text-white">
                                    <p className="text-[10px] font-bold uppercase tracking-[0.16em] text-sun">Your day</p>
                                    <p className="mt-2 font-display text-base font-semibold">{details.date}</p>
                                    <p className="text-sm text-white/60">{details.time}</p>
                                    <p className="mt-2 text-sm font-semibold">{details.venue}</p>
                                    <p className="text-xs leading-5 text-white/55">{details.address}</p>
                                </div>

                                <p className="mt-4 text-center text-[11px] leading-5 text-ink/45">
                                    You&apos;ll be redirected to Paystack to pay securely. Your ticket PDF(s) are emailed after successful payment.
                                </p>
                            </aside>
                        </div>
                    </div>
                </section>
            </FiestaLayout>
        );
    }

    return (
        <FiestaLayout event={details}>
            <Head title={`Tickets — ${details.title}`} />
            <ToastContainer position="top-center" theme="colored" limit={2} />

            <section id="tickets" className="relative scroll-mt-24 overflow-hidden px-4 pb-24 pt-8 md:pb-16 md:pt-12">
                <div className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_10%_0%,rgba(255,61,154,0.12),transparent_32%),radial-gradient(circle_at_90%_10%,rgba(48,181,245,0.16),transparent_34%),radial-gradient(circle_at_50%_100%,rgba(255,214,0,0.14),transparent_40%)]" />

                <div className="mx-auto max-w-7xl">
                    <header className="mx-auto max-w-2xl text-center">
                        <p className="text-[11px] font-bold uppercase tracking-[0.22em] text-candy">Tickets</p>
                        <h1 className="mt-3 font-display text-4xl font-semibold leading-[1.02] tracking-tight text-ink sm:text-5xl lg:text-6xl">
                            Pick your ticket
                        </h1>
                        <p className="mx-auto mt-4 max-w-xl text-sm leading-6 text-ink/55 sm:text-base">
                            Choose one ticket type per order for your group. Once payment is confirmed, your ticket
                            PDF(s) will be emailed to you, with a separate unique QR pass for every admitted guest.
                        </p>
                        <div className="mt-5 inline-flex items-center gap-2 rounded-full border border-ink/10 bg-white px-4 py-2 text-xs font-semibold text-ink/55 shadow-sm">
                            <span className="h-2 w-2 rounded-full bg-mint" />
                            All prices in NGN · Secure checkout
                        </div>

                        {status ? (
                            <div className="mx-auto mt-5 max-w-md rounded-2xl border border-mint/20 bg-mint/10 px-4 py-3 text-sm font-medium text-mint">
                                {status}
                            </div>
                        ) : null}
                    </header>

                    <div className="mt-10 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                        <div>
                            {categories.length === 0 ? (
                                <div className="rounded-3xl border border-dashed border-ink/20 bg-white/70 px-6 py-14 text-center">
                                    <p className="font-display text-2xl font-semibold text-ink">Tickets are not available right now.</p>
                                    <p className="mx-auto mt-2 max-w-md text-sm leading-6 text-ink/55">
                                        Please check back soon or call the team for table reservations and group bookings.
                                    </p>
                                    <a
                                        href="/reserve"
                                        className="mt-6 inline-flex rounded-full bg-ink px-5 py-3 text-sm font-semibold text-white transition hover:bg-royal"
                                    >
                                        Contact the team
                                    </a>
                                </div>
                            ) : (
                                <div className="grid gap-5 md:grid-cols-2">
                                    {categories.map((category, index) => {
                                        const quantity = quantities[category.id] ?? 0;
                                        const selected = quantity > 0;
                                        const accent = accentFor(category);
                                        const remaining = categoryRemaining(category, bookings);
                                        const soldOut = remaining === 0;
                                        const atLimit = remaining !== null && quantity >= remaining;
                                        const image = categoryImage(category);

                                        return (
                                            <article
                                                key={category.id}
                                                className={`group relative flex flex-col overflow-hidden rounded-[1.75rem] border bg-white transition duration-300 ${
                                                    selected
                                                        ? `border-transparent shadow-[0_25px_70px_-25px_rgba(43,27,61,0.45)] ring-4 ring-offset-4 ring-offset-cream ${accent.ring}`
                                                        : 'border-ink/10 shadow-[0_18px_50px_-30px_rgba(43,27,61,0.28)] hover:-translate-y-1 hover:shadow-[0_25px_70px_-25px_rgba(43,27,61,0.35)]'
                                                }`}
                                            >
                                                <div className="relative aspect-[2/1] overflow-hidden bg-ink/5">
                                                    <TicketImage
                                                        src={image}
                                                        fallback={assetUrl('images/2026/tickets/standard-optimized.jpg')}
                                                        alt={`${category.name} ticket artwork`}
                                                        className={`h-full w-full object-cover transition duration-700 ${selected ? 'scale-105' : 'group-hover:scale-105'}`}
                                                        priority={index === 0}
                                                    />
                                                    {soldOut ? (
                                                        <div className="absolute inset-0 flex items-center justify-center bg-ink/70 backdrop-blur-[2px]">
                                                            <span className="rounded-full bg-white px-5 py-2 text-sm font-bold uppercase tracking-[0.14em] text-ink">
                                                                Sold out
                                                            </span>
                                                        </div>
                                                    ) : null}
                                                </div>

                                                <div className="flex flex-1 flex-col p-5 sm:p-6">
                                                    <div className="min-w-0">
                                                        <h3 className="font-display text-2xl font-semibold leading-tight text-ink">
                                                            {category.name}
                                                        </h3>
                                                        <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                                            <span className="rounded-full bg-ink/5 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ink/55">
                                                                Admits {categoryAdmissionsPerTicket(category)}
                                                                {categoryIsGroup(category) ? ' (includes bonus adult)' : ''}
                                                            </span>
                                                            {Number(category.admits ?? 1) >= 5 ? (
                                                                <span className="rounded-full bg-sun/25 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.1em] text-ink/70">
                                                                    Best value
                                                                </span>
                                                            ) : null}
                                                            {selected ? (
                                                                <span className={`rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.1em] ${accent.chip}`}>
                                                                    In your order
                                                                </span>
                                                            ) : null}
                                                            {ticketDescription(category) ? (
                                                                <p className="mt-2.5 text-sm leading-6 text-ink/55">
                                                                    {ticketDescription(category)}
                                                                </p>
                                                            ) : null}
                                                        </div>

                                                        <div className="mt-4 flex items-start justify-between gap-4 border-t border-ink/5 pt-4">
                                                            <div>
                                                                <p className="font-display text-3xl font-semibold leading-none text-ink">{formatNaira(category.amount)}</p>
                                                                <p className="mt-1.5 text-[11px] font-medium uppercase tracking-[0.12em] text-ink/40">per ticket</p>
                                                            </div>
                                                            {remaining !== null ? (
                                                                <span className={`rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-[0.1em] ${soldOut ? 'bg-red-50 text-red-500' : remaining <= 25 ? 'bg-tang/10 text-tang' : `${accent.chip}`}`}>
                                                                    {soldOut ? 'Sold out' : remaining <= 25 ? `Only ${remaining} left` : 'Available'}
                                                                </span>
                                                            ) : (
                                                                <span className={`rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-[0.1em] ${accent.chip}`}>
                                                                    Available
                                                                </span>
                                                            )}
                                                        </div>

                                                        <div className="mt-5 flex items-center justify-between gap-3 rounded-2xl bg-cream p-2">
                                                            <QuantityButton
                                                                label={`Remove one ${category.name} ticket`}
                                                                onClick={() => decrement(category)}
                                                                disabled={quantity <= 0 || soldOut}
                                                            >
                                                                <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                                                    <path d="M5 12h14" strokeLinecap="round" />
                                                                </svg>
                                                            </QuantityButton>

                                                            <div className="text-center">
                                                                <p className="text-[9px] font-bold uppercase tracking-[0.18em] text-ink/35">Quantity</p>
                                                                <p aria-live="polite" className="font-display text-xl font-semibold leading-tight text-ink">{quantity}</p>
                                                            </div>

                                                            <QuantityButton
                                                                label={`Add one ${category.name} ticket`}
                                                                onClick={() => increment(category)}
                                                                disabled={soldOut || atLimit}
                                                            >
                                                                <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                                                    <path d="M12 5v14M5 12h14" strokeLinecap="round" />
                                                                </svg>
                                                            </QuantityButton>
                                                        </div>

                                                        <div className="mt-3 flex items-center justify-between text-sm">
                                                            <span className="text-ink/50">Subtotal</span>
                                                            <span className="font-semibold text-ink">{formatNaira(quantity * Number(category.amount))}</span>
                                                        </div>

                                                        <div className="mt-auto pt-4">
                                                            {quantity > 0 ? (
                                                                <button
                                                                    type="button"
                                                                    onClick={clearSelection}
                                                                    className="w-full rounded-xl border border-ink/10 px-4 py-2.5 text-xs font-bold uppercase tracking-[0.12em] text-ink/55 transition hover:border-ink/20 hover:bg-cream hover:text-ink"
                                                                >
                                                                    Remove from order
                                                                </button>
                                                            ) : (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => increment(category)}
                                                                    disabled={soldOut}
                                                                    className={`w-full rounded-xl px-4 py-3 text-xs font-bold uppercase tracking-[0.12em] text-white shadow-md transition disabled:cursor-not-allowed disabled:opacity-40 ${accent.button}`}
                                                                >
                                                                    Select {category.name}
                                                                </button>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            </article>
                                        );
                                    })}

                                    {categories.length % 2 === 1 ? (
                                        <div className="hidden flex-col justify-between self-start rounded-[1.75rem] border border-dashed border-ink/15 bg-white/70 p-6 md:flex">
                                            <div>
                                                <span className="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-royal/10 text-royal">
                                                    <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                                        <path d="M3 9.5V7a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v2.5a2.5 2.5 0 0 0 0 5V17a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-2.5a2.5 2.5 0 0 0 0-5Z" strokeLinejoin="round" />
                                                        <path d="M14 6v12" strokeDasharray="2 3" strokeLinecap="round" />
                                                    </svg>
                                                </span>
                                                <h3 className="mt-4 font-display text-xl font-semibold text-ink">Your tickets arrive by email</h3>
                                                <p className="mt-2 text-sm leading-6 text-ink/55">
                                                    After successful payment, look out for one email with your ticket PDF(s).
                                                    Every admitted guest has their own page and unique QR pass. Check your
                                                    spam or promotions folder if you can&apos;t find the email.
                                                </p>
                                            </div>
                                            <a
                                                href="/reserve"
                                                className="mt-5 inline-flex w-fit items-center gap-2 rounded-full border border-ink/15 px-4 py-2.5 text-xs font-bold uppercase tracking-[0.1em] text-ink/70 transition hover:border-ink/30 hover:bg-white hover:text-ink"
                                            >
                                                Talk to the team
                                                <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
                                                    <path d="M5 12h14m0 0-5-5m5 5-5 5" strokeLinecap="round" strokeLinejoin="round" />
                                                </svg>
                                            </a>
                                        </div>
                                    ) : null}
                                </div>
                            )}
                        </div>

                        <aside className="h-fit rounded-[1.75rem] border border-ink/10 bg-white p-5 shadow-[0_20px_70px_-30px_rgba(43,27,61,0.25)] sm:p-6 lg:sticky lg:top-24">
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="font-display text-xl font-semibold text-ink">Your order</h2>
                                <span className={`rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-[0.14em] ${selectedCategory ? 'bg-mint/10 text-mint' : 'bg-ink/5 text-ink/40'}`}>
                                    {selectedCategory ? 'Ready' : 'Empty'}
                                </span>
                            </div>

                            {selectedCategory ? (
                                <>
                                    <div className="mt-4 flex gap-3 rounded-2xl bg-cream p-3">
                                        <TicketImage
                                            src={categoryImage(selectedCategory)}
                                            fallback={assetUrl('images/2026/tickets/standard-optimized.jpg')}
                                            alt={`${selectedCategory.name} ticket`}
                                            className="h-16 w-20 shrink-0 rounded-xl object-cover ring-1 ring-ink/10"
                                        />
                                        <div className="min-w-0">
                                            <p className="font-display text-base font-semibold leading-tight text-ink">{selectedCategory.name}</p>
                                            <p className="mt-1 text-[11px] font-semibold text-candy">
                                                Admits {totalAdmits} {totalAdmits === 1 ? 'person' : 'people'}
                                            </p>
                                            <p className="mt-1 text-xs text-ink/55">
                                                {selectedQuantity} × {formatNaira(selectedCategory.amount)}
                                            </p>
                                        </div>
                                    </div>

                                    <dl className="mt-4 space-y-2.5 text-sm">
                                        <div className="flex items-center justify-between text-ink/60">
                                            <dt>Subtotal</dt>
                                            <dd>{formatNaira(totalAmount)}</dd>
                                        </div>
                                        <div className="flex items-center justify-between text-ink/60">
                                            <dt>Service fee</dt>
                                            <dd className="text-mint">Included</dd>
                                        </div>
                                        <div className="flex items-center justify-between border-t border-ink/10 pt-2.5">
                                            <dt className="font-semibold text-ink">Total</dt>
                                            <dd className="font-display text-2xl font-semibold text-ink">{formatNaira(totalAmount)}</dd>
                                        </div>
                                    </dl>

                                    <button
                                        type="button"
                                        onClick={onContinue}
                                        disabled={collectAttendeeDetails && data.attendees.length < totalAdmits}
                                        className={`mt-4 flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-3.5 text-sm font-bold text-white shadow-lg transition hover:-translate-y-0.5 disabled:opacity-60 disabled:cursor-not-allowed ${accentFor(selectedCategory).button}`}
                                    >
                                        Continue to checkout
                                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                            <path d="M5 12h14m0 0-5-5m5 5-5 5" strokeLinecap="round" strokeLinejoin="round" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={clearSelection}
                                        className="mt-2 w-full rounded-xl px-4 py-2 text-xs font-bold uppercase tracking-[0.12em] text-ink/40 transition hover:bg-cream hover:text-ink"
                                    >
                                        Clear selection
                                    </button>

                                    <div className="mt-4 flex items-start gap-2 rounded-2xl border border-mint/15 bg-mint/5 px-3 py-2.5 text-[11px] font-medium leading-5 text-mint">
                                        <svg viewBox="0 0 24 24" className="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                            <rect x="3" y="3" width="7" height="7" rx="1" />
                                            <rect x="14" y="3" width="7" height="7" rx="1" />
                                            <rect x="3" y="14" width="7" height="7" rx="1" />
                                            <path d="M14 14h3v3h-3zM20 14h1M14 20h1M20 20h1" strokeLinecap="round" />
                                        </svg>
                                        One individual QR pass for every admitted guest
                                    </div>
                                </>
                            ) : (
                                <div className="mt-4 rounded-2xl border border-dashed border-ink/15 bg-cream/60 px-5 py-10 text-center">
                                    <span className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-white text-candy shadow-sm ring-1 ring-ink/5">
                                        <svg viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                            <path d="M3 9.5V7a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v2.5a2.5 2.5 0 0 0 0 5V17a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-2.5a2.5 2.5 0 0 0 0-5Z" strokeLinejoin="round" />
                                            <path d="M14 6v12" strokeDasharray="2 3" strokeLinecap="round" />
                                        </svg>
                                    </span>
                                    <p className="mt-3 font-display text-lg font-semibold text-ink">No tickets selected yet</p>
                                    <p className="mt-1 text-xs leading-5 text-ink/50">Pick a ticket and your total will show up here.</p>
                                </div>
                            )}

                            <div className="mt-5 rounded-2xl bg-ink p-4 text-white">
                                <p className="text-[10px] font-bold uppercase tracking-[0.16em] text-sun">Your day</p>
                                <p className="mt-2 font-display text-base font-semibold">{details.date}</p>
                                <p className="text-sm text-white/60">{details.time}</p>
                                <p className="mt-2 text-sm font-semibold">{details.venue}</p>
                                <p className="text-xs leading-5 text-white/55">{details.address}</p>
                            </div>

                            <p className="mt-4 text-center text-[11px] leading-5 text-ink/45">
                                Secure checkout. Your ticket PDF(s) are emailed after successful payment.
                            </p>
                        </aside>
                    </div>
                </div>
            </section>

            {selectedCategory ? (
                <div className="fixed inset-x-0 bottom-0 z-40 border-t border-ink/10 bg-white/95 p-3 shadow-[0_-12px_40px_-20px_rgba(43,27,61,0.35)] backdrop-blur md:hidden">
                    <div className="mx-auto flex max-w-7xl items-center justify-between gap-3">
                        <div>
                            <p className="text-[10px] font-bold uppercase tracking-[0.14em] text-ink/35">Your order</p>
                            <p className="text-sm font-semibold text-ink">
                                {totalTickets} × {selectedCategory.name} · Admits {totalAdmits} · {formatNaira(totalAmount)}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={onContinue}
                            disabled={collectAttendeeDetails && data.attendees.length < totalAdmits}
                            className={`rounded-full px-5 py-3 text-sm font-bold text-white shadow-lg shadow-candy/20 transition disabled:opacity-40 disabled:cursor-not-allowed ${collectAttendeeDetails && data.attendees.length < totalAdmits ? 'bg-ink/20 text-ink/40' : 'bg-candy'}`}
                        >
                            Continue
                        </button>
                    </div>
                </div>
            ) : null}
        </FiestaLayout>
    );
};

export default Ticket;
