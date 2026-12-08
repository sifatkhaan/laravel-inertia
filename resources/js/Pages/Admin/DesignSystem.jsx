import { Head } from '@inertiajs/react'
import { Button as AntButton, Slider, Tag } from 'antd'
import tokens from '../../lib/design-tokens.json'
import ArtworkCard from '../../components/ArtworkCard'
import FormField from '../../components/FormField'
import Alert from '../../components/ui/Alert'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Price from '../../components/ui/Price'

const SAMPLE = { id: 0, title: 'Sample artwork', price: 250000, stock: 1, image_url: null, artist: { display_name: 'Artist name' } }

function Section({ title, children }) {
    return (
        <section className='mb-12'>
            <h2 className='mb-4 border-b border-paper-300 pb-2 text-2xl font-semibold'>{title}</h2>
            {children}
        </section>
    )
}

/** Reference page: every colour, font and component of the design system in one place. */
export default function DesignSystem() {
    const palettes = ['paper', 'ink', 'sage', 'clay']

    return (
        <div className='max-w-5xl'>
            <Head title="Design system" />
            <p className='eyebrow mb-2'>Reference</p>
            <h1 className='mb-2 text-4xl font-semibold'>Design system</h1>
            <p className='mb-10 text-ink-muted'>"Quiet gallery": the artwork is the star, the interface stays calm. Use only these colours and components.</p>

            <Section title="Colours">
                <div className='space-y-4'>
                    {palettes.map((name) => (
                        <div key={name}>
                            <p className='mb-2 text-sm font-medium'>{name}</p>
                            <div className='flex flex-wrap gap-2'>
                                {Object.entries(tokens.colors[name]).filter(([shade]) => shade !== 'DEFAULT').map(([shade, hex]) => (
                                    <div key={shade} className='w-24'>
                                        <div className='h-14 rounded border border-black/5' style={{ background: hex }} />
                                        <p className='mt-1 text-xs'>{name}-{shade}</p>
                                        <p className='text-xs text-ink-muted'>{hex}</p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
                <p className='mt-4 text-sm text-ink-muted'>
                    Terracotta (clay-600) is only for the main action on a page. Sage is for links, selection and supporting buttons.
                </p>
            </Section>

            <Section title="Type">
                <p className='font-display text-5xl font-semibold'>Cormorant Garamond for titles</p>
                <p className='font-bangla-display mt-2 text-4xl font-semibold'>বাংলা শিরোনাম: Noto Serif Bengali</p>
                <p className='mt-4 text-lg'>Inter for body text, prices, labels and forms.</p>
                <p className='font-bangla mt-1 text-lg'>বাংলা লেখা: Hind Siliguri, পড়তে আরাম।</p>
                <p className='eyebrow mt-4'>Eyebrow label</p>
            </Section>

            <Section title="Buttons">
                <div className='flex flex-wrap items-center gap-3'>
                    <Button>Primary</Button>
                    <Button variant="secondary">Secondary</Button>
                    <Button variant="outline">Outline</Button>
                    <Button variant="ghost">Ghost</Button>
                    <Button variant="danger">Danger</Button>
                    <Button loading>Saving…</Button>
                    <Button disabled>Disabled</Button>
                </div>
                <div className='mt-3 flex flex-wrap items-center gap-3'>
                    <Button size="sm">Small</Button><Button>Medium</Button><Button size="lg">Large</Button>
                </div>
                <p className='mt-4 mb-2 text-sm text-ink-muted'>Admin (antd) uses the same colours:</p>
                <div className='flex flex-wrap items-center gap-3'>
                    <AntButton type="primary">antd primary</AntButton>
                    <AntButton>antd default</AntButton>
                    <Tag color="green">tag</Tag>
                    <div className='w-48'><Slider range defaultValue={[20, 70]} /></div>
                </div>
            </Section>

            <Section title="Badges and messages">
                <div className='mb-4 flex flex-wrap gap-2'>
                    <Badge>Neutral</Badge><Badge tone="sage">Sage</Badge><Badge tone="clay">Clay</Badge>
                    <Badge tone="success">In stock</Badge><Badge tone="warning">Only 1 left</Badge><Badge tone="danger">Sold out</Badge>
                </div>
                <div className='grid gap-2 md:grid-cols-2'>
                    <Alert tone="success">Your order has been placed.</Alert>
                    <Alert tone="warning">Your email is not verified yet.</Alert>
                    <Alert tone="danger">The payment could not be completed.</Alert>
                    <Alert tone="info">Delivery takes 3 to 5 days.</Alert>
                </div>
            </Section>

            <Section title="Cards, forms and prices">
                <div className='grid gap-6 md:grid-cols-3'>
                    <ArtworkCard artwork={SAMPLE} />
                    <Card className='md:col-span-2'>
                        <FormField id="demo-name" label="Full name" placeholder="Your name" hint="As it should appear on the parcel." />
                        <FormField id="demo-phone" label="Mobile number" defaultValue="0171" error="Enter an 11-digit number starting with 01." />
                        <p className='text-sm text-ink-muted'>Prices use lakh grouping: <Price amount={250000} /> · <Price amount={1200} /></p>
                    </Card>
                </div>
            </Section>
        </div>
    )
}
