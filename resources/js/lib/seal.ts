import { home } from '@/routes';

/** Built from a route helper because the app lives in a subdirectory: "/assets/…" is the legacy site. */
export const sealUrl = home().url.replace(/\/$/, '') + '/assets/csc-seal.png';
