import { useForm, usePage } from '@inertiajs/react'
import React, { useEffect, useState } from 'react'
import { Input } from 'antd'
const { TextArea } = Input;

export default function Create() {
    const { data, setData, post, errors, processing, reset } = useForm({
        title: "",
        image: null,
        body: ""
    })

    const { flash } = usePage().props;
    const [flashMsg, setFlashMsg] = useState(flash?.message)
    const [fileInputKey, setFileInputKey] = useState(0)

    // Show the flash message whenever it changes, then hide it after 2s.
    useEffect(() => {
        if (!flash?.message) return
        setFlashMsg(flash.message)
        const timer = setTimeout(() => setFlashMsg(null), 2000)
        return () => clearTimeout(timer)
    }, [flash?.message])

    function onSubmit(e) {
        e.preventDefault()
        post("/blogs", {
            onSuccess: () => {
                reset()
                setFileInputKey((k) => k + 1)
            },
        })
    }

    return (
        <div className='w-full my-10'>
            <div className='w-[80%]'>
                <div className='flex justify-center'>
                    <div>
                        <h1>This is a Create Page </h1>
                        {flashMsg && (
                            <span className='bg-green-200 p-1 rounded-md'>{flashMsg}</span>
                        )}
                        <form onSubmit={onSubmit} className='block'>
                            <div>
                                <Input
                                    type="text"
                                    className='border border-gray-700'
                                    value={data.title}
                                    onChange={(e) => setData('title', e.target.value)}
                                    placeholder='Enter Title'
                                />
                                {errors.title && <p className='text-red-500 text-sm'>{errors.title}</p>}
                            </div>
                            <div className='py-5'>
                                <Input
                                    key={fileInputKey}
                                    className='border border-gray-700'
                                    type="file"
                                    accept="image/*"
                                    onChange={e => setData('image', e.target.files[0])}
                                />
                                {errors.image && <p className='text-red-500 text-sm'>{errors.image}</p>}
                            </div>
                            <div className='mb-5'>
                                <TextArea
                                    className='border border-gray-700'
                                    rows={4}
                                    value={data.body}
                                    onChange={(e) => setData('body', e.target.value)}
                                    placeholder='Enter Description'
                                />
                                {errors.body && <p className='text-red-500 text-sm'>{errors.body}</p>}
                            </div>

                            <button type='submit' className='bg-green-500 px-4 py-1 text-white rounded-md' disabled={processing}>Save</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    )
}
