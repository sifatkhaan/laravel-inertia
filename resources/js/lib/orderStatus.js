/** Order and parcel states in the customer's words: [label, badge tone]. */
export const ORDER_STATUS = {
    pending: ['Waiting for confirmation', 'warning'],
    processing: ['On its way to you', 'sage'],
    completed: ['Completed', 'success'],
    cancelled: ['Cancelled', 'neutral'],
};

export const PARCEL_STATUS = {
    pending: ['Waiting for the artist', 'warning'], confirmed: ['Being packed', 'clay'], packed: ['Packed', 'clay'],
    picked_up: ['On the way', 'sage'], in_transit: ['On the way', 'sage'], out_for_delivery: ['Out for delivery', 'sage'],
    delivered: ['Delivered', 'success'], completed: ['Delivered', 'success'], cancelled: ['Cancelled', 'neutral'],
    delivery_failed: ['Delivery failed', 'danger'],
};

/** Each step of a parcel's history, for the timeline. */
export const PARCEL_STEP = {
    pending: 'Order placed', confirmed: 'The artist confirmed it', packed: 'Packed', picked_up: 'Handed to the courier',
    in_transit: 'On the way', out_for_delivery: 'Out for delivery', delivered: 'Delivered', completed: 'Completed',
    cancelled: 'Cancelled', delivery_failed: 'Delivery failed',
};
