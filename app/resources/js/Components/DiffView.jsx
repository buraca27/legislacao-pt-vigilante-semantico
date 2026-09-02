/**
 * Renderiza a estrutura de diff produzida pelo DiffService (Laravel) — que
 * por sua vez usa jfcherng/php-diff, renderer "JsonText". Cada `hunk` é uma
 * lista de blocos com tag eq/ins/del/rep; aqui só cuidamos da apresentação
 * (estilo GitHub, com Tailwind), o cálculo do diff em si vem do backend.
 */
export default function DiffView({ hunks }) {
    if (!hunks || hunks.length === 0) {
        return (
            <p className="text-sm text-gray-500 dark:text-gray-400">
                Sem alterações de texto detetadas nesta versão.
            </p>
        );
    }

    return (
        <div className="overflow-hidden rounded-md border border-gray-200 font-mono text-sm dark:border-gray-700">
            {hunks.map((blocos, hunkIndex) => (
                <table
                    key={hunkIndex}
                    className="w-full border-collapse"
                >
                    <tbody>
                        {renderBlocos(blocos)}
                    </tbody>
                </table>
            ))}
        </div>
    );
}

function renderBlocos(blocos) {
    const linhas = [];

    blocos.forEach((bloco, blocoIndex) => {
        if (bloco.tag === 'eq') {
            bloco.old.lines.forEach((texto, i) => {
                linhas.push(
                    <Linha
                        key={`${blocoIndex}-eq-${i}`}
                        tipo="eq"
                        numeroAntigo={bloco.old.offset + i + 1}
                        numeroNovo={bloco.new.offset + i + 1}
                        texto={texto}
                    />,
                );
            });
        } else {
            // 'rep' = as linhas antigas são removidas e as novas inseridas;
            // 'del'/'ins' têm naturalmente um dos dois lados vazio.
            bloco.old.lines.forEach((texto, i) => {
                linhas.push(
                    <Linha
                        key={`${blocoIndex}-del-${i}`}
                        tipo="del"
                        numeroAntigo={bloco.old.offset + i + 1}
                        numeroNovo={null}
                        texto={texto}
                    />,
                );
            });
            bloco.new.lines.forEach((texto, i) => {
                linhas.push(
                    <Linha
                        key={`${blocoIndex}-ins-${i}`}
                        tipo="ins"
                        numeroAntigo={null}
                        numeroNovo={bloco.new.offset + i + 1}
                        texto={texto}
                    />,
                );
            });
        }
    });

    return linhas;
}

function Linha({ tipo, numeroAntigo, numeroNovo, texto }) {
    const estilos = {
        eq: 'bg-white text-gray-700 dark:bg-gray-800 dark:text-gray-300',
        ins: 'bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-300',
        del: 'bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-300',
    };

    const prefixo = { eq: ' ', ins: '+', del: '-' }[tipo];

    return (
        <tr className={estilos[tipo]}>
            <td className="w-12 select-none border-r border-gray-100 px-2 text-right text-xs text-gray-400 dark:border-gray-700">
                {numeroAntigo ?? ''}
            </td>
            <td className="w-12 select-none border-r border-gray-100 px-2 text-right text-xs text-gray-400 dark:border-gray-700">
                {numeroNovo ?? ''}
            </td>
            <td className="whitespace-pre-wrap px-3 py-0.5">
                <span className="select-none text-gray-400">{prefixo}</span>{' '}
                {texto}
            </td>
        </tr>
    );
}
