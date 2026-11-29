import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import moment from 'moment';
import PageLink from '@/Components/PageLink';
import { useState } from 'react';
import Modal from '@/Components/Modal';
import CreateUserForm from '@/Components/CreateUserForm';
import { PageProps } from '@/types';

type PaymentStats = {
    successful: number;
    revenue_minor: number;
    pending: number;
    awaiting_email: number;
};

const formatNaira = (minor: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits: 0,
    }).format(Number.isFinite(minor) ? minor / 100 : 0);

export default function Dashboard({
    auth,
    models,
    stats = [],
    paymentStats,
}: {
    auth: PageProps['auth'];
    models: any;
    stats?: Array<{ name: string; total: number }>;
    paymentStats?: PaymentStats;
}) {

    const [isOpen, setOpen] = useState(false);

    const paymentCards = paymentStats
        ? [
              {
                  label: 'Successful payments',
                  value: paymentStats.successful.toLocaleString(),
                  tone: 'text-emerald-600',
                  icon: 'fa-check-circle',
              },
              {
                  label: 'Collected revenue',
                  value: formatNaira(paymentStats.revenue_minor),
                  tone: 'text-sky-600',
                  icon: 'fa-coins',
              },
              {
                  label: 'Pending (last 2 days)',
                  value: paymentStats.pending.toLocaleString(),
                  tone: 'text-amber-600',
                  icon: 'fa-clock',
              },
              {
                  label: 'Paid, QR not emailed',
                  value: paymentStats.awaiting_email.toLocaleString(),
                  tone: 'text-red-600',
                  icon: 'fa-envelope-open-text',
              },
          ]
        : [];

    const getDate = (model: any) => {
        return moment(model.created_at).format('MMMM Do YYYY');
    }

    const getTotalTickets = (model) => {
        let total = model.quantity || 0;
        if(model.booker.is_buyer) {
            model.booker.tickets.forEach(item => total += item.total);
        }
        else total = 1;

        return total;
    }
    
    return (
        <AuthenticatedLayout
            user={auth.user}
            header={<h2 className="font-semibold text-xl text-gray-800 leading-tight">Dashboard</h2>}>
            <Head title="Dashboard" />

            <Modal show={isOpen} onClose={() => setOpen(false)}>
                <div className='p-4'>
                    <h1 className='font-bold text-xl'>Create Booking</h1>
                    <p className='mb-6 text-slate-500 text-sm'>
                        Create User Profile and Booking to send QR to.
                    </p>
                    <CreateUserForm onCreated={() => setOpen(false)}></CreateUserForm>
                </div>
            </Modal>

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">

                    {paymentCards.length > 0 && (
                        <div className="mx-4 mb-4 lg:mx-0">
                            <div className="mb-2 flex items-center justify-between">
                                <h2 className="text-sm font-semibold uppercase tracking-wide text-slate-500">Payments</h2>
                                <a href="/dashboard/payments" className="text-sm font-semibold text-sky-700 hover:underline">
                                    Payment management
                                </a>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                {paymentCards.map((card) => (
                                    <div key={card.label} className="rounded bg-white p-4 shadow-sm">
                                        <div className="flex items-center justify-between">
                                            <p className="text-sm font-medium text-slate-600">{card.label}</p>
                                            <i className={`fas ${card.icon} ${card.tone}`} aria-hidden="true"></i>
                                        </div>
                                        <p className={`mt-2 text-2xl font-bold ${card.tone}`}>{card.value}</p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className='lg:flex gap-3'>

                       {
                        stats?.map((item: any, index) => {
                            return (
                                <div key={index} className='text-gray-900 mx-4 h-44 lg:mx-0 bg-white p-3 basis-1/5 shadow-sm rounded mb-4'>
                                    <h1 className='font-bold mb-4'>{item.name}</h1>
                                    <div className='flex gap-3 items-center'>
                                        <i className="fas fa-ticket fa-3x text-sky-500"></i>
                                        <p className='text-2xl'>{item.total}</p>
                                    </div>
                                </div>
                            )
                        })
                       }
                    </div>

                    <div className="bg-white overflow-hidden shadow-sm mx-4 lg:mx-0 rounded mb-6">
                        <div className='text-end p-3'>
                            <a href="/dashboard/export-qr" className="bg-sky-900 rounded ms-6 px-3 py-2 text-white me-3">Export Data</a>
                            <button className='bg-red-500 text-white py-2 px-5 rounded' onClick={() => setOpen(!isOpen)}>Add User</button>
                        </div>
                        <div className="relative overflow-x-auto">
                            <table className="w-full text-sm text-left text-gray-500">
                                <thead className="text-xs text-gray-700 uppercase bg-gray-50">
                                    <tr>
                                        <th scope="col" className="px-6 py-3">#</th>
                                        <th scope="col" className="px-6 py-3">Name</th>
                                        <th scope="col" className="px-6 py-3">Email</th>
                                        {/* <th scope="col" className="px-6 py-3">Phone</th> */}
                                        <th scope="col" className="px-6 py-3">Type</th>
                                        <th scope="col" className="px-6 py-3">Buyer</th>
                                        <th scope="col" className="px-6 py-3">Total</th>
                                        <th scope="col" className="px-6 py-3">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {
                                        models.data.map((model: any, index: number) => {
                                            return (
                                                <tr className="bg-white border-b" key={index}>
                                                    <td className="px-6 py-4"> {index + 1} </td>
                                                    <td className="px-6 py-4 font-bold"> {model.booker.name} </td>
                                                    <td className="px-6 py-4"> {model.booker.email} </td>
                                                    <td className="px-6 py-4"> {model.category?.name || 'NA'} </td>
                                                    <td className="px-6 py-4"> {model.booker.is_buyer ? 'YES' : 'NO'} </td>
                                                    <td className="px-6 py-4"> {getTotalTickets(model)} 
                                                    </td>
                                                    <td className="px-6 py-4"> {getDate(model) || 'N/A'} </td>
                                                </tr>
                                            )
                                        })
                                    }

                                    {
                                        models.data.length == 0 && (<tr>
                                            <td className='text-center pt-5' colSpan={8}>No Records Found</td>
                                        </tr>)
                                    }
                                </tbody>
                            </table>
                        </div>

                        <div className='px-6 py-3'>
                            <PageLink links={models.links}></PageLink>
                        </div>
                    </div>
                </div>
            </div>

        </AuthenticatedLayout>
    );
}
