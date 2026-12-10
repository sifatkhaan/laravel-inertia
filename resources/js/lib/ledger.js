/** Ledger lines (step 4.1): kind → label. Kinds come from the line's key, or its type. */
export const LEDGER_KIND = {
  sale: 'Sale',
  commission: 'Commission',
  giftwrap: 'Gift wrap',
  packing: 'Fragile packing',
  refund: 'Refund to the buyer',
  returnhold: 'Held for a return',
  returnback: 'Return hold ended',
  payout: 'Withdrawal',
  payout_back: 'Withdrawal returned',
  adjustment: 'Adjustment',
}

/** Withdrawals (step 4.2): status → [label, badge tone]. */
export const PAYOUT_STATUS = {
  scheduled: ['Set up automatically', 'warning'],
  requested: ['Waiting to be sent', 'warning'],
  processing: ['Being sent', 'sage'],
  paid: ['Sent', 'success'],
  rejected: ['Not sent', 'danger'],
  cancelled: ['Cancelled', 'neutral'],
}

export const PAYOUT_TYPES = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' }

/** Returns (step 4.3): status → [label, badge tone]. */
export const RETURN_STATUS = {
  requested: ['Return asked for', 'warning'],
  approved: ['Accepted: coming back', 'sage'],
  received: ['Accepted: refund on its way', 'sage'],
  refunded: ['Refunded', 'success'],
  rejected: ['Return not accepted', 'danger'],
}

export const RETURN_REASONS = {
  damaged: 'It arrived damaged',
  not_as_described: 'It is not as described',
  wrong_item: 'I got the wrong artwork',
  other: 'Something else',
}
