/** A collection is a filter of the shop: /shop?category=paintings or /shop?category=paintings&sub=watercolour. */
export function collectionUrl(category, sub = null) {
  if (!category?.slug) return '/shop'
  const params = new URLSearchParams({ category: category.slug })
  if (sub?.slug) params.set('sub', sub.slug)
  return `/shop?${params}`
}
