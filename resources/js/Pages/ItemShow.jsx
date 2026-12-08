import React, { useReducer, useState } from 'react'
import ArtImage from '../components/ArtImage';
import { Button, Rate } from 'antd';
import { router } from '@inertiajs/react';

const tabReducer = (state, action) => {
    switch (action.type) {
        case "SET_TAB":
            return { activeTab: action.payload }
        default:
            return state
    }
}

const capitalize = (text) => text ? text.charAt(0).toUpperCase() + text.slice(1) : null;

function sizeText(item) {
    if (!item?.width || !item?.height) return null;
    const parts = [item.width, item.height, item.depth].filter(Boolean).map(Number);
    return `${parts.join(' × ')} ${item.unit}`;
}

function Detail({ label, value }) {
    if (!value) return null;
    return (
        <div className='py-2'>
            <span className='font-semibold'>{label}: </span>
            <span>{value}</span>
        </div>
    );
}

function ItemShow({ item }) {
    const [state, dispatch] = useReducer(tabReducer, { activeTab: "description" });
    const gallery = item?.gallery ?? [];
    const [activeImage, setActiveImage] = useState(0);
    const mainImage = gallery[activeImage]?.large ?? gallery[activeImage]?.medium ?? item?.image_url;
    const handleBuyNow = () => {
        router.get(`/sell-item/${item.id}`);
    };

    const rating = item?.artist?.rating_avg ?? 0;
    const stockQty = item?.stock;
    const isPortrait = item?.orientation === 'portrait';
    const availability = stockQty == null
        ? <span className='text-gray-600'>Not for sale</span>
        : stockQty <= 0
            ? <span className='text-red-600'>Sold Out</span>
            : stockQty <= 2
                ? <span className='text-yellow-600'>Low Stock</span>
                : <span className='text-green-600'>In Stock</span>;

    const details = (
        <>
            <Detail label="Artist" value={item?.artist?.display_name} />
            <Detail label="Category" value={item?.category?.name} />
            <Detail label="Surface" value={capitalize(item?.surface)} />
            <Detail label="Material" value={item?.materials?.join(', ')} />
            <Detail label="Size" value={sizeText(item)} />
            <Detail label="Mode" value={capitalize(item?.orientation)} />
        </>
    );

    const buyBox = (
        <div className='py-2 pb-3'>
            <h2 className='text-2xl font-bold font-noto'>Tk. {item?.price ?? '—'}</h2>
            <div className='flex gap-2 text-sm py-2'>
                <Rate disabled allowHalf value={rating} className='text-sm' />
                <span>Artist rating</span>
            </div>
            <div>
                <span className='font-semibold'>Availability: </span>
                {availability}
            </div>
            <div className='py-4 md:py-8 flex w-full justify-center'>
                <Button className='bg-lime-600 p-5 px-10 text-white font-bold font-crismo text-lg' onClick={handleBuyNow} disabled={!stockQty || stockQty <= 0}>Buy Now</Button>
            </div>
        </div>
    );

    return (
        <div className='flex w-full justify-center '>
            <div className='w-full md:w-[80%] bg-[#fff6f6e6] px-2'>
                <div className='md:flex gap-4 items-start'>
                    <div className={`w-full py-2 md:py-5 md:px-2 ${isPortrait ? 'md:w-[60%]' : 'md:w-[70%]'}`}>
                        <ArtImage src={mainImage} alt={item.title} className="object-cover rounded-md w-full" />
                        {gallery.length > 1 && (
                            <div className='flex gap-2 mt-2 flex-wrap'>
                                {gallery.map((image, index) => (
                                    <button key={index} type="button" onClick={() => setActiveImage(index)}
                                        className={`w-16 h-16 rounded-sm overflow-hidden border-2 ${index === activeImage ? 'border-lime-600' : 'border-transparent'}`}>
                                        <ArtImage src={image.thumb} alt="" className="w-full h-full object-cover" />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                    <div className={`py-2 md:py-5 text-gray-700 ${isPortrait ? 'md:w-[40%]' : 'md:w-[25%]'}`}>
                        <h1 className='text-2xl font-bold font-noto pb-2'>{item?.title}</h1>
                        <div className='border-y-2 py-2 font-crismo text-lg px-4'>
                            {details}
                        </div>
                        {buyBox}
                        <div className='border-y-2 py-3'>
                            <span className='font-bold'>Call for Order : +8801515249342</span>
                        </div>
                    </div>
                </div>

                <div className='py-2 md:py-5 text-gray-700 px-2'>
                    <div className='flex gap-5 border-b-4 font-bold text-gray-400'>
                        {[['description', 'Description'], ['artist', 'Artist'], ['video', 'Video']].map(([key, label]) => (
                            <button
                                key={key}
                                className={`my-2 border-b-2 ${state.activeTab === key ? "border-green-500 text-gray-700" : "border-transparent hover:text-gray-700"}`}
                                onClick={() => dispatch({ type: "SET_TAB", payload: key })}
                            >{label}</button>
                        ))}
                    </div>
                    {state.activeTab === "artist" ? (
                        item?.artist ? (
                            <div className='w-full flex items-start gap-3 md:gap-5 my-3 py-2'>
                                {item.artist.image_url && (
                                    <img src={item.artist.image_url} alt="" className="w-32 object-cover rounded-sm" />
                                )}
                                <div className='md:my-3'>
                                    <p className='font-semibold text-lg'>{item.artist.display_name}</p>
                                    {item.artist.district && <p>{item.artist.district}</p>}
                                    <Rate disabled allowHalf value={item.artist.rating_avg} className='text-sm' />
                                    {item.artist.bio && <p className='pt-2'>{item.artist.bio}</p>}
                                </div>
                            </div>
                        ) : (
                            <p className='my-3 py-2'>No artist information available.</p>
                        )
                    ) : state.activeTab === "video" ? (
                        <div className='py-3'>
                            {item?.video_url ? (
                                <video controls className="w-full md:w-[600px] max-h-[400px]">
                                    <source src={item.video_url} type="video/mp4" />
                                    Your browser does not support the video tag.
                                </video>
                            ) : (
                                <div className='w-full md:w-1/2 bg-white flex items-center justify-center'>
                                    <h2 className='font-semibold text-2xl text-gray-800 p-5'>No video available</h2>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className='w-full md:w-[60%] py-5 font-crismo text-lg px-5'>
                            <p className='pb-3'>{item?.description}</p>
                            {details}
                            <div className='py-2'>
                                <span className='font-semibold'>Availability: </span>
                                {availability}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </div>
    )
}

export default ItemShow
