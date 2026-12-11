import React from 'react'
import {
  AppstoreOutlined,
  CalendarOutlined,
  EditOutlined,
  MessageOutlined,
  TagOutlined,
  DashboardOutlined,
  PictureOutlined,
  ShoppingOutlined,
  StarOutlined,
  UserOutlined,
  WalletOutlined,
} from '@ant-design/icons';
import { Link, usePage } from '@inertiajs/react';
import { useT } from '../lib/i18n';
import Alert from '../components/ui/Alert';
import PanelLayout from './PanelLayout';

/** Artist panel. Sections that later steps build are listed but greyed out, so artists see what is coming. */
export default function ArtistLayout({ children }) {
  const { auth, flash, artistAlerts } = usePage().props
  const { url } = usePage()
  const { t, n } = useT()
  const slug = auth?.user?.artist?.slug
  const path = url.split('?')[0]

  const soon = (key, icon, label) => ({
    key, icon, disabled: true,
    label: <span className='flex items-center justify-between gap-2'>{t(label)}<span className='text-[0.65rem] uppercase tracking-wider opacity-70'>{t('Soon')}</span></span>,
  })

  const badge = (count) => count > 0 && <span className='rounded-full bg-clay-600 px-1.5 text-[0.7rem] leading-5 text-white'>{n(count)}</span>
  const counted = (href, label, count) => <Link href={href} className='flex items-center justify-between gap-2'>{t(label)}{badge(count)}</Link>

  const navItems = [
    { key: '/artist', icon: <DashboardOutlined />, label: <Link href='/artist'>{t('Overview')}</Link> },
    { key: '/artist/artworks', icon: <PictureOutlined />, label: <Link href='/artist/artworks'>{t('My artworks')}</Link> },
    { key: '/artist/orders', icon: <ShoppingOutlined />, label: <Link href='/artist/orders'>{t('Orders')}</Link> },
    { key: '/artist/messages', icon: <MessageOutlined />, label: counted('/artist/messages', 'Messages', artistAlerts?.messages) },
    { key: '/artist/offers', icon: <TagOutlined />, label: counted('/artist/offers', 'Offers', artistAlerts?.offers) },
    { key: '/artist/viewings', icon: <CalendarOutlined />, label: counted('/artist/viewings', 'Viewings', artistAlerts?.viewings) },
    { key: '/artist/commissions', icon: <EditOutlined />, label: counted('/artist/commissions', 'Custom requests', artistAlerts?.commissions) },
    { key: '/artist/earnings', icon: <WalletOutlined />, label: <Link href='/artist/earnings'>{t('Earnings')}</Link> },
    { key: '/artist/feedback', icon: <StarOutlined />, label: counted('/artist/feedback', 'Reviews and questions', artistAlerts?.questions) },
    slug && { key: 'public', icon: <UserOutlined />, label: <a href={`/artists/${slug}`} target='_blank' rel='noopener'>{t('My public page')}</a> },
  ].filter(Boolean)

  return (
    <PanelLayout homeHref='/artist' label={t('Artist')} items={navItems} selectedKey={['/artist/artworks', '/artist/orders', '/artist/earnings', '/artist/messages', '/artist/offers', '/artist/viewings', '/artist/commissions', '/artist/feedback'].find((k) => path.startsWith(k)) ?? (path === '/artist' ? '/artist' : '')}
      userMenuItems={[{ key: 'shop', icon: <AppstoreOutlined />, label: <Link href='/profile'>{t('My account')}</Link> }]}>
      {flash?.success && <Alert tone='success' className='mb-5'>{flash.success}</Alert>}
      {children}
    </PanelLayout>
  )
}
