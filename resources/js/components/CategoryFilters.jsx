import { useState, useMemo, useEffect } from 'react';
import { Slider, ConfigProvider } from 'antd';
import { router } from '@inertiajs/react';
import debounce from "lodash/debounce";

const DEFAULT_RANGE = [0, 500000];

function CategoryFilters({ filters = {}, categoryId }) {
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
      className={`rounded-md shadow-md p-1 px-2 ${orientation === value ? 'bg-yellow-500' : 'bg-yellow-300'}`}
      onClick={() => handleFilterChange('orientation', orientation === value ? '' : value)}
    >{label}</button>
  );

  return (
    <div>
      <div className="my-5 py-2">
        <h3 className='font-semibold text-gray-700'>Mode : </h3>
        <div className='flex gap-2'>
          {modeButton('landscape', 'Landscape')}
          {modeButton('portrait', 'Portrait')}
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
            step={500}
            onChange={(value) => handleFilterChange('price', value)}
          />
        </ConfigProvider>
        <p className='text-sm text-gray-600'>৳ {range[0].toLocaleString()} – ৳ {range[1].toLocaleString()}</p>
      </div>
    </div>
  )
}

export default CategoryFilters
