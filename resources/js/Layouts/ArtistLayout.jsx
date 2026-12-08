import React from 'react'
import {
  AppstoreOutlined,
  DashboardOutlined,
  PictureOutlined,
  ShoppingOutlined,
  StarOutlined,
  UserOutlined,
  WalletOutlined,
} from '@ant-design/icons';
import { Link, usePage } from '@inertiajs/react';
import { useT } from '../lib/i18n';
import PanelLayout from './PanelLayout';

/** Artist panel. Sections that later steps build are listed but greyed out, so artists see what is coming. */
export default function ArtistLayout({ children }) {
  const { auth } = usePage().props
  const { url } = usePage()
  const { t } = useT()
  const slug = auth?.user?.artist?.slug

  const soon = (key, icon, label) => ({
    key, icon, disabled: true,
    label: <span className='flex items-center justify-between gap-2'>{t(label)}<span className='text-[0.65rem] uppercase tracking-wider opacity-70'>{t('Soon')}</span></span>,
  })

  const navItems = [
    { key: '/artist', icon: <DashboardOutlined />, label: <Link href='/artist'>{t('Overview')}</Link> },
    soon('artworks', <PictureOutlined />, 'My artworks'),
    soon('orders', <ShoppingOutlined />, 'Orders'),
    soon('earnings', <WalletOutlined />, 'Earnings and payouts'),
    soon('reviews', <StarOutlined />, 'Reviews'),
    slug && { key: 'public', icon: <UserOutlined />, label: <a href={`/artists/${slug}`} target='_blank' rel='noopener'>{t('My public page')}</a> },
  ].filter(Boolean)

  return (
    <PanelLayout homeHref='/artist' label={t('Artist')} items={navItems} selectedKey={url.split('?')[0] === '/artist' ? '/artist' : ''}
      userMenuItems={[{ key: 'shop', icon: <AppstoreOutlined />, label: <Link href='/profile'>{t('My account')}</Link> }]}>
      {children}
    </PanelLayout>
  )
}
