import { useEffect, useState } from 'react'
import { useT } from '../lib/i18n'

/**
 * Google's <model-viewer>: turn and zoom a 3D model, and on phones place it in the room (AR).
 * The library is big, so it loads only when a 3D model is actually shown.
 */
export default function ModelViewer({ src, poster, alt, height = '70vh' }) {
  const { t } = useT()
  const [ready, setReady] = useState(() => typeof window !== 'undefined' && Boolean(window.customElements?.get('model-viewer')))
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    if (ready) return
    let live = true
    import('@google/model-viewer').then(({ ModelViewerElement }) => {
      // Decoders for compressed models come from this site, not Google's servers (step 6.4: the page's security policy allows only this site).
      ModelViewerElement.dracoDecoderLocation = '/vendor/draco/'
      ModelViewerElement.ktx2TranscoderLocation = '/vendor/basis/'
      if (live) setReady(true)
    }).catch(() => live && setFailed(true))
    return () => { live = false }
  }, [ready])

  if (failed) return <p className='p-6 text-center text-ink-muted'>{t('The 3D view could not load. Please reload the page.')}</p>
  if (!ready) return <p className='p-6 text-center text-ink-muted' role='status'>{t('Loading the 3D view…')}</p>

  return (
    <div className='w-full' onContextMenu={(e) => e.preventDefault()}>
      <model-viewer src={src} poster={poster || undefined} alt={alt} camera-controls='' touch-action='pan-y' auto-rotate=''
        ar='' ar-modes='webxr scene-viewer quick-look' shadow-intensity='1' interaction-prompt='auto'
        style={{ width: '100%', height, background: 'transparent' }}>
        <button slot='ar-button' type='button'
          className='absolute bottom-3 right-3 rounded bg-white/95 px-3 py-2 text-sm font-medium text-ink shadow'>
          {t('See it in your room')}
        </button>
      </model-viewer>
      <p className='mt-2 text-center text-xs text-ink-muted'>{t('Drag to turn, pinch or scroll to zoom.')}</p>
    </div>
  )
}
