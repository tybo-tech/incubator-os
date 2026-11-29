const REMOTE_API_BASE = 'https://app.rbttacesd.co.za/api/';
const API_OVERRIDE_KEY = 'ios:api-base';

/**
 * The application always targets production. A local run can still point at the
 * Docker API without rebuilding by setting:
 *   localStorage.setItem('ios:api-base', 'http://localhost:8080/')
 * and remove it with localStorage.removeItem('ios:api-base').
 */
function readStorageOverride(key: string): string | null {
  try {
    if (typeof localStorage === 'undefined') return null;
    const value = localStorage.getItem(key)?.trim();
    return value ? value : null;
  } catch {
    return null;
  }
}

function normaliseBaseUrl(value: string): string {
  return value.endsWith('/') ? value : `${value}/`;
}

const apiBaseOverride = readStorageOverride(API_OVERRIDE_KEY);

export const Constants = {
  Currency: 'ZAR', // Fixed: Use proper ISO currency code for South African Rand
  LocalUser: 'currentUser',
  // Production API: https://app.rbttacesd.co.za/api/
  // Alternate production API: https://incubatoros.tybo.co.za/api/
  ApiBase: apiBaseOverride ? normaliseBaseUrl(apiBaseOverride) : REMOTE_API_BASE,

  // Live visitor sign-in data (separate legacy data-item service, not the
  // Incubator OS database). Public JSON endpoint with CORS enabled.
  VisitorsApiUrl:
    readStorageOverride('ios:visitors-api') ??
    'https://rbttacesd.co.za/api/api/data-item/list.php',
  VisitorsTable: 'Visitors',

  // This is for admins, advisors, and any user that needs to see all companies.
  // It should not be used for regular users.
  MainCompanyId: 99,

  Images: {
    South32Logo: 'https://api.rbttacesd.co.za/image-library/south32-logo.png',
    Yes: 'https://api.rbttacesd.co.za/image-library/yes.png',
    No: 'https://api.rbttacesd.co.za/image-library/no.png',
  },
};
