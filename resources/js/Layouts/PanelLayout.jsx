import React, { useEffect, useState } from 'react'
import { BellOutlined, HomeOutlined, LogoutOutlined, MenuFoldOutlined, MenuOutlined, MenuUnfoldOutlined } from '@ant-design/icons';
import { Link, router, usePage } from '@inertiajs/react';
import { Avatar, Badge, Button, Drawer, Dropdown, Grid, Layout, Menu } from 'antd';
import { useT } from '../lib/i18n';
import tokens from '../lib/design-tokens.json';
import { LanguageSwitch } from './Layout';
const { Header, Sider, Content } = Layout;

function Brand({ href, label, short = false }) {
  return (
    <Link href={href} className='flex h-16 flex-col justify-center px-6 leading-none text-white'>
      <span className='font-bangla-display text-xl font-semibold'>{short ? 'ব' : 'বর্ণবিলাস'}</span>
      {!short && <span className='mt-1 text-[0.6rem] uppercase tracking-[0.3em] text-white/60'>{label}</span>}
    </Link>
  )
}

/**
 * Side-menu panel shared by the admin and artist areas.
 * `items` are antd menu items whose keys are URL prefixes; `selectedKey` is the open one.
 */
export default function PanelLayout({ homeHref, label, items, selectedKey, userMenuItems = [], children }) {
  const { auth, noticeCount: notices = 0 } = usePage().props
  const { url } = usePage()
  const [collapsed, setCollapsed] = useState(false);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const { t, n } = useT()
  // Below "lg" (992px: phones and tablets) the menu slides in from the side instead of taking up room.
  const screens = Grid.useBreakpoint()
  const isMobile = screens.lg === false

  // Close the slide-in menu after moving to another page.
  useEffect(() => setDrawerOpen(false), [url])

  // antd v5 Dropdown expects a menu config object, not a <Menu> element.
  const userMenu = {
    items: [
      { key: 'name', label: <span className='font-medium'>{auth?.user?.name}</span>, disabled: true, className: 'sm:hidden' },
      ...userMenuItems,
      { key: 'home', icon: <HomeOutlined />, label: <Link href='/'>{t('Visit site')}</Link> },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('Log out'), onClick: () => router.post('/logout') },
    ],
  };

  const menu = <Menu theme="dark" mode="inline" selectedKeys={[selectedKey]} items={items} />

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
          <Brand href={homeHref} label={label} />
          {menu}
        </Drawer>
      ) : (
        <Sider trigger={null} collapsible collapsed={collapsed}>
          <Brand href={homeHref} label={label} short={collapsed} />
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
            <Link href='/notifications' aria-label={notices ? t('Notifications, :count new', { count: n(notices) }) : t('Notifications')} title={t('Notifications')}
              className='flex h-9 w-9 items-center justify-center rounded hover:bg-paper-200'>
              <Badge count={notices > 0 ? n(Math.min(notices, 99)) : 0} size='small'><BellOutlined className='text-lg' /></Badge>
            </Link>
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
