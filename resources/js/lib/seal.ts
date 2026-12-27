import { home } from '@/routes';

/** Built from a route helper because the app lives in a subdirectory: "/assets/…" is the legacy site. */
const assets = home().url.replace(/\/$/, '') + '/assets';

export const sealUrl = `${assets}/csc-seal.png`;

/** The CSC NCR office, behind the login panels and the top of the home page. */
const buildingUrl = `${assets}/csc-ncr-building.jpg`;

/** The old system's login panel: the building under a tint from the CSC blue to the CSC red. */
export const loginBackground = {
    backgroundImage: [
        'radial-gradient(circle at 15% 100%, rgb(236 28 45 / 0.35), transparent 55%)',
        'linear-gradient(160deg, rgb(26 32 96 / 0.92) 0%, rgb(42 51 143 / 0.88) 45%, rgb(236 28 45 / 0.55) 100%)',
        `url("${buildingUrl}")`,
    ].join(', '),
};

/** The same for the home page, with a darker red: on a phone, small white text reaches that corner. */
export const heroBackground = {
    backgroundImage: [
        'linear-gradient(160deg, rgb(26 32 96 / 0.92) 0%, rgb(42 51 143 / 0.85) 50%, rgb(160 19 31 / 0.8) 100%)',
        `url("${buildingUrl}")`,
    ].join(', '),
};
