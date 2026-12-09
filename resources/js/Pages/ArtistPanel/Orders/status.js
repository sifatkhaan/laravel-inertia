/** Parcel steps as the artist sees them: [label, badge tone]. */
export const PARCEL_STATUS = {
  pending: ['Confirm it', 'warning'],
  confirmed: ['Pack it', 'clay'],
  packed: ['Send it', 'clay'],
  picked_up: ['With the courier', 'sage'],
  in_transit: ['On the way', 'sage'],
  out_for_delivery: ['Out for delivery', 'sage'],
  delivery_failed: ['Delivery failed', 'danger'],
  delivered: ['Delivered', 'success'],
  completed: ['Completed', 'success'],
  cancelled: ['Cancelled', 'neutral'],
}

export const COURIERS = { pathao: 'Pathao', steadfast: 'Steadfast', other: 'Other courier' }
