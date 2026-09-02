import { useEffect, useState } from 'react';

/**
 * Modo escuro (extra, fora do F1-F9). O estado inicial da classe `dark` em
 * <html> já é decidido antes disto correr, por um script inline em
 * app.blade.php (evita o "flash" do tema errado) — este componente só lê
 * esse estado já aplicado e passa a controlá-lo a partir daqui.
 */
export default function ThemeToggle() {
    const [escuro, setEscuro] = useState(() =>
        typeof document !== 'undefined'
            ? document.documentElement.classList.contains('dark')
            : false,
    );

    useEffect(() => {
        document.documentElement.classList.toggle('dark', escuro);
        try {
            localStorage.setItem('tema', escuro ? 'escuro' : 'claro');
        } catch {
            // Modo privado ou site data bloqueado — o toggle continua a
            // funcionar nesta sessão, só não persiste entre visitas.
        }
    }, [escuro]);

    return (
        <button
            type="button"
            onClick={() => setEscuro((v) => !v)}
            title={escuro ? 'Mudar para modo claro' : 'Mudar para modo escuro'}
            className="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:outline-none dark:hover:bg-gray-700 dark:hover:text-gray-300"
        >
            {escuro ? (
                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
            ) : (
                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
            )}
        </button>
    );
}
