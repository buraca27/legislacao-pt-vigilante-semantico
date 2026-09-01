export default function ApplicationLogo(props) {
    return (
        <svg
            {...props}
            viewBox="0 0 48 48"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
        >
            {/* Documento com canto dobrado */}
            <path
                d="M10 4H26L34 12V44H10V4Z"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.5"
                strokeLinejoin="round"
            />
            <path
                d="M26 4V12H34"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.5"
                strokeLinejoin="round"
            />

            {/* Linhas de texto */}
            <path
                d="M14.5 20H29.5"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.2"
                strokeLinecap="round"
            />
            <path
                d="M14.5 26H29.5"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.2"
                strokeLinecap="round"
            />

            {/* Lupa a "vigiar" o documento */}
            <circle
                cx="18.5"
                cy="34"
                r="6"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.3"
            />
            <path
                d="M22.7 38.2L28.5 44"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.6"
                strokeLinecap="round"
            />
        </svg>
    );
}
