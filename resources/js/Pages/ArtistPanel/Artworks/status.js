/** Artwork statuses as the artist sees them: label, badge colour and what happens next. */
export const STATUS = {
  draft: { label: 'Draft', tone: 'neutral', help: 'Only you can see this. Add photos and send it for review when it is ready.' },
  processing: { label: 'Preparing photos', tone: 'neutral', help: 'We are preparing your photos.' },
  pending_review: { label: 'Waiting for review', tone: 'warning', help: 'Our team is checking it. You will hear from us, usually within two working days.' },
  changes_requested: { label: 'Changes asked', tone: 'clay', help: 'Our team asked for some changes. Make them and send it again.' },
  approved: { label: 'On sale', tone: 'success', help: 'Buyers can see and buy it. You can still change the price.' },
  rejected: { label: 'Not accepted', tone: 'danger', help: 'This artwork was not accepted for the shop.' },
  archived: { label: 'Hidden', tone: 'neutral', help: 'Hidden from the shop. Put it back on sale at any time.' },
}
