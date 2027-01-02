/**
 * Where the app talks to. Override with EXPO_PUBLIC_API_URL in mobile/.env
 * (e.g. your Mac's LAN IP when testing on a real phone, or a staging server).
 * The iOS simulator reaches the Mac's localhost directly.
 */
const DEV_URL = 'http://127.0.0.1:8741';
const PROD_URL = 'https://apnainvoice.com';

export const WEB_URL = (process.env.EXPO_PUBLIC_WEB_URL || (__DEV__ ? DEV_URL : PROD_URL)).replace(/\/$/, '');
export const API_URL = (process.env.EXPO_PUBLIC_API_URL || `${WEB_URL}/api`).replace(/\/$/, '');

export const LINKS = {
  privacy: `${WEB_URL}/privacy`,
  terms: `${WEB_URL}/terms`,
  refund: `${WEB_URL}/refund`,
  cookies: `${WEB_URL}/cookies`,
  contact: `${WEB_URL}/contact`,
  // Forwards to the current YouTube tutorial (config/tutorial.php on the website).
  tutorial: `${WEB_URL}/tutorial`,
  forgotPassword: `${WEB_URL}/forgot-password`,
  web: WEB_URL,
};

/**
 * Official government sources for the GST rules the app applies. Google Play's Misleading Claims
 * policy requires apps that present government information to link to the original source and to
 * say they are not a government entity — see docs/mobile/store/play-listing.md.
 */
export const GOV_SOURCES = [
  { label: 'GST portal (GSTN)', sub: 'gst.gov.in, returns, GSTIN, filing', url: 'https://www.gst.gov.in' },
  { label: 'CBIC GST', sub: 'cbic-gst.gov.in, GST Acts, rules, rate notifications', url: 'https://cbic-gst.gov.in' },
  { label: 'E-way bill system', sub: 'ewaybillgst.gov.in', url: 'https://ewaybillgst.gov.in' },
  { label: 'GST services search', sub: 'services.gst.gov.in, verify a GSTIN', url: 'https://services.gst.gov.in/services/searchtp' },
] as const;

/** One-line version for the first screens, shown before log in. */
export const GOV_DISCLAIMER_SHORT =
  'Not a government app. Apna Invoice is made by a private company and does not represent the Government of India, GSTN or CBIC.';

export const GOV_DISCLAIMER =
  'Apna Invoice is made by a private company. It does not represent, and is not affiliated with or endorsed by, the Government of India, GSTN or CBIC. GST rates, rules and return formats come from the official sources below. Always confirm there and file your returns on the GST portal.';

/** Features that need API work before they can be switched on (see docs/mobile/07). */
export const FEATURES = {
  googleSignIn: false,
};
