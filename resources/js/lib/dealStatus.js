/** Price offers and viewings (step 3.9): status → [label, badge tone]. */
export const OFFER_STATUS = {
  pending: ['Waiting for the artist', 'warning'],
  countered: ['Final price from the artist', 'warning'],
  counter_declined: ['Final price declined', 'neutral'],
  accepted: ['Accepted', 'success'],
  rejected: ['Declined', 'danger'],
  withdrawn: ['Withdrawn', 'neutral'],
  expired: ['Ended', 'neutral'],
  used: ['Bought', 'sage'],
}

export const VIEWING_STATUS = {
  requested: ['Waiting for the artist', 'warning'],
  confirmed: ['Confirmed', 'success'],
  declined: ['Declined', 'danger'],
  cancelled: ['Cancelled', 'neutral'],
}

/** Viewings happen in Bangladesh, so times are shown and typed in Dhaka time whatever the device's clock (config app.local_timezone). */
export const LOCAL_TZ = 'Asia/Dhaka'

export function when(locale, value) {
  return new Date(value).toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', timeZone: LOCAL_TZ })
}

/** "2026-12-13T16:00" in Dhaka time, for a datetime-local box. */
export function localInput(value) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: LOCAL_TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
    .formatToParts(new Date(value)).map((p) => [p.type, p.value]))
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`
}
