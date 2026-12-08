import React, { useState } from 'react'
import {
  DashboardOutlined,
  FileAddOutlined,
  HomeOutlined,
  LogoutOutlined,
  MenuFoldOutlined,
  MenuUnfoldOutlined,
  VideoCameraOutlined,
} from '@ant-design/icons';
import { Link, router, usePage } from "@inertiajs/react";
import { can, PERMISSIONS } from '../lib/permissions';
import { Avatar, Button, Dropdown, Layout, Menu, theme } from 'antd';
const { Header, Sider, Content } = Layout;

function AdminLayout({ children }) {
  const { auth } = usePage().props
  const { url } = usePage()
  const [collapsed, setCollapsed] = useState(false);

  const {
    token: { colorBgContainer, borderRadiusLG },
  } = theme.useToken();

  const handleLogout = () => {
    router.post('/logout');
  };

  // antd v5 Dropdown expects a menu config object, not a <Menu> element.
  const userMenu = {
    items: [
      { key: 'home', icon: <HomeOutlined />, label: <Link href='/'>Visit site</Link> },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: 'Logout', onClick: handleLogout },
    ],
  };

  const navItems = [
    { key: '/admin/dashboard', icon: <DashboardOutlined />, label: <Link href='/admin/dashboard'>Dashboard</Link> },
    { key: '/admin/items', icon: <VideoCameraOutlined />, label: <Link href='/admin/items'>Items</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/blogs/create', icon: <FileAddOutlined />, label: <Link href='/blogs/create'>New Blog</Link> },
  ].filter(Boolean);
  const selectedKey = navItems.find((item) => url.startsWith(item.key))?.key
    ?? (url.startsWith('/admin/item') ? '/admin/items' : '/admin/dashboard');

  return (
    <Layout>
      <Sider trigger={null} collapsible collapsed={collapsed}>
        <div className="demo-logo-vertical" />
        <Menu
          theme="dark"
          mode="inline"
          selectedKeys={[selectedKey]}
          items={navItems}
        />
      </Sider>
      <Layout className='min-h-screen'>
        <Header style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
          <Button
            type="text"
            icon={collapsed ? <MenuUnfoldOutlined /> : <MenuFoldOutlined />}
            onClick={() => setCollapsed(!collapsed)}
            style={{
              fontSize: '16px',
              width: 74,
              height: 74,
            }}
            className='text-white'
          />
          <Dropdown menu={userMenu} placement="bottomRight">
            <Button type="text" className='text-white'>
              <Avatar style={{ backgroundColor: '#87d068', marginRight: 8 }} size="small">
                {auth?.user?.name?.charAt(0).toUpperCase()}
              </Avatar>
              {auth?.user?.name}
            </Button>
          </Dropdown>
        </Header>
        <Content
          style={{
            margin: '24px 16px',
            padding: 24,
            background: colorBgContainer,
            borderRadius: borderRadiusLG,
          }}
        >
          {children}
        </Content>
      </Layout>
    </Layout>
  )
}

export default AdminLayout
