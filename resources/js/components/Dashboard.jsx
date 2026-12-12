import { Link, router } from '@inertiajs/react'
import { Segmented } from 'antd'
import { useEffect, useMemo, useRef, useState } from 'react'
import { FiAlertCircle, FiArrowDownRight, FiArrowRight, FiArrowUpRight, FiCheckCircle, FiClock, FiInbox } from 'react-icons/fi'
import { useT } from '../lib/i18n'

/** Shared pieces for the admin and artist dashboards: period switch, headline cards, chart, bars, to-do list. */

/**
 * Colour says what a number is about before it is read. Each kind of figure keeps one hue everywhere
 * (its card, its chart, its bars): solid for marks, ink for icons, tint for backgrounds.
 */
export const HUE = {
  blue: { solid: '#257de0', ink: '#1b64be', tint: '#eaf2fc' }, // sales money
  green: { solid: '#008a17', ink: '#006c10', tint: '#e6f4e8' }, // earnings
  orange: { solid: '#f47230', ink: '#b5501c', tint: '#fdf0e9' }, // orders, pieces sold
  violet: { solid: '#6a4ce2', ink: '#5a3fc6', tint: '#f0edfc' }, // people, views
  magenta: { solid: '#ee7fac', ink: '#b83f72', tint: '#fdeef4' }, // artworks, followers
  aqua: { solid: '#00b894', ink: '#00785f', tint: '#e5f7f3' }, // artists
  amber: { solid: '#f2a600', ink: '#8f6200', tint: '#fdf5e1' }, // ratings
}

/** State colours, always shown with a word next to them. */
export const STATE = {
  good: '#0aac23', // done, on sale
  warning: '#fbb315', // waiting
  info: '#257de0', // moving along
  critical: '#dc3c3d', // needs fixing
  neutral: '#b5ada4', // closed, put away
}

const LINE = HUE.blue.solid

/** How a figure moved against the period before: colour, arrow and words, so colour never stands alone. */
export function useTrend() {
  const { t, n } = useT()
  return (value, previous) => {
    if (!previous) return value > 0 ? { dir: 'new', color: STATE.info, icon: FiArrowUpRight, text: t('New this period'), tone: 'text-info-text' } : null
    const pct = Math.round(((value - previous) / previous) * 100)
    if (Math.abs(pct) < 1) return { dir: 'flat', color: STATE.neutral, icon: FiArrowRight, text: t('Same as before'), tone: 'text-ink-muted' }
    return pct > 0
      ? { dir: 'up', color: STATE.good, icon: FiArrowUpRight, text: t(':pct% more than before', { pct: n(pct) }), tone: 'text-success-text' }
      : { dir: 'down', color: STATE.critical, icon: FiArrowDownRight, text: t(':pct% less than before', { pct: n(-pct) }), tone: 'text-danger-text' }
  }
}

/** The key under a ranking coloured by trend. */
export function TrendKey() {
  const { t } = useT()
  const items = [[STATE.good, t('Growing')], [STATE.critical, t('Falling')], [STATE.info, t('New')], [STATE.neutral, t('No change')]]
  return (
    <p aria-hidden className='mt-3 flex flex-wrap gap-x-3 gap-y-1 border-t border-paper-200 pt-2 text-xs text-ink-muted'>
      {items.map(([c, l]) => <span key={l} className='flex items-center gap-1'><span className='h-2 w-2 rounded-full' style={{ background: c }} />{l}</span>)}
    </p>
  )
}

const intlLocale = (locale) => (locale === 'bn' ? 'bn-BD' : 'en-GB')

export function useDashFormat() {
  const { locale } = useT()
  return useMemo(() => {
    const L = intlLocale(locale)
    const compact = new Intl.NumberFormat(L, { notation: 'compact', maximumFractionDigits: 1 })
    return {
      compact: (v) => compact.format(Math.round(v)),
      day: (key) => new Intl.DateTimeFormat(L, { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(key + 'T00:00:00Z')),
      month: (key) => new Intl.DateTimeFormat(L, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(key + '-01T00:00:00Z')),
      monthLong: (key) => new Intl.DateTimeFormat(L, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(key + '-01T00:00:00Z')),
      dayLong: (key) => new Intl.DateTimeFormat(L, { weekday: 'short', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(key + 'T00:00:00Z')),
    }
  }, [locale])
}

export function PeriodPicker({ value, url }) {
  const { t } = useT()
  const options = [
    { value: '7d', label: t('7 days') },
    { value: '30d', label: t('30 days') },
    { value: '90d', label: t('90 days') },
    { value: '12m', label: t('12 months') },
  ]
  return (
    <Segmented
      aria-label={t('Time period')}
      value={value}
      options={options}
      onChange={(period) => router.get(url, { period }, { preserveScroll: true, preserveState: true, replace: true })}
    />
  )
}

export function Panel({ title, action, children, className = '' }) {
  return (
    <section className={`min-w-0 rounded-lg border border-paper-300 bg-white p-4 sm:p-5 ${className}`}>
      {(title || action) && (
        <div className='mb-3 flex items-center justify-between gap-3'>
          {title && <h2 className='text-base font-semibold text-ink'>{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  )
}

/** A headline number with how it moved against the period before. */
export function StatCard({ label, value, stat, icon, hint, hue = 'blue' }) {
  const c = HUE[hue] ?? HUE.blue
  const { t, n } = useT()
  let change = null
  if (stat && stat.previous !== null && stat.previous !== undefined) {
    if (stat.previous === 0) {
      change = stat.value > 0 ? { text: t('New this period'), dir: 'up' } : { text: t('Same as before'), dir: 'flat' }
    } else {
      const pct = ((stat.value - stat.previous) / Math.abs(stat.previous)) * 100
      const dir = Math.abs(pct) < 0.5 ? 'flat' : pct > 0 ? 'up' : 'down'
      change = { text: dir === 'flat' ? t('Same as before') : t(':pct% vs previous period', { pct: n(Math.abs(Math.round(pct))) }), dir }
    }
  }
  const tone = change?.dir === 'up' ? 'text-success-text' : change?.dir === 'down' ? 'text-danger-text' : 'text-ink-muted'
  const Arrow = change?.dir === 'up' ? FiArrowUpRight : change?.dir === 'down' ? FiArrowDownRight : FiArrowRight
  return (
    <div className='min-w-0 overflow-hidden rounded-lg border border-paper-300 bg-white p-4' style={{ borderTop: `4px solid ${c.solid}` }}>
      <div className='flex items-center gap-2 text-sm text-ink-muted'>
        {icon && <span aria-hidden className='flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-base' style={{ background: c.tint, color: c.ink }}>{icon}</span>}
        <span className='min-w-0 leading-tight'>{label}</span>
      </div>
      <p className='mt-2 truncate text-2xl font-semibold' style={{ color: c.ink }}>{value}</p>
      {change && (
        <p className={`mt-1 flex items-center gap-1 text-xs ${tone}`}>
          <Arrow aria-hidden className='shrink-0' />
          <span>{change.text}</span>
        </p>
      )}
      {hint && <p className='mt-1 text-xs text-ink-muted'>{hint}</p>}
    </div>
  )
}

function useWidth() {
  const ref = useRef(null)
  const [width, setWidth] = useState(600)
  useEffect(() => {
    if (!ref.current) return undefined
    const ro = new ResizeObserver(([entry]) => setWidth(Math.max(260, entry.contentRect.width)))
    ro.observe(ref.current)
    return () => ro.disconnect()
  }, [])
  return [ref, width]
}

function niceMax(v) {
  if (v <= 0) return 1
  const p = 10 ** Math.floor(Math.log10(v))
  const m = v / p
  return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 2.5 ? 2.5 : m <= 5 ? 5 : 10) * p
}

/**
 * One-series area chart over time with a hover (and arrow-key) crosshair.
 * data: [{date, value, count}] · format: value -> text · countLabel: count -> text (optional)
 */
export function TrendChart({ data, monthly, format, countLabel, emptyText, hue = 'blue' }) {
  const color = (HUE[hue] ?? HUE.blue).solid
  const { t } = useT()
  const f = useDashFormat()
  const [ref, width] = useWidth()
  const [active, setActive] = useState(null)
  const H = 220, padL = 44, padR = 12, padT = 12, padB = 28
  const max = niceMax(Math.max(0, ...data.map((d) => d.value)))
  const plotW = width - padL - padR, plotH = H - padT - padB
  const x = (i) => padL + (data.length <= 1 ? plotW / 2 : (i * plotW) / (data.length - 1))
  const y = (v) => padT + plotH - (v / max) * plotH
  const empty = data.every((d) => d.value === 0)
  const label = (d) => (monthly ? f.month(d.date) : f.day(d.date))
  const longLabel = (d) => (monthly ? f.monthLong(d.date) : f.dayLong(d.date))
  const line = data.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(d.value).toFixed(1)}`).join(' ')
  const area = data.length ? `${line} L${x(data.length - 1).toFixed(1)} ${y(0)} L${x(0).toFixed(1)} ${y(0)} Z` : ''
  const ticks = Math.min(data.length, width < 420 ? 4 : 6)
  const tickIdx = data.length <= 1 ? [0] : Array.from({ length: ticks }, (_, k) => Math.round((k * (data.length - 1)) / (ticks - 1)))

  const pick = (clientX) => {
    const box = ref.current.getBoundingClientRect()
    const rel = clientX - box.left - padL
    const i = Math.round((rel / plotW) * (data.length - 1))
    setActive(Math.max(0, Math.min(data.length - 1, i)))
  }
  const onKey = (e) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); setActive((a) => Math.min(data.length - 1, (a ?? -1) + 1)) }
    if (e.key === 'ArrowLeft') { e.preventDefault(); setActive((a) => Math.max(0, (a ?? data.length) - 1)) }
    if (e.key === 'Escape') setActive(null)
  }
  const d = active !== null ? data[active] : null

  return (
    <div>
      <div
        ref={ref}
        className='relative select-none outline-none focus-visible:ring-2 focus-visible:ring-sage-400 rounded'
        tabIndex={0}
        role='img'
        aria-label={t('Chart. Use the left and right arrow keys to read each point.')}
        onMouseMove={(e) => pick(e.clientX)}
        onMouseLeave={() => setActive(null)}
        onTouchStart={(e) => pick(e.touches[0].clientX)}
        onTouchMove={(e) => pick(e.touches[0].clientX)}
        onKeyDown={onKey}
        onBlur={() => setActive(null)}
      >
        <svg width={width} height={H} className='block'>
          {[0, 0.25, 0.5, 0.75, 1].map((k) => (
            <g key={k}>
              <line x1={padL} x2={width - padR} y1={y(max * k)} y2={y(max * k)} stroke={k === 0 ? '#CFC2AE' : '#F1EBE1'} strokeWidth='1' />
              <text x={padL - 8} y={y(max * k) + 4} textAnchor='end' fontSize='11' fill='#8A827A'>{f.compact(max * k)}</text>
            </g>
          ))}
          {tickIdx.map((i) => (
            <text key={i} x={x(i)} y={H - 8} textAnchor={i === 0 ? 'start' : i === data.length - 1 ? 'end' : 'middle'} fontSize='11' fill='#8A827A'>{label(data[i])}</text>
          ))}
          {!empty && <path d={area} fill={color} fillOpacity='0.14' />}
          {!empty && <path d={line} fill='none' stroke={color} strokeWidth='2' strokeLinejoin='round' strokeLinecap='round' />}
          {d && (
            <g>
              <line x1={x(active)} x2={x(active)} y1={padT} y2={padT + plotH} stroke='#8A827A' strokeWidth='1' strokeDasharray='3 3' />
              <circle cx={x(active)} cy={y(d.value)} r='5' fill={color} stroke='#fff' strokeWidth='2' />
            </g>
          )}
        </svg>
        {empty && (
          <p className='pointer-events-none absolute inset-0 flex items-center justify-center pb-6 text-sm text-ink-muted'>{emptyText ?? t('Nothing in this period yet')}</p>
        )}
        {d && (
          <div
            className='pointer-events-none absolute top-1 z-10 min-w-[9rem] rounded-md border border-paper-300 bg-white px-3 py-2 text-xs shadow-lift'
            style={{ left: Math.min(Math.max(x(active) - 72, 0), width - 160) }}
            aria-live='polite'
          >
            <p className='text-ink-muted'>{longLabel(d)}</p>
            <p className='mt-0.5 text-sm font-semibold text-ink'>{format(d.value)}</p>
            {countLabel && <p className='text-ink-muted'>{countLabel(d.count)}</p>}
          </div>
        )}
      </div>
      <details className='mt-2 text-sm'>
        <summary className='cursor-pointer text-ink-muted hover:text-ink'>{t('Show as a table')}</summary>
        <div className='mt-2 max-h-64 overflow-auto'>
          <table className='w-full text-sm'>
            <tbody>
              {data.filter((r) => r.value > 0 || r.count > 0).map((r) => (
                <tr key={r.date} className='border-b border-paper-200 last:border-0'>
                  <td className='py-1.5 pr-3 text-ink-muted'>{longLabel(r)}</td>
                  {countLabel && <td className='py-1.5 pr-3 text-right text-ink-muted'>{countLabel(r.count)}</td>}
                  <td className='py-1.5 text-right font-medium'>{format(r.value)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {empty && <p className='text-ink-muted'>{emptyText ?? t('Nothing in this period yet')}</p>}
        </div>
      </details>
    </div>
  )
}

/** Horizontal bars for a ranking or a breakdown: rows [{key, label, value, display, href?}]. */
export function BarList({ rows, emptyText, hue }) {
  const listColor = hue ? (HUE[hue] ?? HUE.blue).solid : LINE
  const { t } = useT()
  const max = Math.max(0, ...rows.map((r) => r.value))
  if (!rows.length || max === 0) return <p className='py-6 text-center text-sm text-ink-muted'>{emptyText ?? t('Nothing in this period yet')}</p>
  return (
    <ul className='space-y-3'>
      {rows.map((r) => {
        const inner = (
          <>
            <div className='mb-1 flex items-baseline justify-between gap-3 text-sm'>
              <span className='flex min-w-0 items-center gap-2 text-ink'>
                {r.color && <span aria-hidden className='h-2.5 w-2.5 shrink-0 rounded-full' style={{ background: r.color }} />}
                <span className='truncate'>{r.label}</span>
              </span>
              <span className='shrink-0 font-semibold' style={{ color: `color-mix(in srgb, ${r.color ?? listColor} 60%, #000)` }}>{r.display}</span>
            </div>
            <div className='h-2 rounded-full bg-paper-200'>
              <div className='h-2 rounded-full' style={{ width: r.value > 0 ? `${Math.max(2, (r.value / max) * 100)}%` : 0, background: r.color ?? listColor }} />
            </div>
            {r.trend && (
              <p className={`mt-1 flex items-center gap-1 text-xs ${r.trend.tone}`}>
                <r.trend.icon aria-hidden className='shrink-0' style={{ color: r.trend.color }} />
                {r.trend.text}
              </p>
            )}
          </>
        )
        return (
          <li key={r.key ?? r.label} title={`${r.label}: ${r.display}`}>
            {r.href ? <Link href={r.href} className='block rounded hover:bg-paper-50'>{inner}</Link> : inner}
          </li>
        )
      })}
    </ul>
  )
}

/** The work waiting: rows with something to do first, the rest folded into "all clear". */
const LEVELS = {
  urgent: { label: 'Urgent', icon: FiAlertCircle, bar: STATE.critical, badge: 'bg-danger-bg text-danger-text' },
  soon: { label: 'Soon', icon: FiClock, bar: STATE.warning, badge: 'bg-warning-bg text-warning-text' },
  later: { label: 'When you have time', icon: FiInbox, bar: STATE.info, badge: 'bg-info-bg text-info-text' },
}
const ORDER = ['urgent', 'soon', 'later']

export function TodoList({ items }) {
  const { t, n } = useT()
  const level = (i) => (LEVELS[i.level] ? i.level : 'soon')
  const waiting = items.filter((i) => i.count > 0).sort((a, b) => ORDER.indexOf(level(a)) - ORDER.indexOf(level(b)) || b.count - a.count)
  const shown = ORDER.filter((l) => waiting.some((i) => level(i) === l))
  const clear = items.filter((i) => i.count === 0)
  return (
    <div>
      {waiting.length === 0 ? (
        <p className='flex items-center gap-2 rounded-md bg-success-bg px-3 py-3 text-sm text-success-text'>
          <FiCheckCircle aria-hidden className='shrink-0' /> {t('Nothing is waiting for you. All clear.')}
        </p>
      ) : (
        <ul className='divide-y divide-paper-200'>
          {waiting.map((i) => {
            const L = LEVELS[level(i)]
            const Icon = L.icon
            return (
            <li key={i.key}>
              <Link href={i.href} className='flex items-center justify-between gap-3 py-2.5 pl-3 text-sm hover:bg-paper-50' style={{ boxShadow: `inset 3px 0 0 ${L.bar}` }}>
                <span className='flex min-w-0 items-center gap-2'>
                  <Icon aria-hidden className='shrink-0' style={{ color: L.bar === STATE.warning ? '#b07d0a' : L.bar }} />
                  <span className='min-w-0'>{t(i.label)}</span>
                  <span className='sr-only'>({t(L.label)})</span>
                </span>
                <span className='flex shrink-0 items-center gap-2'>
                  <span className={`min-w-[1.75rem] rounded-full px-2 py-0.5 text-center text-xs font-semibold ${L.badge}`}>{n(i.count)}</span>
                  <FiArrowRight aria-hidden className='text-ink-soft' />
                </span>
              </Link>
            </li>
            )
          })}
        </ul>
      )}
      {shown.length > 1 && (
        <p aria-hidden className='mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-muted'>
          {shown.map((l) => {
            const Icon = LEVELS[l].icon
            return <span key={l} className='flex items-center gap-1'><Icon style={{ color: LEVELS[l].bar === STATE.warning ? '#b07d0a' : LEVELS[l].bar }} />{t(LEVELS[l].label)}</span>
          })}
        </p>
      )}
      {waiting.length > 0 && clear.length > 0 && (
        <p className='mt-3 flex items-start gap-2 text-xs text-ink-muted'>
          <FiCheckCircle aria-hidden className='mt-0.5 shrink-0 text-success-text' />
          <span>{t('All clear')}: {clear.map((i) => t(i.label)).join(', ')}</span>
        </p>
      )}
    </div>
  )
}
