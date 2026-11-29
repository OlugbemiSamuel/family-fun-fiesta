export type FiestaCategory = {
    id: number;
    name: string;
    amount: number | string;
    image?: string | null;
    description?: string | null;
    admits?: number | null;
    capacity?: number | null;
    is_active?: boolean | number;
    event?: string | null;
    slug?: string | null;
    sort_order?: number | null;
};

export type FiestaBookingCount = {
    id: number;
    total: number;
    quantity?: number;
};

export type FiestaFaq = {
    question: string;
    answer: string;
};

export type FiestaEvent = {
    title: string;
    tagline: string;
    date: string;
    time: string;
    venue: string;
    address: string;
    images: string[];
    logo: string;
    enquiries: string[];
    social: string;
    faqs?: FiestaFaq[];
};

export type FiestaInvitee = {
    name: string;
    email: string;
};

export type FiestaAttendee = {
    name: string;
    email: string;
};

export type FiestaCheckoutFormData = {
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
    attendees: FiestaAttendee[];
};
