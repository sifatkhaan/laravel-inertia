import { Head, Link, usePage } from '@inertiajs/react'
import { Drawer } from 'antd';
import { useState } from 'react';
import { FiSliders, FiX } from 'react-icons/fi';
import ArtworkCard from '../components/ArtworkCard';
import CategoryFilters from '../components/CategoryFilters';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Pagination from '../components/ui/Pagination';
import { useT } from '../lib/i18n';

function Sidebar({ categories, category, filters }) {
  const { t } = useT()
  const current = categories.find((c) => c.id === category.id)
  const subId = Number(filters.subcategory_id) || null
  const item = (href, label, active) => (
    <Link href={href} className={`block rounded px-3 py-2 text-sm ${active ? 'bg-sage-100 font-semibold text-sage-800' : 'text-ink-muted hover:bg-paper-200 hover:text-ink'}`}>
      {label}
    </Link>
  )

  return (
    <div className='space-y-8'>
      <div>
        <p className='eyebrow mb-3'>{t('Collections')}</p>
        <div className='space-y-1'>
          {categories.map((cat) => (
            <div key={cat.id}>
              {item(`/category/${cat.id}`, cat.name, cat.id === category.id && !subId)}
              {cat.id === category.id && current?.children?.length > 0 && (
                <div className='ml-3 mt-1 space-y-1 border-l border-paper-300 pl-2'>
                  {current.children.map((sub) => item(`/category/${cat.id}?subcategory_id=${sub.id}`, sub.name, subId === sub.id))}
                </div>
              )}
            </div>
          ))}
        </div>
      </div>
      <CategoryFilters filters={filters} categoryId={category.id} />
    </div>
  )
}

export default function Category({ filters, items, category }) {
  const { categories = [] } = usePage().props
  const [filtersOpen, setFiltersOpen] = useState(false);
  const { t, n } = useT()
  const total = items.meta?.total ?? items.data?.length ?? 0

  return (
    <Container className='py-10 md:py-14'>
      <Head title={category.name} />
      <div className='mb-8 flex items-end justify-between gap-4 border-b border-paper-300 pb-6'>
        <div>
          <p className='eyebrow mb-2'>{t('Collection')}</p>
          <h1 className='text-4xl font-semibold md:text-5xl'>{category.name}</h1>
        </div>
        <p className='hidden text-sm text-ink-muted md:block'>{t(total === 1 ? ':count artwork' : ':count artworks', { count: n(total) })}</p>
      </div>

      <div className='mb-6 lg:hidden'>
        <Button variant="outline" size="sm" onClick={() => setFiltersOpen(true)}><FiSliders aria-hidden /> {t('Filter')}</Button>
      </div>

      <div className='flex gap-10'>
        <aside className='hidden w-60 shrink-0 lg:block'>
          <Sidebar categories={categories} category={category} filters={filters} />
        </aside>

        <div className='min-w-0 flex-1'>
          {items.data?.length ? (
            <div className='grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 md:gap-x-6'>
              {items.data.map((artwork) => <ArtworkCard key={artwork.id} artwork={artwork} />)}
            </div>
          ) : (
            <div className='rounded-md border border-dashed border-paper-400 px-6 py-16 text-center'>
              <p className='font-display text-2xl'>{t('Nothing here yet')}</p>
              <p className='mt-2 text-ink-muted'>{t('Try another shape or price range.')}</p>
            </div>
          )}
          <Pagination links={items.meta?.links} className='mt-12' />
        </div>
      </div>

      <Drawer
        placement="left"
        closable={false}
        onClose={() => setFiltersOpen(false)}
        open={filtersOpen}
        width="min(85vw, 340px)"
        styles={{ body: { padding: '20px', background: '#FDFBF8' } }}
      >
        <div className='mb-6 flex items-center justify-between'>
          <p className='font-display text-2xl font-semibold'>{t('Filter')}</p>
          <button type="button" onClick={() => setFiltersOpen(false)} className='rounded p-2 text-2xl' aria-label={t('Close filters')}><FiX /></button>
        </div>
        <Sidebar categories={categories} category={category} filters={filters} />
      </Drawer>
    </Container>
  )
}
