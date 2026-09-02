/**
 * Destaca ocorrências literais de `termo` dentro de `texto` (pesquisa
 * híbrida, extra fora do F1-F9) — só marca substrings exatas
 * (case-insensitive); resultados que só vieram da pesquisa semântica não
 * têm nada para destacar aqui, o que é correto: não partilham as mesmas
 * palavras, só o significado.
 */
export default function Realce({ texto, termo }) {
    if (!termo || termo.trim() === '') return <>{texto}</>;

    const escapado = termo.trim().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const partes = texto.split(new RegExp(`(${escapado})`, 'gi'));

    return (
        <>
            {partes.map((parte, i) =>
                parte.toLowerCase() === termo.trim().toLowerCase() ? (
                    <mark key={i} className="rounded bg-amber-200 px-0.5 dark:bg-amber-500/40 dark:text-amber-100">
                        {parte}
                    </mark>
                ) : (
                    <span key={i}>{parte}</span>
                ),
            )}
        </>
    );
}
