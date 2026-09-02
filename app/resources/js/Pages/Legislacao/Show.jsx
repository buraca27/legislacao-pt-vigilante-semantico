import DiffView from '@/Components/DiffView';
import FavoritoButton from '@/Components/FavoritoButton';
import TipoBadge from '@/Components/TipoBadge';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ReactMarkdown from 'react-markdown';

export default function Show({ publicacao, historico, temGrafo, leisParecidas }) {
    const { flash, errors } = usePage().props;
    const [aCarregar, setACarregar] = useState(false);

    const carregarHistoricoCompleto = () => {
        setACarregar(true);
        router.post(
            route('legislacao.historico-completo', publicacao.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setACarregar(false),
            },
        );
    };

    const mensagemStatus = () => {
        if (!flash?.status) return null;
        if (flash.status === 'historico-em-processamento') {
            return 'Pedido registado — a reconstruir o histórico completo em segundo plano. Num repositório deste tamanho isto pode demorar vários minutos; atualiza esta página daqui a pouco para ver o resultado.';
        }
        return null;
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex items-center justify-between gap-4">
                    <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                        {publicacao.titulo}
                    </h2>
                    <FavoritoButton
                        publicacaoId={publicacao.id}
                        inicial={publicacao.favorito}
                    />
                </div>
            }
        >
            <Head title={publicacao.titulo} />

            <div className="py-12">
                <div className="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white p-6 shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <TipoBadge tipo={publicacao.tipo} />
                                {publicacao.serie !== 'I' && (
                                    <span className="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                        Série {publicacao.serie}
                                    </span>
                                )}
                                <p className="text-sm text-gray-500 dark:text-gray-400">
                                    {publicacao.eli_id} · publicado em{' '}
                                    {publicacao.data_publicacao}
                                </p>
                            </div>
                            <a
                                href={route('legislacao.pdf', publicacao.id)}
                                className="shrink-0 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                            >
                                Exportar PDF
                            </a>
                        </div>

                        {/* O texto do legalize-pt é Markdown de facto — os
                            "#####" antes de cada artigo são cabeçalhos, não
                            texto literal. Antes disto, apareciam como
                            símbolos crus no ecrã (bug real, reportado pelo
                            utilizador ao ver o texto oficial no telemóvel).
                            "[...]" nos artigos NÃO é um bug — é a própria
                            convenção legislativa portuguesa para "o resto
                            deste número/artigo mantém-se igual", por isso
                            fica tal como está no texto oficial. */}
                        <div className="prose prose-sm mt-4 max-w-none text-gray-800 dark:prose-invert dark:text-gray-200">
                            <ReactMarkdown>
                                {publicacao.texto_completo}
                            </ReactMarkdown>
                        </div>
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <div className="flex items-start justify-between gap-4 border-b border-gray-200 p-6 dark:border-gray-700">
                            <div>
                                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                    Histórico de alterações
                                </h2>
                                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    {historico.length === 0
                                        ? 'Não há alterações registadas para esta lei desde que o sistema começou a acompanhá-la.'
                                        : `${historico.length} alteração(ões) registada(s), da mais antiga para a mais recente.`}
                                </p>
                                {mensagemStatus() && (
                                    <p className="mt-2 text-sm text-green-700 dark:text-green-400">
                                        {mensagemStatus()}
                                    </p>
                                )}
                                {errors?.historico && (
                                    <p className="mt-2 text-sm text-red-700 dark:text-red-400">
                                        {errors.historico}
                                    </p>
                                )}
                            </div>
                            <div className="flex shrink-0 flex-col items-end gap-2">
                                <button
                                    onClick={carregarHistoricoCompleto}
                                    disabled={aCarregar}
                                    className="rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                                    title="Vai ao repositório de origem (legalize-pt) e reconstrói o histórico completo desta lei, incluindo alterações anteriores ao arranque do sistema."
                                >
                                    {aCarregar
                                        ? 'A carregar...'
                                        : 'Carregar histórico completo'}
                                </button>
                                {(historico.length > 0 || temGrafo) && (
                                    <div className="flex flex-wrap justify-end gap-2">
                                        {historico.length > 0 && (
                                            <>
                                                <Link
                                                    href={route('legislacao.comparar', publicacao.id)}
                                                    className="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                                >
                                                    Comparar versões
                                                </Link>
                                                <a
                                                    href={route('legislacao.historico-pdf', publicacao.id)}
                                                    className="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                                >
                                                    Exportar histórico em PDF
                                                </a>
                                            </>
                                        )}
                                        {temGrafo && (
                                            <Link
                                                href={route('legislacao.grafo', publicacao.id)}
                                                className="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                            >
                                                Ver grafo de citações
                                            </Link>
                                        )}
                                    </div>
                                )}
                            </div>
                        </div>

                        {historico.length > 0 && (
                            <div className="divide-y divide-gray-200 dark:divide-gray-700">
                                {historico.map((alteracao) => (
                                    <div key={alteracao.id} className="p-6">
                                        <div className="mb-3 flex items-center justify-between">
                                            <span className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                                Alteração de{' '}
                                                {alteracao.data_alteracao}
                                            </span>
                                            {alteracao.diploma_alterador_eli_id && (
                                                <span
                                                    className="text-xs text-gray-500 dark:text-gray-400"
                                                    title="Atribuição automática (heurística), a partir do texto — pode estar incorreta."
                                                >
                                                    Diploma alterador (provável):{' '}
                                                    {alteracao.diploma_alterador_titulo ??
                                                        alteracao.diploma_alterador_eli_id}
                                                </span>
                                            )}
                                        </div>
                                        <DiffView hunks={alteracao.blocos} />
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {leisParecidas.length > 0 && (
                        <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="border-b border-gray-200 p-6 dark:border-gray-700">
                                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                    Leis parecidas com esta
                                </h2>
                                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    Por proximidade semântica (embedding), não por partilharem palavras no título.
                                </p>
                            </div>
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {leisParecidas.map((lei) => (
                                    <li key={lei.id} className="p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <Link href={route('legislacao.show', lei.id)} className="flex items-center justify-between gap-4">
                                            <span className="font-medium text-indigo-700 dark:text-indigo-400">
                                                {lei.titulo}
                                            </span>
                                            <span className="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-400 dark:ring-emerald-500/30">
                                                {Math.round(lei.score_similaridade * 100)}%
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
