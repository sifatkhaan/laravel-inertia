import Button from './ui/Button';

export default function SubmitButton({ processing, children, busyText, className = '', block = true }) {
    return (
        <Button type="submit" loading={processing} block={block} className={className}>
            {processing ? (busyText ?? 'Please wait…') : children}
        </Button>
    );
}
