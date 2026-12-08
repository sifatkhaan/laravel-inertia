import { Head, usePage } from '@inertiajs/react'
import { useT } from '../../lib/i18n'

function Dashboard() {
    const { auth } = usePage().props
    const { t } = useT()
    return (
        <div>
            <Head title={t('Dashboard')} />
            <h1 className="text-4xl font-semibold">{t('Dashboard')}</h1>
            <p className="mt-2 text-ink-muted">{t('Welcome, :name!', { name: auth?.user?.name })}</p>
        </div>
    )
}

export default Dashboard
