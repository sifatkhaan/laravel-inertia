import { Head, Link, router, usePage } from '@inertiajs/react'
import { Drawer, Slider } from 'antd'
import debounce from 'lodash/debounce'
import { useEffect, useMemo, useState } from 'react'
import { FiCheck, FiChevronDown, FiSliders, FiX } from 'react-icons/fi'
import ArtworkCard from '../components/ArtworkCard'
import Button from '../components/ui/Button'
import Container from '../components/ui/Container'
import Pagination from '../components/ui/Pagination'
import { useT } from '../lib/i18n'
import { collectionUrl } from '../lib/collections'

const KINDS = { painting: 'Painting', sketch: 'Drawing or sketch', sculpture: 'Sculpture', photography: 'Photograph', digital: 'Digital art', craft: 'Craft' }
const SIZES = { small: 'Small (under 45 cm)', medium: 'Medium (45–90 cm)', large: 'Large (over 90 cm)' }
const SHAPES = { landscape: 'Landscape', portrait: 'Portrait', square: 'Square' }
const COLORS = {
  red: ['Red', '#c8403a'], orange: ['Orange', '#e07b2a'], yellow: ['Yellow', '#e8c235'], green: ['Green', '#4c8b4f'],
  blue: ['Blue', '#2f69ad'], purple: ['Purple', '#7a4fa3'], pink: ['Pink', '#e18aa8'], brown: ['Brown', '#86592f'],
  black: ['Black', '#222222'], white: ['White', '#ffffff'], grey: ['Grey', '#9a9a9a'],
}
const SORTS = { newest: 'Newest', price_asc: 'Price: low to high', price_desc: 'Price: high to low', popular: 'Most popular', rating: 'Best rated' }
const LISTS = ['kind', 'material', 'style', 'subject', 'size', 'orientation', 'color', 'artist', 'district']
const SHIP = [3, 7, 14]

/** Filters → address bar values: lists as "a,b", empty ones left out. */
function toQuery(filters) {
  return Object.fromEntries(Object.entries(filters)
    .filter(([, v]) => v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && !v.length))
    .map(([k, v]) => [k, Array.isArray(v) ? v.join(',') : v]))
}

function Section({ title, children, open = true, count = 0 }) {
  return (
    <details open={open} className='group border-b border-paper-300 py-4'>
      <summary className='flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden'>
        <span>{title}{count > 0 && <span className='ml-2 rounded-full bg-sage-600 px-1.5 text-xs text-white'>{count}</span>}</span>
        <FiChevronDown aria-hidden className='transition group-open:rotate-180' />
      </summary>
      <div className='pt-3'>{children}</div>
    </details>
  )
}

function Chip({ on, onClick, children, count }) {
  const { n } = useT()
  return (
    <button type='button' aria-pressed={on} onClick={onClick}
      className={`inline-flex items-center gap-1 rounded-full border px-3 py-1 text-sm transition ${on
        ? 'border-sage-600 bg-sage-600 text-white' : 'border-paper-400 bg-white text-ink-muted hover:border-sage-500 hover:text-ink'}`}>
      {on && <FiCheck aria-hidden />}{children}
      {count !== undefined && <span className={on ? 'text-white/80' : 'text-ink-muted/70'}>({n(count)})</span>}
    </button>
  )
}

function PriceFilter({ bounds, filters, apply }) {
  const { t, taka } = useT()
  const low = bounds.min
  const high = Math.max(bounds.max, bounds.min + 100)
  const current = () => [Number(filters.price_min ?? low), Number(filters.price_max ?? high)]
  const [range, setRange] = useState(current)
  useEffect(() => setRange(current()), [filters.price_min, filters.price_max, low, high])
  const send = useMemo(() => debounce((value) => apply({
    price_min: value[0] > low ? value[0] : null,
    price_max: value[1] < high ? value[1] : null,
  }), 600), [apply, low, high])
  useEffect(() => () => send.cancel(), [send])

  return (
    <div>
      <Slider range min={low} max={high} step={100} value={range} aria-label={t('Price')}
        onChange={(value) => { setRange(value); send(value) }} tooltip={{ formatter: taka }} />
      <p className='text-sm text-ink-muted'>{taka(range[0])} – {taka(range[1])}</p>
    </div>
  )
}

function Filters({ filters, options, category, apply, toggle }) {
  const { t, n } = useT()
  const { categories = [] } = usePage().props
  const [allArtists, setAllArtists] = useState(false)
  const list = (key) => filters[key] ?? []
  const on = (key, value) => list(key).includes(value)
  const chips = (key, items, label = (o) => o.label) => (
    <div className='flex flex-wrap gap-2'>
      {items.map((o) => <Chip key={o.value} on={on(key, o.value)} count={o.count} onClick={() => toggle(key, o.value)}>{label(o)}</Chip>)}
    </div>
  )
  const single = (key, value, label) => (
    <Chip key={value} on={filters[key] === value} onClick={() => apply({ [key]: filters[key] === value ? null : value })}>{label}</Chip>
  )
  const current = categories.find((c) => c.id === category?.id)
  const subId = category?.subcategory?.id
  const catLink = (href, label, active) => (
    <Link href={href} preserveScroll className={`block rounded px-3 py-1.5 text-sm ${active ? 'bg-sage-100 font-semibold text-sage-800' : 'text-ink-muted hover:bg-paper-200 hover:text-ink'}`}>{label}</Link>
  )
  const artists = allArtists ? options.artist : options.artist.slice(0, 8)

  return (
    <div>
      <Section title={t('Collections')}>
        <div className='space-y-0.5'>
          {catLink('/shop', t('All artworks'), !category)}
          {categories.map((cat) => (
            <div key={cat.id}>
              {catLink(collectionUrl(cat), cat.name, cat.id === category?.id && !subId)}
              {cat.id === category?.id && current?.children?.length > 0 && (
                <div className='ml-3 mt-0.5 space-y-0.5 border-l border-paper-300 pl-2'>
                  {current.children.map((sub) => <div key={sub.id}>{catLink(collectionUrl(cat, sub), sub.name, subId === sub.id)}</div>)}
                </div>
              )}
            </div>
          ))}
        </div>
      </Section>
      {options.price.max > 0 && (
        <Section title={t('Price')} count={filters.price_min || filters.price_max ? 1 : 0}>
          <PriceFilter bounds={options.price} filters={filters} apply={apply} />
        </Section>
      )}
      {options.kind.length > 1 && <Section title={t('Type')} count={list('kind').length}>{chips('kind', options.kind, (o) => t(KINDS[o.value] ?? o.value))}</Section>}
      {options.material.length > 0 && <Section title={t('Medium')} count={list('material').length}>{chips('material', options.material)}</Section>}
      {options.style.length > 0 && <Section title={t('Style')} count={list('style').length}>{chips('style', options.style)}</Section>}
      {options.subject.length > 0 && <Section title={t('Subject')} count={list('subject').length}>{chips('subject', options.subject)}</Section>}
      {options.size.length > 0 && <Section title={t('Size')} count={list('size').length}>{chips('size', options.size, (o) => t(SIZES[o.value]))}</Section>}
      {options.orientation.length > 0 && <Section title={t('Shape')} count={list('orientation').length}>{chips('orientation', options.orientation, (o) => t(SHAPES[o.value]))}</Section>}
      {options.color.length > 0 && (
        <Section title={t('Colour')} count={list('color').length}>
          <div className='flex flex-wrap gap-2.5'>
            {options.color.map((o) => {
              const [label, hex] = COLORS[o.value]
              const active = on('color', o.value)
              return (
                <button key={o.value} type='button' aria-pressed={active} onClick={() => toggle('color', o.value)}
                  title={`${t(label)} (${n(o.count)})`} aria-label={`${t(label)} (${n(o.count)})`}
                  className={`flex h-9 w-9 items-center justify-center rounded-full border ${active ? 'ring-2 ring-sage-600 ring-offset-2' : 'border-paper-400'}`}
                  style={{ background: hex }}>
                  {active && <FiCheck aria-hidden className={['white', 'yellow'].includes(o.value) ? 'text-ink' : 'text-white'} />}
                </button>
              )
            })}
          </div>
        </Section>
      )}
      {options.artist.length > 1 && (
        <Section title={t('Artist')} count={list('artist').length}>
          {chips('artist', artists)}
          {options.artist.length > 8 && (
            <button type='button' className='mt-2 text-sm text-sage-700 underline' onClick={() => setAllArtists(!allArtists)}>
              {allArtists ? t('Show fewer') : t('Show all :count', { count: n(options.artist.length) })}
            </button>
          )}
        </Section>
      )}
      {options.district.length > 0 && <Section title={t('Artist’s district')} open={false} count={list('district').length}>{chips('district', options.district)}</Section>}
      {options.edition.length > 1 && (
        <Section title={t('Original or print')} count={filters.edition ? 1 : 0}>
          <div className='flex flex-wrap gap-2'>{single('edition', 'original', t('Original'))}{single('edition', 'print', t('Print'))}</div>
        </Section>
      )}
      <Section title={t('More')} open={false} count={['framed', 'available', 'sale', 'rating', 'ship'].filter((k) => filters[k]).length}>
        <div className='space-y-4'>
          <div className='flex flex-wrap gap-2'>{single('available', 'in_stock', t('In stock'))}{single('available', 'sold', t('Sold'))}</div>
          <div className='flex flex-wrap gap-2'>{single('framed', 'yes', t('Framed'))}{single('framed', 'no', t('Not framed'))}</div>
          <div className='flex flex-wrap gap-2'>{single('sale', '1', t('On discount'))}{single('rating', 4, t('Rated 4★ and up'))}</div>
          <div>
            <p className='mb-2 text-sm text-ink-muted'>{t('Ready to send within')}</p>
            <div className='flex flex-wrap gap-2'>{SHIP.map((d) => single('ship', d, t(':count days', { count: n(d) })))}</div>
          </div>
        </div>
      </Section>
    </div>
  )
}

/** The choices in use, each with a ×, so one tap removes it. */
function ActiveFilters({ filters, options, apply, toggle, clear }) {
  const { t, n, taka } = useT()
  const label = (key, value) => {
    const found = options[key]?.find?.((o) => o.value === value)
    if (key === 'kind') return t(KINDS[value] ?? value)
    if (key === 'size') return t(SIZES[value] ?? value)
    if (key === 'orientation') return t(SHAPES[value] ?? value)
    if (key === 'color') return t(COLORS[value]?.[0] ?? value)
    return found?.label ?? value
  }
  const chips = []
  LISTS.forEach((key) => (filters[key] ?? []).forEach((value) => chips.push([`${key}-${value}`, label(key, value), () => toggle(key, value)])))
  if (filters.price_min || filters.price_max) {
    chips.push(['price', `${taka(filters.price_min ?? options.price.min)} – ${taka(filters.price_max ?? options.price.max)}`, () => apply({ price_min: null, price_max: null })])
  }
  const singles = {
    edition: { original: t('Original'), print: t('Print') },
    framed: { yes: t('Framed'), no: t('Not framed') },
    available: { in_stock: t('In stock'), sold: t('Sold') },
    sale: { 1: t('On discount') },
    rating: { 4: t('Rated 4★ and up'), 3: t('Rated 3★ and up') },
  }
  Object.entries(singles).forEach(([key, names]) => filters[key] && chips.push([key, names[filters[key]], () => apply({ [key]: null })]))
  if (filters.q) chips.unshift(['q', `“${filters.q}”`, () => apply({ q: null })])
  if (filters.ship) chips.push(['ship', t('Ready within :count days', { count: n(filters.ship) }), () => apply({ ship: null })])
  if (!chips.length) return null

  return (
    <div className='mb-6 flex flex-wrap items-center gap-2'>
      {chips.map(([key, text, remove]) => (
        <button key={key} type='button' onClick={remove} aria-label={t('Remove filter :name', { name: text })}
          className='inline-flex items-center gap-1 rounded-full bg-sage-100 px-3 py-1 text-sm text-sage-800 hover:bg-sage-200'>
          {text} <FiX aria-hidden />
        </button>
      ))}
      <button type='button' onClick={clear} className='px-2 text-sm text-ink-muted underline hover:text-ink'>{t('Clear all')}</button>
    </div>
  )
}

export default function Shop({ items, filters, options, category }) {
  const { t, n } = useT()
  const [open, setOpen] = useState(false)
  const total = items.meta?.total ?? 0
  const path = '/shop'
  const keep = category ? { category: category.slug, ...(category.subcategory ? { sub: category.subcategory.slug } : {}) } : {}

  const apply = useMemo(() => (changes) => router.get(path, { ...keep, ...toQuery({ ...filters, ...changes }) }, {
    preserveState: true, preserveScroll: true, replace: true,
  }), [filters, category?.slug, category?.subcategory?.slug])
  const toggle = (key, value) => {
    const current = filters[key] ?? []
    apply({ [key]: current.includes(value) ? current.filter((v) => v !== value) : [...current, value] })
  }
  const clear = () => router.get(path, { ...keep, ...(filters.sort ? { sort: filters.sort } : {}) }, { preserveScroll: true })
  const used = Object.keys(filters).filter((k) => !['sort', 'price_min', 'price_max'].includes(k)).length
    + (filters.price_min || filters.price_max ? 1 : 0)
  const title = filters.q
    ? t('Results for “:q”', { q: filters.q })
    : category ? (category.subcategory?.name ?? category.name) : t('All artworks')
  // While searching, the best matches come first unless another order is chosen.
  const defaultSort = filters.q ? 'relevance' : 'newest'
  const panel = <Filters filters={filters} options={options} category={category} apply={apply} toggle={toggle} />

  return (
    <Container className='py-10 md:py-14'>
      <Head title={title} />
      <div className='mb-6 flex items-end justify-between gap-4 border-b border-paper-300 pb-6'>
        <div className='min-w-0'>
          <p className='eyebrow mb-2'>{category?.subcategory ? category.name : t('Shop')}</p>
          <h1 className='break-words text-4xl font-semibold md:text-5xl'>{title}</h1>
        </div>
        <p className='shrink-0 text-sm text-ink-muted' aria-live='polite'>{t(total === 1 ? ':count artwork' : ':count artworks', { count: n(total) })}</p>
      </div>

      <div className='mb-6 flex items-center justify-between gap-3'>
        <Button variant='outline' size='sm' className='lg:hidden' onClick={() => setOpen(true)}>
          <FiSliders aria-hidden /> {t('Filter')}{used > 0 && ` (${n(used)})`}
        </Button>
        <label className='ml-auto flex items-center gap-2 text-sm text-ink-muted'>
          <span className='hidden sm:inline'>{t('Sort by')}</span>
          <select value={filters.sort ?? defaultSort} onChange={(e) => apply({ sort: e.target.value === defaultSort ? null : e.target.value })}
            aria-label={t('Sort by')} className='rounded border border-paper-400 bg-white py-1.5 pl-3 pr-8 text-sm text-ink focus:border-sage-500 focus:ring-sage-500'>
            {filters.q && <option value='relevance'>{t('Best match')}</option>}
            {Object.entries(SORTS).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
          </select>
        </label>
      </div>

      <div className='flex gap-10'>
        <aside className='hidden w-64 shrink-0 lg:block' aria-label={t('Filters')}>{panel}</aside>

        <div className='min-w-0 flex-1'>
          <ActiveFilters filters={filters} options={options} apply={apply} toggle={toggle} clear={clear} />
          {items.data?.length ? (
            <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 md:gap-x-6'>
              {items.data.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
            </div>
          ) : (
            <div className='rounded-md border border-dashed border-paper-400 px-6 py-16 text-center'>
              <p className='font-display text-2xl'>{t('Nothing matches these filters')}</p>
              <p className='mt-2 text-ink-muted'>{t('Remove a filter or two to see more.')}</p>
              {used > 0 && <Button variant='outline' size='sm' className='mt-5' onClick={clear}>{t('Clear all')}</Button>}
            </div>
          )}
          <Pagination links={items.meta?.links} className='mt-12' />
        </div>
      </div>

      <Drawer placement='left' closable={false} onClose={() => setOpen(false)} open={open} width='min(88vw, 360px)'
        styles={{ body: { padding: '0 20px 20px', background: '#FDFBF8' } }}
        footer={<Button className='w-full' onClick={() => setOpen(false)}>{t('Show :count artworks', { count: n(total) })}</Button>}>
        <div className='sticky top-0 z-10 -mx-5 mb-2 flex items-center justify-between bg-[#FDFBF8] px-5 pt-5 pb-2'>
          <p className='font-display text-2xl font-semibold'>{t('Filter')}</p>
          <button type='button' onClick={() => setOpen(false)} className='rounded p-2 text-2xl' aria-label={t('Close filters')}><FiX /></button>
        </div>
        {panel}
      </Drawer>
    </Container>
  )
}
