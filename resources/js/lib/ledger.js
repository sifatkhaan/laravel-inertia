/** Ledger lines (step 4.1): kind → label. Kinds come from the line's key, or its type. */
export const LEDGER_KIND = {
  sale: 'Sale',
  commission: 'Commission',
  giftwrap: 'Gift wrap',
  packing: 'Fragile packing',
  refund: 'Refund',
  payout: 'Payout',
  adjustment: 'Adjustment',
}
