import FiestaLayout from "@/Components/FiestaLayout";
import { DEFAULT_EVENT, assetUrl } from "@/lib/fiesta";
import type { FiestaEvent } from "@/types/fiesta";
import { Head } from "@inertiajs/react";
import { ToastContainer } from "react-toastify";

type ReserveProps = {
    status?: string;
    event?: Partial<FiestaEvent> | null;
};

const SUPPORT_PHONES = ["081 5421 0122", "081 0508 8877"];

const Reserve = ({ status, event }: ReserveProps) => {
    const details: FiestaEvent = {
        ...DEFAULT_EVENT,
        ...(event ?? {}),
        images: event?.images?.length ? event.images : DEFAULT_EVENT.images,
        enquiries: event?.enquiries?.length
            ? event.enquiries
            : DEFAULT_EVENT.enquiries,
    };

    const logo = assetUrl(details.logo, DEFAULT_EVENT.logo);

    return (
        <FiestaLayout event={details}>
            <Head title={`Reserve & Help — ${details.title}`} />
            <ToastContainer position="top-center" theme="colored" limit={2} />

            <section className="relative overflow-hidden px-4 py-12 md:py-20">
                <div className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_15%_10%,rgba(255,214,0,0.18),transparent_30%),radial-gradient(circle_at_85%_20%,rgba(34,181,115,0.14),transparent_32%),radial-gradient(circle_at_50%_100%,rgba(123,44,191,0.12),transparent_36%)]" />

                <div className="mx-auto max-w-5xl">
                    <div className="overflow-hidden rounded-[2rem] border border-ink/10 bg-white shadow-[0_30px_90px_-35px_rgba(43,27,61,0.35)]">
                        <div className="h-2 bg-[linear-gradient(90deg,#FF3D9A_0_16%,#FFD600_16%_32%,#22B573_32%_48%,#30B5F5_48%_64%,#7B2CBF_64%_80%,#FF7A00_80%_100%)]" />

                        <div className="grid gap-8 p-6 sm:p-10 md:grid-cols-[260px_minmax(0,1fr)] md:items-center md:gap-12">
                            <div className="relative mx-auto w-full max-w-[240px]">
                                <div className="absolute -inset-3 rounded-[2rem] bg-[conic-gradient(from_60deg,#FF3D9A,#FFD600,#22B573,#30B5F5,#7B2CBF,#FF3D9A)] opacity-20 blur-xl" />
                                <img
                                    src={logo}
                                    alt={`${details.title} logo`}
                                    className="relative w-full rounded-[1.6rem] border-4 border-white object-cover shadow-xl ring-1 ring-ink/10"
                                />
                            </div>

                            <div className="text-center">
                                <p className="text-[11px] font-bold uppercase tracking-[0.22em] text-candy">
                                    Reservations
                                </p>
                                <h1 className="mx-auto mt-2 max-w-xl font-display text-4xl font-semibold leading-[1.05] tracking-tight text-ink sm:text-5xl">
                                    Tables, groups &amp; special requests
                                </h1>
                                <p className="mx-auto mt-4 max-w-xl text-sm leading-7 text-ink/60 sm:text-base">
                                    Call us to reserve a table, arrange a group
                                    booking, discuss accessibility needs, or ask
                                    about birthday and family packages. Online
                                    ticket purchases are handled on the tickets
                                    page and are confirmed instantly by email.
                                </p>

                                {status ? (
                                    <div className="mx-auto mt-5 max-w-md rounded-2xl border border-mint/20 bg-mint/10 px-4 py-3 text-sm font-medium text-mint">
                                        {status}
                                    </div>
                                ) : null}

                                <div className="mt-7 grid gap-3 sm:grid-cols-2">
                                    {SUPPORT_PHONES.map((phone) => (
                                        <a
                                            key={phone}
                                            href={`tel:${phone.replace(/\s+/g, "")}`}
                                            className="group flex items-center justify-between gap-3 rounded-2xl border border-ink/10 bg-cream/60 px-4 py-3 text-left transition hover:border-mint/30 hover:bg-mint/5"
                                        >
                                            <span className="flex items-center gap-3">
                                                <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white text-mint shadow-sm ring-1 ring-ink/10">
                                                    <svg
                                                        viewBox="0 0 24 24"
                                                        className="h-4 w-4"
                                                        fill="none"
                                                        stroke="currentColor"
                                                        strokeWidth="2"
                                                        aria-hidden="true"
                                                    >
                                                        <path
                                                            d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92Z"
                                                            strokeLinecap="round"
                                                            strokeLinejoin="round"
                                                        />
                                                    </svg>
                                                </span>
                                                <span className="text-sm font-semibold text-ink">
                                                    {phone}
                                                </span>
                                            </span>
                                            <span className="text-[10px] font-bold uppercase tracking-[0.12em] text-ink/30 transition group-hover:text-mint">
                                                Call
                                            </span>
                                        </a>
                                    ))}
                                </div>

                                <p className="mx-auto mt-5 max-w-xl text-xs leading-6 text-ink/45">
                                    Enquiries: {details.social}. For payment
                                    issues, have your Paystack reference and the
                                    email used at checkout ready.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </FiestaLayout>
    );
};

export default Reserve;
