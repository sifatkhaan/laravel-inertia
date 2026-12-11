import { Link } from '@inertiajs/react'
import { useEffect, useState } from 'react'
import { FiChevronLeft, FiChevronRight } from 'react-icons/fi'
import Button from './ui/Button'
import { useT } from '../lib/i18n'

/** The team's banners at the top of the home page (step 6.1): one at a time, changing every 6 seconds. */
export default function HomeBanners({ banners }) {
  const { t } = useT()
  const [i, setI] = useState(0)
  const [paused, setPaused] = useState(false)
  const count = banners.length
  useEffect(() => {
    if (count < 2 || paused || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return
    const id = setInterval(() => setI((n) => (n + 1) % count), 6000)
    return () => clearInterval(id)
  }, [count, paused])
  const go = (d) => setI((n) => (n + d + count) % count)
  const b = banners[i] ?? banners[0]
  const external = b.url?.startsWith('https://')
  const Wrapper = ({ children }) => !b.url || b.button ? children
    : external ? <a href={b.url} rel='noopener noreferrer' className='block'>{children}</a> : <Link href={b.url} className='block'>{children}</Link>

  return (
    <section className='relative overflow-hidden border-b border-paper-300 bg-ink-900' aria-roledescription='carousel' aria-label={t('Featured')}
      onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
      <Wrapper>
        <div className='relative h-[52vh] min-h-[320px] max-h-[620px]'>
          <img key={b.id} src={b.image_url} alt='' className='absolute inset-0 h-full w-full object-cover opacity-90' />
          <div className='absolute inset-0 bg-gradient-to-t from-black/70 via-black/25 to-transparent' />
          <div className='absolute inset-x-0 bottom-0 mx-auto max-w-7xl px-4 pb-10 sm:px-6 md:pb-14'>
            <h1 className='max-w-2xl text-3xl font-semibold leading-tight text-white md:text-5xl'>{b.title}</h1>
            {b.subtitle && <p className='mt-3 max-w-xl text-base text-white/85 md:text-lg'>{b.subtitle}</p>}
            {b.url && b.button && (
              <div className='mt-6'>
                {external
                  ? <a href={b.url} rel='noopener noreferrer'><Button size='lg'>{b.button}</Button></a>
                  : <Button href={b.url} size='lg'>{b.button}</Button>}
              </div>
            )}
          </div>
        </div>
      </Wrapper>
      {count > 1 && (
        <>
          <button type='button' onClick={() => go(-1)} aria-label={t('Previous')} className='absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-black/40 p-2 text-white hover:bg-black/60'><FiChevronLeft size={22} /></button>
          <button type='button' onClick={() => go(1)} aria-label={t('Next')} className='absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-black/40 p-2 text-white hover:bg-black/60'><FiChevronRight size={22} /></button>
          <div className='absolute bottom-3 left-1/2 flex -translate-x-1/2 gap-2'>
            {banners.map((x, n) => (
              <button key={x.id} type='button' onClick={() => setI(n)} aria-label={t('Banner :n', { n: n + 1 })} aria-current={n === i}
                className={`h-2 rounded-full transition-all ${n === i ? 'w-6 bg-white' : 'w-2 bg-white/50'}`} />
            ))}
          </div>
        </>
      )}
    </section>
  )
}
