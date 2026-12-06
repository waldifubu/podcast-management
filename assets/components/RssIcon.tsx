/**
 * The RSS symbol: a dot and three growing waves. Bootstrap Icons has only two waves, so this icon is drawn here.
 * It takes the color and the size of the text around it.
 */
export default function RssIcon({ className }: { className?: string }) {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            width="1em"
            height="1em"
            viewBox="0 0 16 16"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            strokeLinecap="round"
            className={className}
            aria-hidden="true"
        >
            <circle cx="3" cy="13" r="1.3" fill="currentColor" stroke="none" />
            <path d="M2 8.2a5.8 5.8 0 0 1 5.8 5.8" />
            <path d="M2 4.6a9.4 9.4 0 0 1 9.4 9.4" />
            <path d="M2 1.2a12.8 12.8 0 0 1 12.8 12.8" />
        </svg>
    );
}
