/** Ledger lines (step 4.1): kind → label. Kinds come from the line's key, or its type. */
export const LEDGER_KIND = {
  sale: 'Sale',
  commission: 'Commission',
  giftwrap: 'Gift wrap',
  packing: 'Fragile packing',
  refund: 'Refund',
  payout: 'Withdrawal',
  payout_back: 'Withdrawal returned',
  adjustment: 'Adjustment',
}

/** Withdrawals (step 4.2): status → [label, badge tone]. */
export const PAYOUT_STATUS = {
  requested: ['Waiting to be sent', 'warning'],
  processing: ['Being sent', 'sage'],
  paid: ['Sent', 'success'],
  rejected: ['Not sent', 'danger'],
  cancelled: ['Cancelled', 'neutral'],
}

export const PAYOUT_TYPES = { bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', bank: 'Bank account' }
