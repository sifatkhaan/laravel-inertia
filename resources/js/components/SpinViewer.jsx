import { useEffect, useRef, useState } from 'react'
import { FiPause, FiPlay } from 'react-icons/fi'
import { useT } from '../lib/i18n'

/**
 * 360° view from photos taken all around an object: drag or swipe sideways to turn it, or use the arrow keys.
 * Dragging across the whole picture turns it once around.
 */
export default function SpinViewer({ frames, alt }) {
  const { t, n } = useT()
  const [index, setIndex] = useState(0)
  const [loaded, setLoaded] = useState(0)
  const [playing, setPlaying] = useState(true)
  const box = useRef(null)
  const drag = useRef(null)
  const count = frames.length
  const turn = (to) => setIndex(((to % count) + count) % count)

  // Load every frame first, so turning never shows a blank picture.
  useEffect(() => {
    let live = true
    setLoaded(0)
    frames.forEach((src) => {
      const img = new Image()
      img.onload = img.onerror = () => live && setLoaded((done) => done + 1)
      img.src = src
    })
    return () => { live = false }
  }, [frames])

  const ready = loaded >= count

  // Turns slowly by itself until the visitor touches it.
  useEffect(() => {
    if (!ready || !playing) return undefined
    const timer = setInterval(() => setIndex((i) => (i + 1) % count), 120)
    return () => clearInterval(timer)
  }, [ready, playing, count])

  const onPointerDown = (e) => {
    setPlaying(false)
    drag.current = { x: e.clientX, start: index }
    e.currentTarget.setPointerCapture?.(e.pointerId)
  }
  const onPointerMove = (e) => {
    if (!drag.current || !box.current) return
    const perFrame = box.current.clientWidth / count
    turn(drag.current.start - Math.round((e.clientX - drag.current.x) / perFrame))
  }
  const onPointerUp = () => { drag.current = null }
  const onKeyDown = (e) => {
    if (e.key === 'ArrowLeft') { setPlaying(false); turn(index - 1); e.preventDefault() }
    if (e.key === 'ArrowRight') { setPlaying(false); turn(index + 1); e.preventDefault() }
  }

  return (
    <div className='w-full'>
      <div ref={box} role='slider' tabIndex={0} aria-label={t('360° view of :title. Use the arrow keys to turn it.', { title: alt })}
        aria-valuemin={1} aria-valuemax={count} aria-valuenow={index + 1}
        aria-valuetext={t('Angle :number of :total', { number: n(index + 1), total: n(count) })}
        onPointerDown={onPointerDown} onPointerMove={onPointerMove} onPointerUp={onPointerUp} onPointerCancel={onPointerUp}
        onKeyDown={onKeyDown} onContextMenu={(e) => e.preventDefault()}
        className='relative flex cursor-grab select-none items-center justify-center rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-sage-400 active:cursor-grabbing'
        style={{ touchAction: 'pan-y' }}>
        <img src={frames[index]} alt='' draggable={false} className='pointer-events-none max-h-[75vh] w-auto max-w-full object-contain'
          style={{ WebkitTouchCallout: 'none' }} />
        {!ready && (
          <span role='status' className='absolute inset-x-0 bottom-3 mx-auto w-fit rounded bg-white/90 px-3 py-1 text-sm text-ink shadow'>
            {t('Loading :done of :total…', { done: n(loaded), total: n(count) })}
          </span>
        )}
      </div>
      <div className='mt-2 flex items-center justify-center gap-3 text-xs text-ink-muted'>
        <button type='button' onClick={() => setPlaying((p) => !p)} aria-label={playing ? t('Stop turning') : t('Turn by itself')}
          className='flex h-8 w-8 items-center justify-center rounded-full border border-paper-300 bg-white text-ink'>
          {playing ? <FiPause aria-hidden /> : <FiPlay aria-hidden />}
        </button>
        <span>{t('Drag sideways to turn it.')}</span>
      </div>
    </div>
  )
}
