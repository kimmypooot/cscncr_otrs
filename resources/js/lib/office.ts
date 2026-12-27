/** Who to contact and where the main CSC website is. The maintenance page shows the same email and phone. */
export const OFFICE = {
    name: 'CSC NCR Human Resource Division',
    email: 'roncr.hrd@csc.gov.ph',
    phone: '(02) 8781-1156',
    phoneHref: 'tel:+63287811156',
} as const;

/** Kept on the main CSC website, so a copy here never goes out of date. */
export const GOVERNMENT_LINKS = [
    {
        label: 'Transparency Seal',
        href: 'https://web.csc.gov.ph/iTransparency/transparency.php',
    },
    {
        label: "Citizen's Charter (PDF)",
        href: 'https://csc.gov.ph/phocadownload/userupload/paio/citizens_charter/2023/CSC_CC_5th%20Edition_2023.pdf',
    },
    { label: 'CSC website', href: 'https://www.csc.gov.ph/' },
] as const;

const clock = new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila',
    weekday: 'long',
    month: 'long',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
});

export const manilaTime = (now: Date) => clock.format(now);
