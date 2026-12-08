import { useState, useMemo, useEffect } from 'react';
import { Slider } from 'antd';
import { useT } from '../lib/i18n';
import { router } from '@inertiajs/react';
import debounce from "lodash/debounce";

const DEFAULT_RANGE = [0, 500000];

function CategoryFilters({ filters = {}, categoryId }) {
  const { t, taka } = useT();
  const subCategory = filters.subcategory_id || '';
  const [orientation, setOrientation] = useState(filters.orientation ?? '');
  const [range, setRange] = useState([
    Number(filters.price_min ?? DEFAULT_RANGE[0]),
    Number(filters.price_max ?? DEFAULT_RANGE[1]),
  ]);

  const applyFilters = useMemo(
    () => debounce((newFilters) => {
      router.get(`/category/${categoryId}`, newFilters, {
        preserveState: true,
        replace: true,
      });
    }, 500),
    [categoryId]
  );

  useEffect(() => () => applyFilters.cancel(), [applyFilters]);

  const handleFilterChange = (key, value) => {
    const nextOrientation = key === 'orientation' ? value : orientation;
    const nextRange = key === 'price' ? value : range;

    if (key === 'orientation') setOrientation(value);
    if (key === 'price') setRange(value);

    const newFilters = {
      subcategory_id: subCategory,
      orientation: nextOrientation,
      price_min: nextRange[0],
      price_max: nextRange[1],
    };
    const cleanedFilters = Object.fromEntries(
      Object.entries(newFilters).filter(([_, v]) => v !== '' && v !== null && v !== undefined)
    );
    applyFilters(cleanedFilters);
  };

  const modeButton = (value, label) => (
    <button
      type="button"
      aria-pressed={orientation === value}
      className={`rounded border px-3 py-1.5 text-sm transition ${orientation === value
        ? 'border-sage-600 bg-sage-600 text-white'
        : 'border-paper-400 bg-white text-ink-muted hover:border-sage-500 hover:text-ink'}`}
      onClick={() => handleFilterChange('orientation', orientation === value ? '' : value)}
    >{label}</button>
  );

  return (
    <div>
      <div className="mb-8">
        <p className='eyebrow mb-3'>{t('Shape')}</p>
        <div className='flex flex-wrap gap-2'>
          {modeButton('landscape', t('Landscape'))}
          {modeButton('portrait', t('Portrait'))}
          {modeButton('square', t('Square'))}
        </div>
      </div>
      <div>
        <p className='eyebrow mb-3'>{t('Price')}</p>
        <Slider
          range
          value={range}
          min={DEFAULT_RANGE[0]}
          max={DEFAULT_RANGE[1]}
          step={500}
          onChange={(value) => handleFilterChange('price', value)}
        />
        <p className='text-sm text-ink-muted'>{taka(range[0])} – {taka(range[1])}</p>
      </div>
    </div>
  )
}

export default CategoryFilters
