
import { Link, usePage } from '@inertiajs/react'
import { can, PERMISSIONS } from '../lib/permissions'
import { Dropdown, Space, Button, Drawer } from 'antd';
import React, { useEffect, useState } from 'react'
import { FaChevronDown } from 'react-icons/fa';
import { IoIosArrowBack } from "react-icons/io";
import { FiMenu } from 'react-icons/fi';

export default function Layout({ children }) {
  const [isMounted, setIsMounted] = useState(false);
  const [placement, setPlacement] = useState('right');
  const [isSidMenuOpen, setIsSideMenuOpen] = useState(false);


  useEffect(() => {
    setIsMounted(true);
  }, []);

  const showDrawer = () => {
    setIsSideMenuOpen(true);
  };
  const onClose = () => {
    setIsSideMenuOpen(false);
  };

  const { categories = [], auth, errors } = usePage().props
  const isAdmin = can(auth?.user, PERMISSIONS.ACCESS_ADMIN_PANEL)
  const canCreateBlog = can(auth?.user, PERMISSIONS.MANAGE_CONTENT)

  const items = categories.map((category) => ({
    key: category.id,
    label: <Link href={`/category/${category.id}`}>{category.name}</Link>,
    children: category.sub_categories?.map((sub) => ({
      key: sub.id,
      label: <Link href={`/category/${category.id}?subcategory_id=${sub.id}`}>{sub.name}</Link>,
    }))
  }))

  const buttonClass = "bg-purple-400 px-3 rounded-md shadow-md text-base hover:bg-purple-500 py-0.5"
  const authButton = isAdmin ? (
    <Link className="hover:text-purple-200" href="/admin/dashboard">
      <button className={buttonClass}>Admin</button>
    </Link>
  ) : auth?.user ? (
    <Link as="button" method="post" href="/logout" className={buttonClass}>Logout</Link>
  ) : (
    <Link className="hover:text-purple-200" href="/login">
      <button className={buttonClass}>Login</button>
    </Link>
  )

  return (
    <>
      {errors?.access && (
        <div className='bg-red-100 text-red-700 text-center py-1'>{errors.access}</div>
      )}
      <div className='flex flex-col min-h-screen '>
        <div className='flex justify-end md:justify-normal'>
          <header className='hidden md:flex bg-lime-700 w-full justify-center items-center h-14 text-white text-xl'>
            <nav className='w-[80%] flex justify-between font-cursive '>
              <Link className='hover:text-purple-200' href="/">Home</Link>
              <Link className='hover:text-purple-200' href="#">About</Link>
              <Link className='hover:text-purple-200' href="#">Contact</Link>
              <Link className='hover:text-purple-200' href="/blog-list">Blog</Link>
              <div className='flex justify-center items-center'>
                <Dropdown menu={{ items, }}>
                  <a href='#' onClick={(e) => e.preventDefault()} className='w-full flex justify-between items-center'>
                    <Space>
                      Category
                    </Space>
                    <FaChevronDown className='p-1 mx-1' />
                  </a>
                </Dropdown>
              </div>
              {canCreateBlog && <Link className='hover:text-purple-200' href="/blogs/create">Create</Link>}
              {authButton}
            </nav>
          </header>

          <FiMenu
            onClick={showDrawer}
            className="cursor-pointer my-2 text-black text-4xl md:hidden m-2 "
          />
          <Drawer
            placement={placement}
            closable={false}
            onClose={onClose}
            open={isSidMenuOpen}
            key={placement}
            styles={{ body: { padding: 0 } }}
            width={window.innerWidth * 0.8}
          >
            <div className='my-2'>
              <Button onClick={onClose} className='border-none font-bold text-lg'><IoIosArrowBack /> Back</Button>
            </div>
            <div>
              <header className=' bg-lime-700 w-full  text-white text-xl'>
                <nav className='p-2 font-cursive'>
                  <div className='border-b border-white py-1'>
                    <Link className='hover:text-purple-200' href="/">Home</Link>
                  </div>
                  <div className='border-b border-white py-1'>
                    <Link className='hover:text-purple-200' href="#">About</Link>
                  </div>
                  <div className='border-b border-white py-1'>
                    <Link className='hover:text-purple-200' href="#">Contact</Link>
                  </div>
                  <div className='border-b border-white py-1'>
                    <Link className='hover:text-purple-200' href="/blog-list">Blog</Link>
                  </div>
                  <div className='flex justify-center items-center border-b border-white py-1' >
                    <Dropdown menu={{ items, }}>
                      <a href='#' onClick={(e) => e.preventDefault()} className='w-full flex justify-between items-center'>
                        <Space>
                          Category
                        </Space>
                        <FaChevronDown className='p-1 mx-1' />
                      </a>
                    </Dropdown>
                  </div>
                  {canCreateBlog && (
                    <div className='border-b border-white py-1'>
                      <Link className='hover:text-purple-200' href="/blogs/create">Create</Link>
                    </div>
                  )}
                  <div className='py-4'>
                    {authButton}
                  </div>
                </nav>
              </header>
            </div>
          </Drawer>
        </div>
        <main className='flex-grow'>
          {children}
        </main>
        <footer className="flex justify-center items-center h-20 bg-gray-800 text-white text-sm">
          <div className="w-full md:w-[80%] block md:flex md:justify-between items-center justify-center px-2">
            <p className='text-center'>© {new Date().getFullYear()} Your Company. All rights reserved.</p>
            <nav className="flex space-x-4 justify-center pt-2">
              <Link className="hover:text-gray-400" href="/">Privacy Policy</Link>
              <Link className="hover:text-gray-400" href="#">Terms of Service</Link>
            </nav>
          </div>
        </footer>
      </div>
    </>
  )
}
