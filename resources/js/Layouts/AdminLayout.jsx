import React, { useState } from 'react'
import {
  DashboardOutlined,
  BgColorsOutlined,
  HistoryOutlined,
  FileAddOutlined,
  HomeOutlined,
  LogoutOutlined,
  MenuFoldOutlined,
  MenuUnfoldOutlined,
  VideoCameraOutlined,
} from '@ant-design/icons';
import { Link, router, usePage } from "@inertiajs/react";
import { can, PERMISSIONS } from '../lib/permissions';
import { useT } from '../lib/i18n';
import { LanguageSwitch } from './Layout';
import { Avatar, Button, Dropdown, Layout, Menu } from 'antd';
const { Header, Sider, Content } = Layout;

function AdminLayout({ children }) {
  const { auth } = usePage().props
  const { url } = usePage()
  const [collapsed, setCollapsed] = useState(false);
  const { t } = useT()

  const handleLogout = () => {
    router.post('/logout');
  };

  // antd v5 Dropdown expects a menu config object, not a <Menu> element.
  const userMenu = {
    items: [
      { key: 'home', icon: <HomeOutlined />, label: <Link href='/'>{t('Visit site')}</Link> },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('Log out'), onClick: handleLogout },
    ],
  };

  const navItems = [
    { key: '/admin/dashboard', icon: <DashboardOutlined />, label: <Link href='/admin/dashboard'>{t('Dashboard')}</Link> },
    { key: '/admin/items', icon: <VideoCameraOutlined />, label: <Link href='/admin/items'>{t('Artworks')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/blogs/create', icon: <FileAddOutlined />, label: <Link href='/blogs/create'>{t('New journal post')}</Link> },
    can(auth?.user, PERMISSIONS.VIEW_ACTIVITY_LOG) &&
      { key: '/admin/activity', icon: <HistoryOutlined />, label: <Link href='/admin/activity'>{t('Activity log')}</Link> },
    { key: '/admin/design', icon: <BgColorsOutlined />, label: <Link href='/admin/design'>{t('Design system')}</Link> },
  ].filter(Boolean);
  const selectedKey = navItems.find((item) => url.startsWith(item.key))?.key
    ?? (url.startsWith('/admin/item') ? '/admin/items' : '/admin/dashboard');

  return (
    <Layout>
      <Sider trigger={null} collapsible collapsed={collapsed}>
        <Link href="/admin/dashboard" className='flex h-16 flex-col justify-center px-6 leading-none text-white'>
          <span className='font-bangla-display text-xl font-semibold'>{collapsed ? 'ব' : 'বর্ণবিলাস'}</span>
          {!collapsed && <span className='mt-1 text-[0.6rem] uppercase tracking-[0.3em] text-white/60'>{t('Admin')}</span>}
        </Link>
        <Menu
          theme="dark"
          mode="inline"
          selectedKeys={[selectedKey]}
          items={navItems}
        />
      </Sider>
      <Layout className='min-h-screen'>
        <Header className='flex items-center justify-between border-b border-paper-300'>
          <Button
            type="text"
            icon={collapsed ? <MenuUnfoldOutlined /> : <MenuFoldOutlined />}
            onClick={() => setCollapsed(!collapsed)}
            aria-label={collapsed ? t('Expand menu') : t('Collapse menu')}
            className='text-lg'
          />
          <div className='flex items-center gap-2'>
            <LanguageSwitch />
            <Dropdown menu={userMenu} placement="bottomRight">
              <Button type="text">
                <Avatar className='mr-2 bg-sage-600' size="small">
                  {auth?.user?.name?.charAt(0).toUpperCase()}
                </Avatar>
                {auth?.user?.name}
              </Button>
            </Dropdown>
          </div>
        </Header>
        <Content className='m-4 rounded-md border border-paper-300 bg-white p-6 shadow-soft md:m-6'>
          {children}
        </Content>
      </Layout>
    </Layout>
  )
}

export default AdminLayout
