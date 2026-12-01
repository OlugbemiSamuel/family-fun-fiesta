import type { FiestaCategory, FiestaEvent } from "@/types/fiesta";

export const DEFAULT_EVENT: FiestaEvent = {
    title: "Family Fun Fiesta 2026",
    tagline: "A World of Wonders",
    date: "Saturday, December 26, 2026",
    time: "12PM – 7PM",
    venue: "The Darlington Hall",
    address:
        "Plot CDE Industrial Crescent, Off Town Planning Way, Ilupeju, Lagos.",
    images: ["images/2026/event-poster.jpg"],
    logo: "images/2026/logo-optimized.jpg",
    enquiries: ["081 5421 0122", "081 0508 8877"],
    social: "@familyfunfiesta",
    faqs: [],
};

const FALLBACK_TICKET_IMAGES: Record<string, string> = {
    standard: "images/2026/tickets/standard-optimized.jpg",
    "group-of-3": "images/2026/tickets/group-of-3-optimized.webp",
    "group-of-5": "images/2026/tickets/group-of-5-optimized.webp",
};

const OPTIMIZED_TICKET_IMAGE_PATHS: Record<string, string> = {
    "images/2026/tickets/standard.jpg": FALLBACK_TICKET_IMAGES.standard,
    "images/2026/tickets/group-of-3.jpg": FALLBACK_TICKET_IMAGES["group-of-3"],
    "images/2026/tickets/group-of-5.jpg": FALLBACK_TICKET_IMAGES["group-of-5"],
};

export function assetUrl(path?: string | null, fallback = ""): string {
    const value = path?.trim() || fallback;

    if (!value) return "";
    if (/^(https?:)?\/\//i.test(value) || value.startsWith("data:"))
        return value;

    return `/${value.replace(/^\/+/, "")}`;
}

export function categoryImage(category: FiestaCategory): string {
    if (category.image) {
        const path = category.image.replace(/^\/+/, "");
        return assetUrl(OPTIMIZED_TICKET_IMAGE_PATHS[path] || category.image);
    }

    const key = (category.slug || category.name || "")
        .toLowerCase()
        .replace(/\s+/g, "-");
    return assetUrl(
        FALLBACK_TICKET_IMAGES[key] || FALLBACK_TICKET_IMAGES.standard,
    );
}

export function formatNaira(value: number | string | null | undefined): string {
    const amount = Number(value ?? 0);
    return `₦${Number.isFinite(amount) ? amount.toLocaleString("en-NG") : "0"}`;
}

export function categorySold(
    category: FiestaCategory,
    bookings: { id: number; total?: number; quantity?: number }[],
): number {
    const booking = bookings.find(
        (item) => Number(item.id) === Number(category.id),
    );
    return Number(booking?.quantity ?? booking?.total ?? 0);
}

export function categoryRemaining(
    category: FiestaCategory,
    bookings: { id: number; total?: number; quantity?: number }[],
): number | null {
    const capacity = Number(category.capacity ?? 0);

    if (!capacity) return null;

    return Math.max(0, capacity - categorySold(category, bookings));
}

export function categorySlug(category: FiestaCategory): string {
    return (category.slug || category.name || "")
        .toLowerCase()
        .replace(/\s+/g, "-");
}

export function categoryIsGroup(
    category?: FiestaCategory | null,
): boolean {
    if (!category) return false;

    const slug = categorySlug(category);
    const name = (category.name || "").toLowerCase();

    return (
        slug.includes("group-of-3") ||
        slug.includes("group-of-5") ||
        name.includes("group of 3") ||
        name.includes("group of 5")
    );
}

/**
 * Unique QRs issued per purchased ticket: Standard 1, Group of 3 = 4
 * (3 + 1 bonus adult), Group of 5 = 6 (5 + 1 bonus adult).
 */
export function categoryAdmissionsPerTicket(
    category?: FiestaCategory | null,
): number {
    if (!category) return 1;

    const base = Math.max(1, Number(category.admits ?? 1));

    return base + (categoryIsGroup(category) ? 1 : 0);
}

