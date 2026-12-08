import { Head, usePage } from '@inertiajs/react';
import { FiAward, FiShield, FiTruck } from 'react-icons/fi';
import Button from '../../components/ui/Button';
import Card from '../../components/ui/Card';
import Container from '../../components/ui/Container';
import { useT } from '../../lib/i18n';

const BENEFITS = [
    { icon: FiAward, title: 'Your work, your name', text: 'You keep the copyright. Every artwork is shown with your name and your story.' },
    { icon: FiShield, title: 'Safe payment', text: 'Buyers pay us first, so you never chase money. It reaches you after delivery.' },
    { icon: FiTruck, title: 'We help with delivery', text: 'Packing guide, courier booking and insurance for valuable work.' },
];

const STEPS = [
    ['Create an account', 'Sign up and confirm your email.'],
    ['Tell us about yourself', 'Your artist name, a short bio and where you are.'],
    ['Show your work', 'A photo of you and at least 3 photos of finished work.'],
    ['Accept the agreement', 'Then our team reviews your application.'],
];

export default function Join({ commission, tiers = [], maxPerItem = null, fee, application }) {
    const { t, n, taka } = useT();
    const { auth } = usePage().props;

    const cta = application
        ? application === 'approved'
            ? { href: '/artist', label: t('Open my dashboard') }
            : { href: '/artist/apply', label: ['draft', 'rejected'].includes(application) ? t('Continue your application') : t('See your application') }
        : { href: auth?.user ? '/artist/apply' : '/register?artist=1', label: t('Apply to sell') };

    return (
        <>
            <Head title={t('Sell your art')} />
            <section className="bg-sage-50 py-14 md:py-20">
                <Container className="max-w-3xl text-center">
                    <p className="eyebrow mb-3">{t('For artists')}</p>
                    <h1 className="text-4xl font-semibold leading-tight md:text-5xl">{t('Sell your original art to people who value it')}</h1>
                    <p className="mx-auto mt-4 max-w-xl text-lg text-ink-muted">
                        {t('Borno Bilash is a marketplace only for handmade, original work by artists in Bangladesh.')}
                    </p>
                    <div className="mt-8 flex flex-wrap justify-center gap-3">
                        <Button href={cta.href} size="lg">{cta.label}</Button>
                        {!auth?.user && <Button href="/login?artist=1" variant="outline" size="lg">{t('I already have an account')}</Button>}
                    </div>
                </Container>
            </section>

            <Container className="py-12 md:py-16">
                <div className="grid gap-5 md:grid-cols-3">
                    {BENEFITS.map(({ icon: Icon, title, text }) => (
                        <Card key={title}>
                            <Icon aria-hidden className="mb-3 text-2xl text-sage-700" />
                            <h2 className="text-xl font-semibold">{t(title)}</h2>
                            <p className="mt-2 text-ink-muted">{t(text)}</p>
                        </Card>
                    ))}
                </div>

                <div className="mt-14 grid gap-10 md:grid-cols-2">
                    <div>
                        <h2 className="text-3xl font-semibold">{t('How to join')}</h2>
                        <ol className="mt-6 space-y-5">
                            {STEPS.map(([title, text], i) => (
                                <li key={title} className="flex gap-4">
                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sage-700 text-sm font-semibold text-white">{n(i + 1)}</span>
                                    <div>
                                        <p className="font-semibold">{t(title)}</p>
                                        <p className="text-ink-muted">{t(text)}</p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </div>
                    <Card className="self-start">
                        <h2 className="text-2xl font-semibold">{t('What it costs')}</h2>
                        <dl className="mt-4 divide-y divide-paper-200">
                            <div className="flex justify-between gap-4 py-3">
                                <dt className="text-ink-muted">{t('Commission on each sale')}</dt>
                                <dd className="font-semibold">{t('from :rate%', { rate: n(commission) })}</dd>
                            </div>
                            {tiers.map((tier) => (
                                <div key={tier.above} className="flex justify-between gap-4 py-3">
                                    <dt className="text-ink-muted">{t('On the part of a price above :amount', { amount: taka(tier.above) })}</dt>
                                    <dd className="shrink-0 font-semibold">{n(tier.rate)}%</dd>
                                </div>
                            ))}
                            {maxPerItem !== null && (
                                <div className="flex justify-between gap-4 py-3">
                                    <dt className="text-ink-muted">{t('Most commission on one artwork')}</dt>
                                    <dd className="shrink-0 font-semibold">{taka(maxPerItem)}</dd>
                                </div>
                            )}
                            <div className="flex justify-between gap-4 py-3">
                                <dt className="text-ink-muted">{t('Registration fee (one time)')}</dt>
                                <dd className="font-semibold">{taka(fee)}</dd>
                            </div>
                        </dl>
                        <p className="mt-3 text-sm text-ink-muted">{t('No monthly charges. You only pay commission when something sells. The fee can be waived for new artists.')}</p>
                    </Card>
                </div>
            </Container>
        </>
    );
}
