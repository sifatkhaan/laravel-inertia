import { useT } from '../lib/i18n';
import Button from './ui/Button';

export default function SubmitButton({ processing, children, busyText, className = '', block = true }) {
    const { t } = useT();
    return (
        <Button type="submit" loading={processing} block={block} className={className}>
            {processing ? (busyText ?? t('Please wait…')) : children}
        </Button>
    );
}
