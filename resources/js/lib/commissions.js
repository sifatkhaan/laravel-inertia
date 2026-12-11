// Custom artwork request states (step 5.5): label and badge tone.
export const COMMISSION_STATUS = {
  requested: ['Waiting for the artist', 'warning'],
  quoted: ['Price sent', 'info'],
  deposit: ['Advance to pay', 'warning'],
  making: ['Being made', 'info'],
  ready: ['Ready to buy', 'success'],
  declined: ['Declined', 'neutral'],
  cancelled: ['Cancelled', 'neutral'],
  expired: ['Time ran out', 'neutral'],
}
