import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageLink from '@/Components/PageLink';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { PageProps } from '@/types';

type Booking = {
    code: string;
    category: string | null;
    quantity: number | null;
    status: string | null;
    is_buyer_booking: boolean;
};

type Payment = {
    id: number;
    reference: string | null;
    status: string;
    amount: number | null;
    amount_minor: number | null;
    currency: string;
    paid_at: string | null;
    created_at: string | null;
    notified_at: string | null;
    send_count: number;
    customer: {
        name: string | null;
        email: string | null;
        phone: string | null;
    };
    bookings: Booking[];
    can_resend: boolean;
};

type PaymentPageProps = PageProps & {
    payments: {
        data: Payment[];
        links: Array<{ active: boolean; label: string; url: string | null }>;
        total: number;
    };
    filters: {
        search: string;
        status: string;
    };
    status?: string | null;
    paymentError?: string | null;
};

const formatAmount = (payment: Payment) => {
    const amount = payment.amount ?? (payment.amount_minor === null ? 0 : payment.amount_minor / 100);

    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: payment.currency || 'NGN',
        maximumFractionDigits: 2,
    }).format(Number.isFinite(amount) ? amount : 0);
};

const formatDate = (date: string | null) => {
    if (!date) return '—';

    const parsedDate = new Date(date);
    return Number.isNaN(parsedDate.getTime()) ? '—' : parsedDate.toLocaleString();
};

const statusClass = (status: string) => {
    if (status === 'paid') return 'bg-emerald-100 text-emerald-800';
    if (status === 'failed') return 'bg-red-100 text-red-800';
    return 'bg-amber-100 text-amber-800';
};

export default function Payments({
    auth,
    payments,
    filters,
    status,
    paymentError,
}: PaymentPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [selectedStatus, setSelectedStatus] = useState(filters.status);
    const [sendingId, setSendingId] = useState<number | null>(null);
    const reconciliation = useForm({ reference: '' });

    const searchPayments = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            route('dashboard.payments'),
            { search: search || undefined, status: selectedStatus || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resendQr = (payment: Payment) => {
        setSendingId(payment.id);
        router.post(
            route('dashboard.payments.resend', payment.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setSendingId(null),
            },
        );
    };

    const reconcilePayment = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reconciliation.post(route('dashboard.payments.reconcile'), {
            preserveScroll: true,
            onSuccess: () => reconciliation.reset('reference'),
        });
    };

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Payment management</h2>}
        >
            <Head title="Payments" />

            <div className="py-10">
                <div className="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
                    {status && <div role="status" className="rounded-lg bg-emerald-50 p-4 text-emerald-800">{status}</div>}
                    {paymentError && <div role="alert" className="rounded-lg bg-red-50 p-4 text-red-800">{paymentError}</div>}

                    <section className="rounded-xl bg-white p-5 shadow-sm sm:p-6">
                        <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                            <div>
                                <h1 className="text-2xl font-semibold text-slate-900">Payments</h1>
                                <p className="mt-1 text-sm text-slate-600">
                                    Review payment references and resend the QR for an existing confirmed booking.
                                </p>
                            </div>
                            <p className="text-sm font-medium text-slate-600">
                                {payments.total} payment{payments.total === 1 ? '' : 's'}
                            </p>
                        </div>

                        <form onSubmit={searchPayments} className="mt-6 grid gap-3 sm:grid-cols-[1fr_12rem_auto]">
                            <label className="sr-only" htmlFor="payment-search">Search payments</label>
                            <input
                                id="payment-search"
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Reference, customer name, or email"
                                className="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <label className="sr-only" htmlFor="payment-status">Filter by payment status</label>
                            <select
                                id="payment-status"
                                value={selectedStatus}
                                onChange={(event) => setSelectedStatus(event.target.value)}
                                className="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">All statuses</option>
                                <option value="paid">Paid</option>
                                <option value="pending">Pending</option>
                                <option value="failed">Failed</option>
                            </select>
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                            >
                                Search
                            </button>
                        </form>
                    </section>

                    <section className="rounded-xl border border-indigo-100 bg-indigo-50/60 p-5 shadow-sm sm:p-6">
                        <div>
                            <h2 className="text-lg font-semibold text-slate-900">Reconcile a payment</h2>
                            <p className="mt-1 text-sm text-slate-600">
                                Enter any Paystack reference. It is checked with Paystack first, so it can recover a payment even when no local attempt was recorded.
                            </p>
                        </div>
                        <form onSubmit={reconcilePayment} className="mt-4 flex flex-col gap-3 sm:flex-row">
                            <div className="flex-1">
                                <label htmlFor="reconcile-reference" className="sr-only">Paystack reference</label>
                                <input
                                    id="reconcile-reference"
                                    type="text"
                                    value={reconciliation.data.reference}
                                    onChange={(event) => reconciliation.setData('reference', event.target.value)}
                                    aria-invalid={Boolean(reconciliation.errors.reference)}
                                    aria-describedby={reconciliation.errors.reference ? 'reconcile-reference-error' : undefined}
                                    autoComplete="off"
                                    maxLength={120}
                                    placeholder="Enter Paystack reference"
                                    className="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                />
                                {reconciliation.errors.reference && (
                                    <p id="reconcile-reference-error" role="alert" className="mt-1 text-sm text-red-700">
                                        {reconciliation.errors.reference}
                                    </p>
                                )}
                            </div>
                            <button
                                type="submit"
                                disabled={reconciliation.processing || !reconciliation.data.reference.trim()}
                                className="rounded-lg bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-600"
                            >
                                {reconciliation.processing ? 'Checking Paystack...' : 'Verify payment'}
                            </button>
                        </form>
                    </section>

                    <section className="overflow-hidden rounded-xl bg-white shadow-sm">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th scope="col" className="px-5 py-3">Payment / date</th>
                                        <th scope="col" className="px-5 py-3">Customer</th>
                                        <th scope="col" className="px-5 py-3">Amount</th>
                                        <th scope="col" className="px-5 py-3">Status</th>
                                        <th scope="col" className="px-5 py-3">Existing booking</th>
                                        <th scope="col" className="px-5 py-3">QR email</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {payments.data.map((payment) => {
                                        const buyerBooking = payment.bookings.find((booking) => booking.is_buyer_booking);

                                        return (
                                            <tr key={payment.id} className="align-top">
                                                <td className="whitespace-nowrap px-5 py-4">
                                                    <p className="font-medium text-slate-900">{payment.reference || 'No reference'}</p>
                                                    <p className="mt-1 text-xs text-slate-500">{formatDate(payment.paid_at || payment.created_at)}</p>
                                                </td>
                                                <td className="px-5 py-4">
                                                    <p className="font-medium text-slate-900">{payment.customer.name || 'Unknown customer'}</p>
                                                    <p className="mt-1 break-all text-slate-600">{payment.customer.email || 'No email on record'}</p>
                                                    {payment.customer.phone && <p className="mt-1 text-xs text-slate-500">{payment.customer.phone}</p>}
                                                </td>
                                                <td className="whitespace-nowrap px-5 py-4 font-medium text-slate-900">
                                                    {formatAmount(payment)}
                                                </td>
                                                <td className="px-5 py-4">
                                                    <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${statusClass(payment.status)}`}>
                                                        {payment.status}
                                                    </span>
                                                </td>
                                                <td className="px-5 py-4">
                                                    {buyerBooking ? (
                                                        <>
                                                            <p className="font-medium text-slate-900">{buyerBooking.code}</p>
                                                            <p className="mt-1 text-xs text-slate-500">
                                                                {[buyerBooking.category, buyerBooking.quantity ? `${buyerBooking.quantity} admitted` : null, buyerBooking.status]
                                                                    .filter(Boolean)
                                                                    .join(' | ')}
                                                            </p>
                                                        </>
                                                    ) : (
                                                        <span className="text-slate-500">No linked buyer booking</span>
                                                    )}
                                                </td>
                                                <td className="px-5 py-4">
                                                    <button
                                                        type="button"
                                                        disabled={!payment.can_resend || sendingId === payment.id}
                                                        onClick={() => resendQr(payment)}
                                                        className="whitespace-nowrap rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-600"
                                                    >
                                                        {sendingId === payment.id ? 'Sending...' : 'Resend existing QR'}
                                                    </button>
                                                    <p className="mt-2 text-xs text-slate-500">
                                                        {payment.send_count > 0
                                                            ? `Sent ${payment.send_count} time(s) — last ${formatDate(payment.notified_at)}`
                                                            : 'No successful resend recorded'}
                                                    </p>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                    {payments.data.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="px-5 py-12 text-center text-slate-500">
                                                No payments match this search.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <div className="px-5 py-4">
                            <PageLink links={payments.links} />
                        </div>
                    </section>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
