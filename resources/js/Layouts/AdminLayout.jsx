import React, { useEffect, useState } from 'react'
import {
  DashboardOutlined,
  BgColorsOutlined,
  HistoryOutlined,
  TagOutlined,
  TeamOutlined,
  FileAddOutlined,
  HomeOutlined,
  LogoutOutlined,
  MenuFoldOutlined,
  MenuOutlined,
  MenuUnfoldOutlined,
  VideoCameraOutlined,
} from '@ant-design/icons';
import { Link, router, usePage } from "@inertiajs/react";
import { can, PERMISSIONS } from '../lib/permissions';
import { useT } from '../lib/i18n';
import tokens from '../lib/design-tokens.json';
import { LanguageSwitch } from './Layout';
import { Avatar, Button, Drawer, Dropdown, Grid, Layout, Menu } from 'antd';
const { Header, Sider, Content } = Layout;

function Brand({ short = false }) {
  const { t } = useT()
  return (
    <Link href="/admin/dashboard" className='flex h-16 flex-col justify-center px-6 leading-none text-white'>
      <span className='font-bangla-display text-xl font-semibold'>{short ? 'ব' : 'বর্ণবিলাস'}</span>
      {!short && <span className='mt-1 text-[0.6rem] uppercase tracking-[0.3em] text-white/60'>{t('Admin')}</span>}
    </Link>
  )
}

function AdminLayout({ children }) {
  const { auth } = usePage().props
  const { url } = usePage()
  const [collapsed, setCollapsed] = useState(false);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const { t } = useT()
  // Below "lg" (992px: phones and tablets) the menu slides in from the side instead of taking up room.
  const screens = Grid.useBreakpoint()
  const isMobile = screens.lg === false

  // Close the slide-in menu after moving to another page.
  useEffect(() => setDrawerOpen(false), [url])

  const handleLogout = () => {
    router.post('/logout');
  };

  // antd v5 Dropdown expects a menu config object, not a <Menu> element.
  const userMenu = {
    items: [
      { key: 'name', label: <span className='font-medium'>{auth?.user?.name}</span>, disabled: true, className: 'sm:hidden' },
      { key: 'home', icon: <HomeOutlined />, label: <Link href='/'>{t('Visit site')}</Link> },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('Log out'), onClick: handleLogout },
    ],
  };

  const navItems = [
    { key: '/admin/dashboard', icon: <DashboardOutlined />, label: <Link href='/admin/dashboard'>{t('Dashboard')}</Link> },
    { key: '/admin/items', icon: <VideoCameraOutlined />, label: <Link href='/admin/items'>{t('Artworks')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_ARTISTS) &&
      { key: '/admin/artists', icon: <TeamOutlined />, label: <Link href='/admin/artists'>{t('Artists')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/blogs/create', icon: <FileAddOutlined />, label: <Link href='/blogs/create'>{t('New journal post')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_COUPONS) &&
      { key: '/admin/coupons', icon: <TagOutlined />, label: <Link href='/admin/coupons'>{t('Coupons')}</Link> },
    can(auth?.user, PERMISSIONS.VIEW_ACTIVITY_LOG) &&
      { key: '/admin/activity', icon: <HistoryOutlined />, label: <Link href='/admin/activity'>{t('Activity log')}</Link> },
    { key: '/admin/design', icon: <BgColorsOutlined />, label: <Link href='/admin/design'>{t('Design system')}</Link> },
  ].filter(Boolean);
  const selectedKey = navItems.find((item) => url.startsWith(item.key))?.key
    ?? (url.startsWith('/admin/item') ? '/admin/items' : '/admin/dashboard');

  const menu = <Menu theme="dark" mode="inline" selectedKeys={[selectedKey]} items={navItems} />

  return (
    <Layout>
      {isMobile ? (
        <Drawer
          placement="left"
          open={drawerOpen}
          onClose={() => setDrawerOpen(false)}
          width={260}
          closable={false}
          styles={{ body: { padding: 0 }, content: { background: tokens.colors.ink[900] } }}
        >
          <Brand />
          {menu}
        </Drawer>
      ) : (
        <Sider trigger={null} collapsible collapsed={collapsed}>
          <Brand short={collapsed} />
          {menu}
        </Sider>
      )}
      <Layout className='min-h-screen min-w-0'>
        <Header className='flex items-center justify-between gap-2 border-b border-paper-300 !px-3 sm:!px-6'>
          {isMobile ? (
            <Button
              type="text"
              icon={<MenuOutlined />}
              onClick={() => setDrawerOpen(true)}
              aria-label={t('Open menu')}
              aria-expanded={drawerOpen}
              className='text-lg'
            />
          ) : (
            <Button
              type="text"
              icon={collapsed ? <MenuUnfoldOutlined /> : <MenuFoldOutlined />}
              onClick={() => setCollapsed(!collapsed)}
              aria-label={collapsed ? t('Expand menu') : t('Collapse menu')}
              className='text-lg'
            />
          )}
          <div className='flex min-w-0 items-center gap-1 sm:gap-2'>
            <LanguageSwitch />
            <Dropdown menu={userMenu} placement="bottomRight" trigger={['click']}>
              <Button type="text" className='min-w-0' aria-label={auth?.user?.name}>
                <Avatar className='bg-sage-600 sm:mr-2' size="small">
                  {auth?.user?.name?.charAt(0).toUpperCase()}
                </Avatar>
                <span className='hidden max-w-[12rem] truncate sm:inline'>{auth?.user?.name}</span>
              </Button>
            </Dropdown>
          </div>
        </Header>
        <Content className='m-2 min-w-0 rounded-md border border-paper-300 bg-white p-4 shadow-soft sm:m-4 md:m-6 md:p-6'>
          {children}
        </Content>
      </Layout>
    </Layout>
  )
}

export default AdminLayout
