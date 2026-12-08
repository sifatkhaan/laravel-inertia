import { useForm } from '@inertiajs/react';
import { ApplicationShell, SelectField, TextAreaField } from '../../../components/ArtistApplication';
import FormField from '../../../components/FormField';
import SubmitButton from '../../../components/SubmitButton';
import Card from '../../../components/ui/Card';
import { useT } from '../../../lib/i18n';

const NETWORK_LABELS = { facebook: 'Facebook', instagram: 'Instagram', youtube: 'YouTube', behance: 'Behance' };

export default function Profile({ steps, profile, divisions, networks }) {
    const { t, n } = useT();
    const { data, setData, post, processing, errors } = useForm({
        display_name: profile?.display_name ?? '',
        bio: profile?.bio ?? '',
        story: profile?.story ?? '',
        division: profile?.division ?? '',
        district: profile?.district ?? '',
        website: profile?.website ?? '',
        social_links: Object.fromEntries(networks.map((key) => [key, profile?.social_links?.[key] ?? ''])),
    });
    const districts = divisions.find((division) => division.value === data.division)?.districts ?? [];

    const submit = (e) => {
        e.preventDefault();
        post('/artist/apply/profile', { preserveScroll: 'errors' });
    };

    return (
        <ApplicationShell steps={steps} current="profile" title={t('Your profile')}
            subtitle={t('This is what buyers will read about you. You can change it later.')}>
            <form onSubmit={submit} noValidate>
                <Card className="mb-6">
                    <FormField id="display_name" label={t('Artist name')} required maxLength={60} autoComplete="name"
                        hint={t('The name shown with your work. It can be your own name or the name you paint under.')}
                        value={data.display_name} onChange={(e) => setData('display_name', e.target.value)} error={errors.display_name} />
                    <TextAreaField id="bio" label={t('About you')} required maxLength={1500}
                        hint={t('At least :min characters: what you make, your materials and your training. (:count written)', { min: n(50), count: n(data.bio.length) })}
                        value={data.bio} onChange={(e) => setData('bio', e.target.value)} error={errors.bio} />
                    <TextAreaField id="story" label={t('Your story (optional)')} rows={4} maxLength={5000}
                        hint={t('How you started, what inspires you. Buyers love to read this.')}
                        value={data.story} onChange={(e) => setData('story', e.target.value)} error={errors.story} />
                    <div className="grid gap-x-4 sm:grid-cols-2">
                        <SelectField id="division" label={t('Division')} required placeholder={t('Select division')} options={divisions}
                            value={data.division} onChange={(e) => setData((d) => ({ ...d, division: e.target.value, district: '' }))} error={errors.division} />
                        <SelectField id="district" label={t('District')} required placeholder={t('Select district')} options={districts}
                            disabled={!data.division} value={data.district} onChange={(e) => setData('district', e.target.value)} error={errors.district} />
                    </div>
                </Card>

                <Card className="mb-6">
                    <h2 className="text-xl font-semibold">{t('Links (optional)')}</h2>
                    <p className="mb-4 mt-1 text-sm text-ink-muted">{t('Pages where we can see more of your work. They are not shown to buyers.')}</p>
                    <FormField id="website" type="url" label={t('Website')} placeholder="https://" inputMode="url"
                        value={data.website} onChange={(e) => setData('website', e.target.value)} error={errors.website} />
                    <div className="grid gap-x-4 sm:grid-cols-2">
                        {networks.map((key) => (
                            <FormField key={key} id={`social_${key}`} type="url" label={NETWORK_LABELS[key]} placeholder="https://" inputMode="url"
                                value={data.social_links[key]} onChange={(e) => setData('social_links', { ...data.social_links, [key]: e.target.value })}
                                error={errors[`social_links.${key}`]} />
                        ))}
                    </div>
                </Card>

                <div className="flex justify-end">
                    <SubmitButton processing={processing} busyText={t('Saving…')} block={false}>{t('Save and continue')}</SubmitButton>
                </div>
            </form>
        </ApplicationShell>
    );
}
