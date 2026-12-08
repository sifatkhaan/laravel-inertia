export default function InputError({ message, className = '', ...props }) {
    return message ? (
        <p {...props} className={`text-sm text-danger-text ${className}`}>{message}</p>
    ) : null;
}
