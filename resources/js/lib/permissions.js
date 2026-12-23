// Mirrors App\Enums\Permission names shared by HandleInertiaRequests.
export const PERMISSIONS = {
  ACCESS_ADMIN_PANEL: 'access admin panel',
  MANAGE_ARTISTS: 'manage artists',
  MANAGE_CATALOG: 'manage catalog',
  MANAGE_CONTENT: 'manage content',
  MANAGE_ORDERS: 'manage orders',
  MANAGE_COUPONS: 'manage coupons',
  MODERATE_MESSAGES: 'moderate messages',
  MODERATE_REVIEWS: 'moderate reviews',
  HANDLE_COPYRIGHT_REPORTS: 'handle copyright reports',
  MANAGE_PAYOUTS: 'manage payouts',
  MANAGE_SETTINGS: 'manage settings',
  MANAGE_USERS: 'manage users',
  REVIEW_ARTWORKS: 'review artworks',
  VERIFY_PAYMENTS: 'verify payments',
  VIEW_REPORTS: 'view reports',
  VIEW_ACTIVITY_LOG: 'view activity log',
}

export function can(user, permission) {
  return Boolean(user?.permissions?.includes(permission))
}

export function hasRole(user, role) {
  return Boolean(user?.roles?.includes(role))
}
