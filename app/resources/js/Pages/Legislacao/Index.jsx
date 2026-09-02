import FavoritoButton from '@/Components/FavoritoButton';
import Realce from '@/Components/Realce';
import TipoBadge from '@/Components/TipoBadge';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

const NOMES_TIPO = {
    decreto: 'Decreto',
    'decreto-legislativo-regional': 'Decreto Legislativo Regional',
    'decreto-lei': 'Decreto-Lei',
    'decreto-regulamentar': 'Decreto Regulamentar',
    'decreto-regulamentar-regional': 'Decreto Regulamentar Regional',
    lei: 'Lei',
    'lei-constitucional': 'Lei Constitucional',
    'lei-organica': 'Lei Orgânica',
    portaria: 'Portaria',
    resolucao: 'Resolução',
};

export default function Index({
    publicacoes,
    termo,
    tipo,
    dataInicio,
    dataFim,
    tipos,
}) {
    const [pesquisa, setPesquisa] = useState(termo ?? '');
    const [tipoEscolhido, setTipoEscolhido] = useState(tipo ?? '');
    const [inicio, setInicio] = useState(dataInicio ?? '');
    const [fim, setFim] = useState(dataFim ?? '');

    const filtrosAtivos =
        pesquisa !== '' || tipoEscolhido !== '' || inicio !== '' || fim !== '';

    const aplicarFiltros = (e) => {
        e.preventDefault();
        router.get(
            route('legislacao.index'),
            {
                q: pesquisa,
                tipo: tipoEscolhido,
                data_inicio: inicio,
                data_fim: fim,
            },
            { preserveState: true },
        );
    };

    const limparFiltros = () => {
        setPesquisa('');
        setTipoEscolhido('');
        setInicio('');
        setFim('');
        router.get(route('legislacao.index'));
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Legislação
                </h2>
            }
        >
            <Head title="Legislação" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    <form
                        onSubmit={aplicarFiltros}
                        className="space-y-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800 sm:rounded-lg"
                    >
                        <input
                            type="text"
                            value={pesquisa}
                            onChange={(e) => setPesquisa(e.target.value)}
                            placeholder="Pesquisar por título ou identificador (ex.: DRE-DL-7-2009) — tolerante a pequenos erros de escrita"
                            className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                        />

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <select
                                value={tipoEscolhido}
                                onChange={(e) =>
                                    setTipoEscolhido(e.target.value)
                                }
                                className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                            >
                                <option value="">Todos os tipos</option>
                                {tipos.map((t) => (
                                    <option key={t} value={t}>
                                        {NOMES_TIPO[t] ?? t}
                                    </option>
                                ))}
                            </select>

                            <div>
                                <label className="mb-1 block text-xs text-gray-500 dark:text-gray-400">
                                    Publicado desde
                                </label>
                                <input
                                    type="date"
                                    value={inicio}
                                    onChange={(e) =>
                                        setInicio(e.target.value)
                                    }
                                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                                />
                            </div>

                            <div>
                                <label className="mb-1 block text-xs text-gray-500 dark:text-gray-400">
                                    Até
                                </label>
                                <input
                                    type="date"
                                    value={fim}
                                    onChange={(e) => setFim(e.target.value)}
                                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                                />
                            </div>
                        </div>

                        <div className="flex gap-2">
                            <button
                                type="submit"
                                className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                            >
                                Pesquisar
                            </button>
                            {filtrosAtivos && (
                                <button
                                    type="button"
                                    onClick={limparFiltros}
                                    className="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                                >
                                    Limpar filtros
                                </button>
                            )}
                        </div>
                    </form>

                    {publicacoes.data.length > 0 && (
                        <div className="flex justify-end">
                            <a
                                href={route('legislacao.exportar-tema-pdf', {
                                    q: termo,
                                    tipo,
                                    data_inicio: dataInicio,
                                    data_fim: dataFim,
                                })}
                                className="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                            >
                                Exportar estes resultados em PDF
                            </a>
                        </div>
                    )}

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        {publicacoes.data.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500 dark:text-gray-400">
                                Nenhuma publicação encontrada com estes
                                filtros.
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {publicacoes.data.map((p) => (
                                    <li
                                        key={p.id}
                                        className="flex items-center gap-2 p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50"
                                    >
                                        <Link
                                            href={route('legislacao.show', p.id)}
                                            className="block flex-1"
                                        >
                                            <div className="flex items-center justify-between gap-4">
                                                <span className="font-medium text-indigo-700 dark:text-indigo-400">
                                                    <Realce texto={p.titulo} termo={termo} />
                                                </span>
                                                <span className="shrink-0 text-xs text-gray-500 dark:text-gray-400">
                                                    {p.data_publicacao}
                                                </span>
                                            </div>
                                            <div className="mt-1.5 flex items-center gap-2">
                                                <TipoBadge tipo={p.tipo} />
                                                {p.serie !== 'I' && (
                                                    <span className="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                                        Série {p.serie}
                                                    </span>
                                                )}
                                                <span className="text-xs text-gray-500 dark:text-gray-400">
                                                    {p.eli_id}
                                                </span>
                                            </div>
                                        </Link>
                                        <FavoritoButton
                                            publicacaoId={p.id}
                                            inicial={p.favorito}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {publicacoes.links && (
                        <div className="flex flex-wrap gap-2">
                            {publicacoes.links.map((link, i) => (
                                <Link
                                    key={i}
                                    href={link.url ?? '#'}
                                    className={`rounded px-3 py-1 text-sm ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : 'bg-white text-gray-600 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                                    } ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                    preserveScroll
                                />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
