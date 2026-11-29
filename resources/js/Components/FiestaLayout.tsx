import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DEFAULT_EVENT, assetUrl } from '@/lib/fiesta';
import type { FiestaEvent } from '@/types/fiesta';

type FiestaLayoutProps = {
    event?: Partial<FiestaEvent> | null;
    children: ReactNode;
};

function eventDetails(event?: Partial<FiestaEvent> | null): FiestaEvent {
    return {
        ...DEFAULT_EVENT,
        ...(event ?? {}),
        images: event?.images?.length ? event.images : DEFAULT_EVENT.images,
        enquiries: event?.enquiries?.length ? event.enquiries : DEFAULT_EVENT.enquiries,
    };
}

export default function FiestaLayout({ event, children }: FiestaLayoutProps) {
    const details = eventDetails(event);
    const logoPath = details.logo === DEFAULT_EVENT.logo
        ? 'images/2026/logo-optimized.jpg'
        : details.logo;
    const logo = assetUrl(logoPath, DEFAULT_EVENT.logo);

    return (
        <div className="min-h-screen bg-cream text-ink">
            <div className="h-2 w-full bg-[linear-gradient(90deg,#FF3D9A_0_14%,#FFD600_14%_28%,#22B573_28%_42%,#30B5F5_42%_56%,#7B2CBF_56%_70%,#FF7A00_70%_84%,#FF3D9A_84%_100%)]" />

            <div className="bg-ink text-white">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-2 text-[11px] font-medium tracking-wide text-white/75 sm:text-xs">
                    <p>
                        <span className="text-sun">{details.date}</span>
                        <span className="mx-2 text-white/30">•</span>
                        {details.time}
                    </p>
                    <p className="hidden items-center gap-2 md:flex">
                        <span className="text-white/50">{details.venue}</span>
                        <span className="text-white/30">•</span>
                        <span className="max-w-md truncate">{details.address}</span>
                    </p>
                </div>
            </div>

            <header className="sticky top-0 z-40 border-b border-ink/10 bg-cream/90 backdrop-blur-md">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-2 px-4 py-3 sm:gap-4">
                    <a
                        href="https://familyfunfiesta.com/"
                        className="group flex min-w-0 items-center gap-2 sm:gap-3"
                        aria-label="FAMILY FUN FIESTA"
                    >
                        <img
                            src={logo}
                            alt="Family Fun Fiesta logo"
                            fetchPriority="high"
                            decoding="async"
                            className="h-10 w-10 shrink-0 rounded-2xl border-2 border-white object-cover shadow-md ring-1 ring-ink/10 transition group-hover:scale-105 sm:h-12 sm:w-12"
                        />
                        <span className="min-w-0">
                            <span className="block truncate font-display text-base font-semibold leading-tight text-ink sm:text-lg">
                                FAMILY FUN FIESTA
                            </span>
                            <span className="hidden truncate text-[9px] font-bold uppercase tracking-[0.16em] text-candy sm:block sm:text-[10px] sm:tracking-[0.22em]">
                                {details.tagline}
                            </span>
                        </span>
                    </a>

                    <nav className="flex shrink-0 items-center gap-1 sm:gap-2">
                        <Link
                            href="/reserve"
                            className="whitespace-nowrap rounded-full px-2.5 py-2 text-xs font-semibold text-ink/65 transition hover:bg-white hover:text-ink sm:px-4 sm:text-sm"
                        >
                            <span className="sm:hidden">Reserve</span>
                            <span className="hidden sm:inline">Reserve / Help</span>
                        </Link>
                        <Link
                            href="/tickets#tickets"
                            className="whitespace-nowrap rounded-full bg-ink px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-royal sm:px-4 sm:text-sm"
                        >
                            Buy tickets
                        </Link>
                    </nav>
                </div>
            </header>

            <main>{children}</main>

            <footer className="border-t border-ink/10 bg-white">
                <div className="mx-auto grid max-w-7xl gap-8 px-4 py-10 md:grid-cols-3">
                    <div>
                        <div className="flex items-center gap-3">
                            <img
                                src={logo}
                                alt=""
                                loading="lazy"
                                decoding="async"
                                className="h-11 w-11 rounded-xl object-cover ring-1 ring-ink/10"
                            />
                            <div>
                                <p className="font-display text-lg font-semibold text-ink">Family Fun Fiesta</p>
                                <p className="text-[10px] font-bold uppercase tracking-[0.2em] text-candy">
                                    {details.tagline}
                                </p>
                            </div>
                        </div>
                        <p className="mt-4 max-w-xs text-sm leading-6 text-ink/60">
                            One unforgettable day of rides, games, food, crafts, and family memories.
                        </p>
                    </div>

                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-ink/40">The day</p>
                        <p className="mt-3 font-display text-base font-semibold text-ink">{details.date}</p>
                        <p className="text-sm text-ink/60">{details.time}</p>
                        <p className="mt-3 font-semibold text-ink">{details.venue}</p>
                        <p className="text-sm leading-6 text-ink/60">{details.address}</p>
                    </div>

                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-ink/40">Need help?</p>
                        <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2">
                            {details.enquiries.map((phone) => (
                                <a key={phone} href={`tel:${phone.replace(/\s+/g, '')}`} className="text-sm font-semibold text-ink transition hover:text-candy">
                                    {phone}
                                </a>
                            ))}
                        </div>
                        <p className="mt-3 text-sm text-ink/60">{details.social}</p>
                        <div className="mt-5 flex flex-wrap gap-2">
                            <Link
                                href="/tickets#tickets"
                                className="rounded-full bg-candy px-4 py-2 text-xs font-bold uppercase tracking-wide text-white shadow-sm transition hover:bg-[#e62e87]"
                            >
                                Buy tickets
                            </Link>
                            <Link
                                href="/reserve"
                                className="rounded-full border border-ink/15 px-4 py-2 text-xs font-bold uppercase tracking-wide text-ink transition hover:border-ink/30 hover:bg-cream"
                            >
                                Reserve by phone
                            </Link>
                        </div>
                    </div>
                </div>

                <div className="border-t border-ink/10">
                    <div className="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-4 text-[11px] text-ink/45 sm:flex-row sm:items-center sm:justify-between">
                        <p>© 2026 Family Fun Fiesta. All rights reserved.</p>
                        <p className="inline-flex items-center gap-2">
                            <span className="inline-flex h-2 w-2 rounded-full bg-mint" />
                            Secure payments powered by Paystack
                        </p>
                    </div>
                </div>
            </footer>
        </div>
    );
}
