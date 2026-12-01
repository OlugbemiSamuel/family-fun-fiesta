import type { ChangeEvent, InputHTMLAttributes, ReactNode } from 'react';
import type { FiestaCategory } from '@/types/fiesta';

type CheckoutFormProps = {
    data: {
        firstname: string;
        lastname: string;
        email: string;
        phone: string;
        quantity: number;
        category_id: string;
        tickets: Array<{ total: number; model: FiestaCategory }>;
        amount: number;
        coupon: string;
        invitees: Array<{ name: string; email: string }>;
        collect_attendee_details: boolean;
        attendees: Array<{ name: string; email: string }>;
    };
    errors?: Record<string, string>;
    onChange: (event: ChangeEvent<HTMLInputElement>) => void;
    onAttendeeChange: (index: number, field: 'name' | 'email', value: string) => void;
    onToggleAttendeeDetails: () => void;
    onAddAttendee: () => void;
    onRemoveAttendee: (index: number) => void;
    admits: number;
    totalTickets: number;
    totalAdmissions: number;
    isGroupTier: boolean;
    collectAttendeeDetails: boolean;
};

type Tone = 'candy' | 'royal' | 'mint' | 'blue';

type FieldProps = {
    id: string;
    label: string;
    name: string;
    value: string;
    error?: string;
    tone: Tone;
    icon: ReactNode;
    onChange: (event: ChangeEvent<HTMLInputElement>) => void;
} & Pick<InputHTMLAttributes<HTMLInputElement>, 'type' | 'autoComplete' | 'placeholder' | 'inputMode' | 'required'>;

const TONES: Record<Tone, { label: string; badge: string; ring: string }> = {
    candy: {
        label: 'text-candy',
        badge: 'bg-candy/10 text-candy',
        ring: 'focus:border-candy focus:ring-candy/15',
    },
    royal: {
        label: 'text-royal',
        badge: 'bg-royal/10 text-royal',
        ring: 'focus:border-royal focus:ring-royal/15',
    },
    mint: {
        label: 'text-mint',
        badge: 'bg-mint/10 text-mint',
        ring: 'focus:border-mint focus:ring-mint/15',
    },
    blue: {
        label: 'text-fiestaBlue',
        badge: 'bg-fiestaBlue/10 text-fiestaBlue',
        ring: 'focus:border-fiestaBlue focus:ring-fiestaBlue/15',
    },
};

function Field({ id, label, name, value, error, tone, icon, onChange, type = 'text', ...props }: FieldProps) {
    const colors = TONES[tone];

    return (
        <div>
            <label htmlFor={id} className={`flex items-center gap-2 text-sm font-bold ${colors.label}`}>
                <span className={`flex h-6 w-6 items-center justify-center rounded-lg ${colors.badge}`} aria-hidden="true">
                    {icon}
                </span>
                {label}
            </label>
            <input
                id={id}
                name={name}
                type={type}
                value={value}
                onChange={onChange}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                autoComplete={props.autoComplete}
                inputMode={props.inputMode}
                placeholder={props.placeholder}
                required={props.required}
                className={`mt-2 w-full rounded-2xl border-2 border-ink/10 bg-white px-4 py-3 text-[15px] text-ink shadow-sm outline-none transition placeholder:text-ink/30 focus:ring-4 ${
                    error ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : colors.ring
                }`}
            />
            {error ? (
                <p id={`${id}-error`} className="mt-1.5 text-xs font-semibold text-red-600">
                    {error}
                </p>
            ) : null}
        </div>
    );
}

function AttendeeField({
    index,
    attendee,
    errors,
    onChange,
    onRemove,
    total,
    label,
}: {
    index: number;
    attendee: { name: string; email: string };
    errors?: Record<string, string>;
    onChange: (index: number, field: 'name' | 'email', value: string) => void;
    onRemove: (index: number) => void;
    total: number;
    label: string;
}) {
    const nameError = errors?.[`attendees.${index}.name`];
    const emailError = errors?.[`attendees.${index}.email`];

    return (
        <div key={index} className="relative overflow-hidden rounded-3xl border-2 border-ink/10 bg-white p-5 sm:p-6 shadow-sm">
            <div className="absolute -right-4 -top-4 h-12 w-12 rounded-full bg-red-50 blur-2xl" aria-hidden="true" />
            <div className="flex items-start gap-3">
                <span className="flex shrink-0 items-center justify-center rounded-full bg-candy/10 text-candy">
                    {index + 1}
                </span>
                <div className="flex-1">
                    <h3 className="font-display text-lg font-semibold text-ink">
                        {index === 0 ? 'You (booker)' : `Guest ${index + 1}`} of {total}
                    </h3>
                    <p className="mt-1 text-sm leading-6 text-ink/55">
                        {index === 0
                            ? 'Your details are pre-filled from the form above.'
                            : label + ' — this guest gets their own unique QR'}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => onRemove(index)}
                    disabled={total <= 1}
                    aria-label={`Remove attendee ${index + 1}`}
                    className="flex h-8 w-8 items-center justify-center rounded-full border border-ink/10 bg-white text-ink/60 transition hover:bg-ink hover:text-white disabled:opacity-35 disabled:hover:bg-white"
                >
                    <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                        <path d="M6 18L18 6M6 6l12 12" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                </button>
            </div>

            <div className="mt-5 grid gap-4 sm:grid-cols-2">
                <Field
                    id={`attendee-${index}-name`}
                    label="Full name"
                    name={`attendees.${index}.name`}
                    value={attendee.name}
                    onChange={(event) => onChange(index, 'name', event.target.value)}
                    autoComplete="given-name"
                    placeholder="Ada Obi"
                    error={nameError}
                    tone="candy"
                    required
                    icon={
                        <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M4.5 20a7.5 7.5 0 0 1 15 0" strokeLinecap="round" />
                        </svg>
                    }
                />
                <Field
                    id={`attendee-${index}-email`}
                    label="Email address"
                    name={`attendees.${index}.email`}
                    type="email"
                    value={attendee.email}
                    onChange={(event) => onChange(index, 'email', event.target.value)}
                    autoComplete="email"
                    inputMode="email"
                    placeholder="ada@example.com"
                    error={emailError}
                    tone="mint"
                    required
                    icon={
                        <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="3" />
                            <path d="m4 7 8 6 8-6" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    }
                />
            </div>
        </div>
    );
}

export default function CheckoutForm({
    data,
    errors = {},
    onChange,
    onAttendeeChange,
    onToggleAttendeeDetails,
    onAddAttendee,
    onRemoveAttendee,
    admits,
    totalTickets,
    totalAdmissions,
    isGroupTier,
    collectAttendeeDetails,
}: CheckoutFormProps) {
    const attendeeLabel = (index: number) => {
        if (!isGroupTier) {
            return `Ticket ${index + 1} of Standard`;
        }

        const perTicket = Math.max(1, admits);
        const group = Math.floor(index / perTicket) + 1;
        const ticket = (index % perTicket) + 1;

        return `Ticket ${ticket} of Group ${group}`;
    };

    return (
        <div className="space-y-7">
            {/* Buyer details section */}
            <section className="relative overflow-hidden rounded-3xl border-2 border-candy/15 bg-[linear-gradient(135deg,rgba(255,61,154,0.06)_0%,rgba(255,255,255,0.9)_45%,rgba(255,214,0,0.12)_100%)] p-5 sm:p-6">
                <div className="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-candy/10 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-12 -left-8 h-28 w-28 rounded-full bg-fiestaBlue/10 blur-2xl" />

                <div className="relative flex items-start gap-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#FF3D9A,#7B2CBF)] text-sm font-bold text-white shadow-md shadow-candy/20">
                        1
                    </span>
                    <div>
                        <h2 className="font-display text-2xl font-semibold text-ink">
                            Your details <span aria-hidden="true">🎉</span>
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-ink/55">
                            After your payment is confirmed, we&apos;ll email your booking confirmation and ticket PDFs.
                            Choose below whether they go to you or directly to each attendee.
                        </p>
                    </div>
                </div>

                <div className="relative mt-5 grid gap-4 sm:grid-cols-2">
                    <Field
                        id="firstname"
                        label="First name"
                        name="firstname"
                        value={data.firstname}
                        onChange={onChange}
                        autoComplete="given-name"
                        placeholder="Ada"
                        error={errors.firstname}
                        tone="candy"
                        required
                        icon={
                            <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <circle cx="12" cy="8" r="3.5" />
                                <path d="M4.5 20a7.5 7.5 0 0 1 15 0" strokeLinecap="round" />
                            </svg>
                        }
                    />
                    <Field
                        id="lastname"
                        label="Last name"
                        name="lastname"
                        value={data.lastname}
                        onChange={onChange}
                        autoComplete="family-name"
                        placeholder="Obi"
                        error={errors.lastname}
                        tone="royal"
                        required
                        icon={
                            <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <circle cx="12" cy="8" r="3.5" />
                                <path d="M4.5 20a7.5 7.5 0 0 1 15 0" strokeLinecap="round" />
                            </svg>
                        }
                    />
                    <Field
                        id="email"
                        label="Email address"
                        name="email"
                        type="email"
                        value={data.email}
                        onChange={onChange}
                        autoComplete="email"
                        inputMode="email"
                        placeholder="ada@example.com"
                        error={errors.email}
                        tone="mint"
                        required
                        icon={
                            <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <rect x="3" y="5" width="18" height="14" rx="3" />
                                <path d="m4 7 8 6 8-6" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        }
                    />
                    <Field
                        id="phone"
                        label="Phone number"
                        name="phone"
                        type="tel"
                        value={data.phone}
                        onChange={onChange}
                        autoComplete="tel"
                        inputMode="tel"
                        placeholder="+234 801 234 5678"
                        error={errors.phone}
                        tone="blue"
                        required
                        icon={
                            <svg viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92Z" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        }
                    />
                </div>
            </section>

            {/* Attendee details toggle */}
            <section className="relative overflow-hidden rounded-3xl border-2 border-mint/15 bg-[linear-gradient(135deg,rgba(34,181,115,0.06)_0%,rgba(255,255,255,0.9)_45%,rgba(255,214,0,0.12)_100%)] p-5 sm:p-6">
                <div className="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-mint/10 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-12 -left-8 h-28 w-28 rounded-full bg-candy/10 blur-2xl" />

                <div className="relative flex items-start gap-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#22B573,#5cdf9f)] text-sm font-bold text-white shadow-md shadow-mint/20">
                        2
                    </span>
                    <div>
                        <h2 className="font-display text-2xl font-semibold text-ink">
                            Ticket delivery <span aria-hidden="true">✉️</span>
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-ink/55">
                            {collectAttendeeDetails
                                ? `You're included as the first guest. Add name and email for the remaining ${Math.max(0, totalAdmissions - 1)} guest(s). Each person gets a separate email with their own one-page ticket PDF and QR.`
                                : `All ticket PDFs will be sent to ${data.email || 'the buyer email above'} in one email after payment is confirmed. Each admitted guest has their own QR pass.`}
                        </p>
                    </div>
                    <label className="flex items-center gap-2 cursor-pointer ml-4">
                        <input
                            type="checkbox"
                            checked={collectAttendeeDetails}
                            onChange={onToggleAttendeeDetails}
                            className="rounded border-ink/30 text-candy focus:ring-candy"
                        />
                        <span className="text-sm font-semibold text-ink">
                            Send tickets directly to attendees
                        </span>
                        <span className="ml-1 rounded-full bg-ink/5 px-2 py-0.5 text-[11px] font-bold text-ink/50">
                            {totalTickets} ticket{totalTickets === 1 ? '' : 's'} &middot; {totalAdmissions} attendee
                            {totalAdmissions === 1 ? '' : 's'}
                        </span>
                    </label>
                </div>

                {collectAttendeeDetails && (
                    <div className="mt-6 space-y-4">
                        {data.attendees.map((attendee, index) => (
                            <AttendeeField
                                key={index}
                                index={index}
                                attendee={attendee}
                                errors={errors}
                                onChange={onAttendeeChange}
                                onRemove={onRemoveAttendee}
                                total={totalAdmissions}
                                label={attendeeLabel(index)}
                            />
                        ))}
                        <button
                            type="button"
                            onClick={onAddAttendee}
                            disabled={data.attendees.length >= totalAdmissions}
                            className={`flex items-center gap-2 w-full rounded-2xl border-2 border-dashed border-ink/20 bg-white px-4 py-3 text-sm font-semibold text-ink/60 transition hover:border-ink/40 hover:bg-ink/5 disabled:opacity-40 disabled:cursor-not-allowed`}
                        >
                            <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                            Add attendee ({data.attendees.length} of {totalAdmissions})
                        </button>
                        {data.attendees.length < totalAdmissions && (
                            <p className="text-[11px] text-red-600 font-medium">
                                Please complete details for all {totalAdmissions} guests before continuing.
                            </p>
                        )}
                        {data.attendees.length > totalAdmissions && (
                            <p className="text-[11px] text-red-600 font-medium">
                                You have more attendee forms than QR passes. Please remove the extras.
                            </p>
                        )}
                    </div>
                )}
            </section>

            <div className="grid gap-3 sm:grid-cols-3">
                <div className="flex items-center gap-3 rounded-2xl border border-candy/15 bg-candy/5 px-4 py-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-candy/10 text-candy">
                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1" />
                            <rect x="14" y="3" width="7" height="7" rx="1" />
                            <rect x="3" y="14" width="7" height="7" rx="1" />
                            <path d="M14 14h3v3h-3zM20 14h1M14 20h1M20 20h1" strokeLinecap="round" />
                        </svg>
                    </span>
                    <p className="text-xs font-semibold leading-5 text-ink/70">
                        Individual entry passes
                        <span className="block text-[11px] font-medium text-ink/45">
                            {admits} unique QR{admits === 1 ? '' : 's'} per ticket
                        </span>
                    </p>
                </div>
                <div className="flex items-center gap-3 rounded-2xl border border-mint/15 bg-mint/5 px-4 py-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-mint/10 text-mint">
                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <rect x="5" y="10" width="14" height="10" rx="2" />
                            <path d="M8 10V7a4 4 0 0 1 8 0v3" strokeLinecap="round" />
                        </svg>
                    </span>
                    <p className="text-xs font-semibold leading-5 text-ink/70">
                        Secure payment
                        <span className="block text-[11px] font-medium text-ink/45">Powered by Paystack</span>
                    </p>
                </div>
                <div className="flex items-center gap-3 rounded-2xl border border-fiestaBlue/15 bg-fiestaBlue/5 px-4 py-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-fiestaBlue/10 text-fiestaBlue">
                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z" strokeLinejoin="round" />
                            <path d="m3.5 7.5 8.5 4.3 8.5-4.3M12 11.8V21" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                    <p className="text-xs font-semibold leading-5 text-ink/70">
                        Delivery inbox
                        <span className="block text-[11px] font-medium text-ink/45">
                            {collectAttendeeDetails
                                ? 'One email per attendee'
                                : 'Buyer receives all ticket PDFs'}
                        </span>
                    </p>
                </div>
            </div>

            {!collectAttendeeDetails && (
                <div className="flex gap-3 rounded-2xl border border-sun/40 bg-[linear-gradient(120deg,rgba(255,214,0,0.16),rgba(34,181,115,0.08))] p-4">
                    <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-mint shadow-sm ring-1 ring-ink/5">
                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
                            <path d="m5 12 4 4L19 6" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                    <div className="text-sm leading-6 text-ink/60">
                        <p className="font-semibold text-ink">Your tickets will arrive by email.</p>
                        <p>
                            Once payment is confirmed, we&apos;ll send one email to <strong className="text-ink">{data.email || 'the buyer email above'}</strong> with
                            a PDF for each ticket. Group-ticket PDFs include a separate page and unique QR pass for every
                            admitted guest. Check your spam or promotions folder if it doesn&apos;t arrive.
                        </p>
                    </div>
                </div>
            )}

            {collectAttendeeDetails && (
                <div className="flex gap-3 rounded-2xl border border-candy/40 bg-[linear-gradient(120deg,rgba(255,61,154,0.16),rgba(34,181,115,0.08))] p-4">
                    <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-candy shadow-sm ring-1 ring-ink/5">
                        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Z" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                    <div className="text-sm leading-6 text-ink/60">
                        <p className="font-semibold text-ink">Every attendee gets a personal ticket email.</p>
                        <p>
                            After payment is confirmed, each email entered above receives one single-page PDF with that
                            attendee&apos;s name and unique QR pass. The buyer won&apos;t receive a duplicate set. Ask guests
                            to check their spam or promotions folder if a ticket email is missing.
                        </p>
                    </div>
                </div>
            )}
        </div>
    );
}
