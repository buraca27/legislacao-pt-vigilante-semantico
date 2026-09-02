import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Estrela de favorito (extra, fora do F1-F9), reutilizada na lista e na
 * página de uma lei. Estado otimista: muda visualmente de imediato,
 * revertido só se o pedido ao servidor falhar de facto — favoritar não é
 * uma operação que precise de esperar por confirmação para parecer
 * responsiva.
 */
export default function FavoritoButton({ publicacaoId, inicial, className = '' }) {
    const [favorito, setFavorito] = useState(inicial);
    const [aProcessar, setAProcessar] = useState(false);

    const alternar = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (aProcessar) return;

        const novoEstado = !favorito;
        setFavorito(novoEstado);
        setAProcessar(true);

        const opcoes = {
            preserveScroll: true,
            preserveState: true,
            onError: () => setFavorito(!novoEstado),
            onFinish: () => setAProcessar(false),
        };

        if (novoEstado) {
            router.post(route('favoritos.store', publicacaoId), {}, opcoes);
        } else {
            router.delete(route('favoritos.destroy', publicacaoId), opcoes);
        }
    };

    return (
        <button
            type="button"
            onClick={alternar}
            title={favorito ? 'Remover dos favoritos' : 'Adicionar aos favoritos'}
            className={`shrink-0 rounded-md p-2 transition hover:bg-gray-100 dark:hover:bg-gray-700 ${className}`}
        >
            <svg
                className={`h-5 w-5 ${favorito ? 'fill-amber-400 text-amber-400' : 'fill-none text-gray-400 dark:text-gray-500'}`}
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth="1.5"
            >
                <path
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.562.562 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"
                />
            </svg>
        </button>
    );
}
