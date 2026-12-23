import React from 'react'
import {
  BankOutlined,
  FileDoneOutlined,
  MailOutlined,
  FileTextOutlined,
  PictureOutlined,
  DashboardOutlined,
  AppstoreOutlined,
  AuditOutlined,
  BgColorsOutlined, CarOutlined, SafetyCertificateOutlined, StarOutlined,
  HistoryOutlined,
  AccountBookOutlined,
  BarChartOutlined,
  SendOutlined,
  RollbackOutlined,
  MessageOutlined,
  PercentageOutlined,
  ShoppingOutlined,
  TagOutlined,
  TeamOutlined,
  UserDeleteOutlined,
  UserSwitchOutlined,
  FileAddOutlined,
  VideoCameraOutlined,
  WalletOutlined,
} from '@ant-design/icons';
import { Link, usePage } from "@inertiajs/react";
import { can, PERMISSIONS } from '../lib/permissions';
import { useT } from '../lib/i18n';
import PanelLayout from './PanelLayout';

function AdminLayout({ children }) {
  const { auth, contactCount = 0 } = usePage().props
  const { url } = usePage()
  const { t, n } = useT()

  const navItems = [
    { key: '/admin/dashboard', icon: <DashboardOutlined />, label: <Link href='/admin/dashboard'>{t('Dashboard')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_ORDERS) &&
      { key: '/admin/orders', icon: <ShoppingOutlined />, label: <Link href='/admin/orders'>{t('Orders')}</Link> },
    (can(auth?.user, PERMISSIONS.VERIFY_PAYMENTS) || can(auth?.user, PERMISSIONS.MANAGE_PAYOUTS)) &&
      { key: '/admin/advances', icon: <FileDoneOutlined />, label: <Link href='/admin/advances'>{t('Custom artwork advances')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_ORDERS) &&
      { key: '/admin/contact', icon: <MailOutlined />, label: <Link href='/admin/contact'>{t('Contact messages')}{contactCount > 0 ? ` (${n(contactCount)})` : ''}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_ORDERS) &&
      { key: '/admin/returns', icon: <RollbackOutlined />, label: <Link href='/admin/returns'>{t('Returns and refunds')}</Link> },
    { key: '/admin/items', icon: <VideoCameraOutlined />, label: <Link href='/admin/items'>{t('Artworks')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CATALOG) &&
      { key: '/admin/categories', icon: <AppstoreOutlined />, label: <Link href='/admin/categories'>{t('Categories')}</Link> },
    can(auth?.user, PERMISSIONS.REVIEW_ARTWORKS) &&
      { key: '/admin/reviews', icon: <AuditOutlined />, label: <Link href='/admin/reviews'>{t('Artwork reviews')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_ARTISTS) &&
      { key: '/admin/artists', icon: <TeamOutlined />, label: <Link href='/admin/artists'>{t('Artists')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/admin/journal', icon: <FileAddOutlined />, label: <Link href='/admin/journal'>{t('Journal')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/admin/pages', icon: <FileTextOutlined />, label: <Link href='/admin/pages'>{t('Site pages')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_CONTENT) &&
      { key: '/admin/banners', icon: <PictureOutlined />, label: <Link href='/admin/banners'>{t('Home banners')}</Link> },
    can(auth?.user, PERMISSIONS.VIEW_REPORTS) &&
      { key: '/admin/reports', icon: <BarChartOutlined />, label: <Link href='/admin/reports'>{t('Reports')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_PAYOUTS) &&
      { key: '/admin/ledger', icon: <AccountBookOutlined />, label: <Link href='/admin/ledger'>{t('Artist ledger')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_PAYOUTS) &&
      { key: '/admin/payouts', icon: <SendOutlined />, label: <Link href='/admin/payouts'>{t('Withdrawals')}</Link> },
    can(auth?.user, PERMISSIONS.MODERATE_REVIEWS) &&
      { key: '/admin/feedback', icon: <StarOutlined />, label: <Link href='/admin/feedback'>{t('Reviews and questions')}</Link> },
    can(auth?.user, PERMISSIONS.HANDLE_COPYRIGHT_REPORTS) &&
      { key: '/admin/copyright', icon: <SafetyCertificateOutlined />, label: <Link href='/admin/copyright'>{t('Copyright reports')}</Link> },
    can(auth?.user, PERMISSIONS.MODERATE_MESSAGES) &&
      { key: '/admin/messages', icon: <MessageOutlined />, label: <Link href='/admin/messages'>{t('Flagged messages')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_COUPONS) &&
      { key: '/admin/coupons', icon: <TagOutlined />, label: <Link href='/admin/coupons'>{t('Coupons')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_SETTINGS) &&
      { key: '/admin/settings/commission', icon: <PercentageOutlined />, label: <Link href='/admin/settings/commission'>{t('Commission rules')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_SETTINGS) &&
      { key: '/admin/settings/shipping', icon: <CarOutlined />, label: <Link href='/admin/settings/shipping'>{t('Delivery charges')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_SETTINGS) &&
      { key: '/admin/settings/money-rules', icon: <BankOutlined />, label: <Link href='/admin/settings/money-rules'>{t('Withdrawals and advances')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_SETTINGS) &&
      { key: '/admin/settings/payments', icon: <WalletOutlined />, label: <Link href='/admin/settings/payments'>{t('Payment settings')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_USERS) &&
      { key: '/admin/team', icon: <UserSwitchOutlined />, label: <Link href='/admin/team'>{t('Team')}</Link> },
    can(auth?.user, PERMISSIONS.MANAGE_USERS) &&
      { key: '/admin/account-deletions', icon: <UserDeleteOutlined />, label: <Link href='/admin/account-deletions'>{t('Account deletion')}</Link> },
    can(auth?.user, PERMISSIONS.VIEW_ACTIVITY_LOG) &&
      { key: '/admin/activity', icon: <HistoryOutlined />, label: <Link href='/admin/activity'>{t('Activity log')}</Link> },
    { key: '/admin/design', icon: <BgColorsOutlined />, label: <Link href='/admin/design'>{t('Design system')}</Link> },
  ].filter(Boolean);
  const selectedKey = navItems.find((item) => url.startsWith(item.key))?.key
    ?? (url.startsWith('/admin/item') ? '/admin/items' : '/admin/dashboard');

  return (
    <PanelLayout homeHref='/admin/dashboard' label={t('Admin')} items={navItems} selectedKey={selectedKey}>
      {children}
    </PanelLayout>
  )
}

export default AdminLayout
