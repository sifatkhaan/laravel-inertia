import { Link, router, usePage } from '@inertiajs/react'
import { Drawer, Dropdown } from 'antd';
import { useState } from 'react'
import { FiChevronDown, FiGlobe, FiHeart, FiMenu, FiSearch, FiShoppingBag, FiUser, FiX } from 'react-icons/fi';
import { can, PERMISSIONS } from '../lib/permissions'
import { switchLocale, useT } from '../lib/i18n';
import Button from '../components/ui/Button';
import Container from '../components/ui/Container';
import Logo from '../components/ui/Logo';

function Banner({ tone, children }) {
  const tones = {
    success: 'bg-success-bg text-success-text',
    warning: 'bg-warning-bg text-warning-text',
    danger: 'bg-danger-bg text-danger-text',
  };
  return <div role="status" className={`px-4 py-2 text-center text-sm ${tones[tone]}`}>{children}</div>;
}

/** Shows the other language, in that language, so everyone can find it. */
export function LanguageSwitch({ className = '' }) {
  const { locale, t } = useT()
  const other = locale === 'bn' ? 'en' : 'bn'
  return (
    <button type="button" onClick={() => switchLocale(other)} lang={other}
      title={t('Change language')}
      className={`inline-flex h-8 items-center gap-1.5 rounded px-3 text-sm text-ink-muted hover:bg-paper-200 hover:text-ink ${className}`}>
      <FiGlobe aria-hidden /> {other === 'en' ? 'English' : 'বাংলা'}
    </button>
  )
}

/** The shop search, opened from the magnifier in the header. */
function SearchBar({ onClose }) {
  const { t } = useT()
  const [q, setQ] = useState(() => new URLSearchParams(window.location.search).get('q') ?? '')
  const submit = (e) => {
    e.preventDefault()
    if (!q.trim()) return
    router.get('/shop', { q: q.trim() })
    onClose()
  }
  return (
    <div className='border-t border-paper-300 bg-paper-50'>
      <Container className='py-3'>
        <form role='search' onSubmit={submit} className='flex items-center gap-2'>
          <label htmlFor='site-search' className='sr-only'>{t('Search artworks')}</label>
          <input id='site-search' type='search' autoFocus value={q} onChange={(e) => setQ(e.target.value)} maxLength={80} enterKeyHint='search'
            placeholder={t('Search by title, artist, medium or subject')}
            onKeyDown={(e) => e.key === 'Escape' && onClose()}
            className='min-w-0 flex-1 rounded border border-paper-400 bg-white px-3 py-2 text-base text-ink focus:border-sage-500 focus:ring-sage-500' />
          <Button type='submit' size='sm'><FiSearch aria-hidden /> <span className='hidden sm:inline'>{t('Search')}</span></Button>
          <button type='button' onClick={onClose} className='rounded p-2 text-xl text-ink-muted hover:text-ink' aria-label={t('Close search')}><FiX /></button>
        </form>
      </Container>
    </div>
  )
}

export default function Layout({ children }) {
  const [menuOpen, setMenuOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const { props: { categories = [], auth, errors, flash, cartCount = 0 }, url } = usePage()
  const { t, n } = useT()
  const user = auth?.user
  const isAdmin = can(user, PERMISSIONS.ACCESS_ADMIN_PANEL)
  const canCreateBlog = can(user, PERMISSIONS.MANAGE_CONTENT)
  const isArtist = user?.artist?.status === 'approved'
  const isActive = (href) => href !== '#' && (href === '/' ? url === '/' : url.startsWith(href))

  const nav = [
    { href: '/', label: t('Home') },
    { href: '/shop', label: t('Shop') },
    { href: '/blog-list', label: t('Journal') },
    { href: '/artists/join', label: t('Sell your art') },
    { href: '#', label: t('About') },
    { href: '#', label: t('Contact') },
  ]
  const writeLink = { href: '/blogs/create', label: t('Write') }

  const categoryMenu = {
    items: categories.map((category) => ({
      key: category.id,
      label: <Link href={`/category/${category.id}`}>{category.name}</Link>,
      children: category.children?.length ? [
        { key: `${category.id}-all`, label: <Link href={`/category/${category.id}`}>{t('All :name', { name: category.name })}</Link> },
        ...category.children.map((sub) => ({
          key: sub.id,
          label: <Link href={`/category/${category.id}?subcategory_id=${sub.id}`}>{sub.name}</Link>,
        })),
      ] : undefined,
    })),
  }

  const moreMenu = {
    items: [...nav.slice(4), ...(canCreateBlog ? [writeLink] : [])].map((item) => ({ key: item.label, label: <Link href={item.href}>{item.label}</Link> })),
  }

  const searchButton = (
    <button type='button' onClick={() => setSearchOpen(!searchOpen)} aria-expanded={searchOpen} aria-label={t('Search artworks')}
      className='rounded p-2 text-xl text-ink-muted hover:bg-paper-200 hover:text-ink'>
      <FiSearch aria-hidden />
    </button>
  )

  const cartButton = (
    <Link href='/cart' aria-label={cartCount ? t('Cart, :count items', { count: n(cartCount) }) : t('Cart')}
      className='relative rounded p-2 text-xl text-ink-muted hover:bg-paper-200 hover:text-ink'>
      <FiShoppingBag aria-hidden />
      {cartCount > 0 && (
        <span aria-hidden className='absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-clay-600 px-1 text-xs font-semibold text-white'>
          {n(Math.min(cartCount, 99))}
        </span>
      )}
    </Link>
  )
  // Desktop: everything about the account sits in one menu under the name, so the header row never grows.
  const userMenu = user && {
    items: [
      ...(isAdmin ? [{ key: 'admin', label: <Link href='/admin/dashboard'>{t('Admin')}</Link> }] : []),
      ...(isArtist ? [{ key: 'artist', label: <Link href='/artist'>{t('Artist dashboard')}</Link> }] : []),
      { key: 'saved', label: <Link href='/wishlist'>{t('Saved artworks')}</Link> },
      { key: 'profile', label: <Link href='/profile'>{t('Profile')}</Link> },
      { type: 'divider' },
      { key: 'logout', label: t('Log out'), onClick: () => router.post('/logout') },
    ],
  }
  const desktopAccount = user ? (
    <>
      <Link href='/wishlist' aria-label={t('Saved artworks')} title={t('Saved artworks')}
        className='rounded p-2 text-xl text-ink-muted hover:bg-paper-200 hover:text-ink'>
        <FiHeart aria-hidden />
      </Link>
      <Dropdown menu={userMenu} placement='bottomRight' trigger={['click']}>
        <button type='button' className='ml-1 inline-flex h-8 max-w-[10rem] items-center gap-1.5 rounded px-2 text-sm text-ink hover:bg-paper-200'>
          <FiUser aria-hidden className='shrink-0' /> <span className='truncate'>{user.name?.split(' ')[0]}</span> <FiChevronDown aria-hidden className='shrink-0' />
        </button>
      </Dropdown>
    </>
  ) : (
    <>
      <Button href="/login" variant="ghost" size="sm">{t('Log in')}</Button>
      <Button href="/register" variant="secondary" size="sm">{t('Sign up')}</Button>
    </>
  )
  const cartError = errors?.cart || errors?.quantity || errors?.wishlist

  const navLink = (item, extra = '') => (
    <Link key={item.label} href={item.href}
      className={`whitespace-nowrap text-[0.95rem] ${isActive(item.href) ? 'text-ink font-semibold' : 'text-ink-muted hover:text-ink'} ${extra}`}>
      {item.label}
    </Link>
  )

  const accountActions = user ? (
    <>
      {isAdmin && <Button href="/admin/dashboard" variant="ghost" size="sm">{t('Admin')}</Button>}
      {isArtist && <Button href="/artist" variant="ghost" size="sm">{t('Artist dashboard')}</Button>}
      <Button href="/wishlist" variant="ghost" size="sm"><FiHeart aria-hidden /> {t('Saved')}</Button>
      <Button href="/profile" variant="ghost" size="sm"><FiUser aria-hidden /> {user.name?.split(' ')[0]}</Button>
      <Button href="/logout" method="post" variant="outline" size="sm">{t('Log out')}</Button>
    </>
  ) : (
    <>
      <Button href="/login" variant="ghost" size="sm">{t('Log in')}</Button>
      <Button href="/register" variant="secondary" size="sm">{t('Sign up')}</Button>
    </>
  )

  return (
    // overflow-x-clip: a safety net so no page can ever scroll sideways (clip, unlike hidden, keeps the sticky header working).
    <div className='flex min-h-screen flex-col overflow-x-clip'>
      {errors?.access && <Banner tone="danger">{errors.access}</Banner>}
      {flash?.success && <Banner tone="success">{flash.success}</Banner>}
      {cartError && <Banner tone="danger">{cartError}</Banner>}
      {user && user.email_verified === false && !url.startsWith('/verify-email') && (
        <Banner tone="warning">
          {t('Please confirm your email address.')} <Link href="/verify-email" className='font-semibold underline'>{t('Send the link again')}</Link>
        </Banner>
      )}

      <header className='sticky top-0 z-30 border-b border-paper-300 bg-paper-50/95 backdrop-blur'>
        <Container className='flex h-16 items-center justify-between gap-2 md:h-20 md:gap-6'>
          <Logo />

          {/* The full menu only where it fits on one line (1280px+); smaller screens use the ☰ menu. */}
          <nav className='hidden min-w-0 items-center gap-6 xl:flex' aria-label={t('Main')}>
            {nav.slice(0, 2).map((item) => navLink(item))}
            <Dropdown menu={categoryMenu} placement="bottom">
              <button type="button" className={`flex items-center gap-1 whitespace-nowrap text-[0.95rem] ${url.startsWith('/category') ? 'text-ink font-semibold' : 'text-ink-muted hover:text-ink'}`}>
                {t('Collections')} <FiChevronDown aria-hidden />
              </button>
            </Dropdown>
            {nav.slice(2, 4).map((item) => navLink(item))}
            <Dropdown menu={moreMenu} placement="bottom">
              <button type="button" className='flex items-center gap-1 whitespace-nowrap text-[0.95rem] text-ink-muted hover:text-ink'>
                {t('More')} <FiChevronDown aria-hidden />
              </button>
            </Dropdown>
          </nav>

          <div className='hidden shrink-0 items-center gap-1 xl:flex'>
            {searchButton}
            {cartButton}
            <LanguageSwitch />
            {desktopAccount}
          </div>

          <div className='flex items-center xl:hidden'>
            {searchButton}
            {cartButton}
            <LanguageSwitch className='!px-2' />
            <button type="button" onClick={() => setMenuOpen(true)} className='rounded p-2 text-2xl text-ink' aria-label={t('Open menu')}>
              <FiMenu />
            </button>
          </div>
        </Container>
        {searchOpen && <SearchBar onClose={() => setSearchOpen(false)} />}
      </header>

      <Drawer
        placement="right"
        closable={false}
        onClose={() => setMenuOpen(false)}
        open={menuOpen}
        width="min(85vw, 360px)"
        styles={{ body: { padding: 0, background: '#FDFBF8' } }}
      >
        <div className='flex items-center justify-between border-b border-paper-300 px-5 py-4'>
          <Logo />
          <button type="button" onClick={() => setMenuOpen(false)} className='rounded p-2 text-2xl' aria-label={t('Close menu')}><FiX /></button>
        </div>
        <nav className='flex flex-col px-5 py-3' aria-label={t('Main')} onClick={(e) => e.target.closest('a') && setMenuOpen(false)}>
          {nav.slice(0, 2).map((item) => navLink(item, 'border-b border-paper-200 py-3'))}
          <p className='eyebrow pt-5 pb-2'>{t('Collections')}</p>
          {categories.map((category) => (
            <Link key={category.id} href={`/category/${category.id}`} className='border-b border-paper-200 py-3 text-ink-muted hover:text-ink'>
              {category.name}
            </Link>
          ))}
          <div className='pt-4' />
          {nav.slice(2).map((item) => navLink(item, 'border-b border-paper-200 py-3'))}
          {canCreateBlog && navLink(writeLink, 'border-b border-paper-200 py-3')}
          <div className='flex flex-wrap gap-2 pt-6'>{accountActions}</div>
        </nav>
      </Drawer>

      <main className='flex-grow'>
        {children}
      </main>

      <footer className="mt-16 bg-ink-900 text-paper-300">
        <Container className='grid gap-10 py-12 md:grid-cols-[2fr_1fr_1fr]'>
          <div>
            <Logo light />
            <p className='mt-4 max-w-sm text-sm leading-relaxed text-paper-400'>
              {t('Original art from Bangladeshi artists, chosen with care and delivered safely to your door.')}
            </p>
          </div>
          <div>
            <p className='eyebrow mb-3 !text-white'>{t('Explore')}</p>
            <ul className='space-y-2 text-sm'>
              {categories.slice(0, 5).map((category) => (
                <li key={category.id}><Link href={`/category/${category.id}`} className='hover:text-white'>{category.name}</Link></li>
              ))}
              <li><Link href="/blog-list" className='hover:text-white'>{t('Journal')}</Link></li>
            </ul>
          </div>
          <div>
            <p className='eyebrow mb-3 !text-white'>{t('Help')}</p>
            <ul className='space-y-2 text-sm'>
              <li><Link href="/artists/join" className='hover:text-white'>{t('Sell your art')}</Link></li>
              <li><Link href="#" className='hover:text-white'>{t('Contact us')}</Link></li>
              <li><Link href="#" className='hover:text-white'>{t('Privacy policy')}</Link></li>
              <li><Link href="#" className='hover:text-white'>{t('Terms of service')}</Link></li>
            </ul>
          </div>
        </Container>
        <div className='border-t border-white/10'>
          <Container className='py-5 text-xs text-paper-400'>
            {t('© :year Borno Bilash. All rights reserved.', { year: n(new Date().getFullYear(), { useGrouping: false }) })}
          </Container>
        </div>
      </footer>
    </div>
  )
}
