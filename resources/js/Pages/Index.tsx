import { Head, Link } from '@inertiajs/react';

const Index = () => (
    <>
        <Head title="Family Fun Fiesta" />

        <main className="relative flex min-h-screen items-center justify-center overflow-hidden bg-cream px-4 py-16">
            <div className="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                <div className="absolute -left-24 -top-24 h-80 w-80 rounded-full bg-candy/20 blur-3xl" />
                <div className="absolute -right-24 top-1/4 h-96 w-96 rounded-full bg-fiestaBlue/25 blur-3xl" />
                <div className="absolute -bottom-36 left-1/4 h-80 w-80 rounded-full bg-sun/30 blur-3xl" />
                <div className="absolute bottom-1/4 right-1/4 h-64 w-64 rounded-full bg-mint/15 blur-3xl" />
            </div>

            <section className="relative w-full max-w-xl rounded-[2rem] border border-white/80 bg-white/90 px-6 py-12 text-center shadow-[0_30px_90px_-35px_rgba(43,27,61,0.3)] backdrop-blur sm:px-12 sm:py-16">
                <div className="absolute inset-x-0 top-0 h-2 rounded-t-[2rem] bg-[linear-gradient(90deg,#FF3D9A_0_20%,#FFD600_20%_40%,#22B573_40%_60%,#30B5F5_60%_80%,#7B2CBF_80%_100%)]" />

                <a
                    href="https://familyfunfiesta.com/"
                    className="mx-auto inline-flex flex-col items-center rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-candy"
                    aria-label="FAMILY FUN FIESTA home"
                >
                    <img
                        src="/images/2026/logo-optimized.jpg"
                        alt=""
                        width="216"
                        height="160"
                        fetchPriority="high"
                        decoding="async"
                        className="h-24 w-auto rounded-2xl object-cover sm:h-28"
                    />
                    <h1 className="mt-5 font-display text-3xl font-bold tracking-tight text-ink sm:text-4xl">
                        FAMILY FUN FIESTA
                    </h1>
                </a>

                <p className="mt-4 text-base leading-7 text-ink/60 sm:text-lg">
                    Fun for everyone starts here.
                </p>

                <Link
                    href="/tickets"
                    className="mt-8 inline-flex min-h-14 items-center justify-center rounded-full bg-candy px-9 py-4 text-sm font-bold text-white shadow-lg shadow-candy/25 transition hover:-translate-y-0.5 hover:bg-[#e62e87] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-candy"
                >
                    Get Your Ticket
                    <svg
                        viewBox="0 0 24 24"
                        className="ml-2 h-4 w-4"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2"
                        aria-hidden="true"
                    >
                        <path d="M5 12h14m-6-6 6 6-6 6" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                </Link>
            </section>
        </main>
    </>
);

export default Index;
