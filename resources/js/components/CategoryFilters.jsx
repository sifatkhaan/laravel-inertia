import { useState, useMemo, useEffect } from 'react';
import { Slider, ConfigProvider } from 'antd';
import { router } from '@inertiajs/react';
import debounce from "lodash/debounce";

const DEFAULT_RANGE = [100, 3000];

function CategoryFilters({ filters = {}, categoryId }) {
  const subCategory = filters.subcategory_id || '';
  const [isPortrait, setIsPortrait] = useState(filters.isPortrait ?? '');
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
    const nextPortrait = key === 'isPortrait' ? value : isPortrait;
    const nextRange = key === 'price' ? value : range;

    if (key === 'isPortrait') setIsPortrait(value);
    if (key === 'price') setRange(value);

    const newFilters = {
      subcategory_id: subCategory,
      isPortrait: nextPortrait,
      price_min: nextRange[0],
      price_max: nextRange[1],
    };
    const cleanedFilters = Object.fromEntries(
      Object.entries(newFilters).filter(([_, v]) => v !== '' && v !== null && v !== undefined)
    );
    applyFilters(cleanedFilters);
  };

  const theme = {
    components: {
      Slider: {
        trackBg: '#68a010',
        trackHoverBg: '#a7e239',
      },
    },
  };

  const modeButton = (value, label) => (
    <button
      className={`rounded-md shadow-md p-1 px-2 ${String(isPortrait) === value ? 'bg-yellow-500' : 'bg-yellow-300'}`}
      onClick={() => handleFilterChange('isPortrait', String(isPortrait) === value ? '' : value)}
    >{label}</button>
  );

  return (
    <div>
      <div className="my-5 py-2">
        <h3 className='font-semibold text-gray-700'>Mode : </h3>
        <div className='flex gap-2'>
          {modeButton('0', 'Landscape')}
          {modeButton('1', 'Portrait')}
        </div>
      </div>
      <div>
        <h3 className='font-semibold text-gray-700'>Price range : </h3>
        <ConfigProvider theme={theme}>
          <Slider
            range
            value={range}
            min={DEFAULT_RANGE[0]}
            max={DEFAULT_RANGE[1]}
            onChange={(value) => handleFilterChange('price', value)}
          />
        </ConfigProvider>
      </div>
    </div>
  )
}

export default CategoryFilters
