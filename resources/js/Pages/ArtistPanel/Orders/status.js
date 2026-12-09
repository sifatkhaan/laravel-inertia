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

/** White-glove parcels (step 3.8) are carried by hand, not by a courier. */
export const HAND_CARRIERS = { artist: 'I will hand it over myself', platform: 'Borno Bilash will collect and hand it over' }

export const TIERS = {
  secured: ['Secured delivery', 'Worth over :amount: send it with the courier\'s valuables service. It is insured, and the customer gives a code only after checking it.'],
  white_glove: ['Hand delivery', 'A very valuable piece: it is handed over in person at an agreed time, insured, against the customer\'s code. No courier.'],
}
