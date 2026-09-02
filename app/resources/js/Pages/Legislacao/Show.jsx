import DiffView from '@/Components/DiffView';
import TipoBadge from '@/Components/TipoBadge';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ReactMarkdown from 'react-markdown';

export default function Show({ publicacao, historico }) {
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
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    {publicacao.titulo}
                </h2>
            }
        >
            <Head title={publicacao.titulo} />

            <div className="py-12">
                <div className="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                        <div className="flex flex-wrap items-center gap-2">
                            <TipoBadge tipo={publicacao.tipo} />
                            <p className="text-sm text-gray-500">
                                {publicacao.eli_id} · publicado em{' '}
                                {publicacao.data_publicacao}
                            </p>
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
                        <div className="prose prose-sm mt-4 max-w-none text-gray-800">
                            <ReactMarkdown>
                                {publicacao.texto_completo}
                            </ReactMarkdown>
                        </div>
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="flex items-start justify-between gap-4 border-b border-gray-200 p-6">
                            <div>
                                <h2 className="text-lg font-medium text-gray-900">
                                    Histórico de alterações
                                </h2>
                                <p className="mt-1 text-sm text-gray-600">
                                    {historico.length === 0
                                        ? 'Não há alterações registadas para esta lei desde que o sistema começou a acompanhá-la.'
                                        : `${historico.length} alteração(ões) registada(s), da mais antiga para a mais recente.`}
                                </p>
                                {mensagemStatus() && (
                                    <p className="mt-2 text-sm text-green-700">
                                        {mensagemStatus()}
                                    </p>
                                )}
                                {errors?.historico && (
                                    <p className="mt-2 text-sm text-red-700">
                                        {errors.historico}
                                    </p>
                                )}
                            </div>
                            <button
                                onClick={carregarHistoricoCompleto}
                                disabled={aCarregar}
                                className="shrink-0 rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                                title="Vai ao repositório de origem (legalize-pt) e reconstrói o histórico completo desta lei, incluindo alterações anteriores ao arranque do sistema."
                            >
                                {aCarregar
                                    ? 'A carregar...'
                                    : 'Carregar histórico completo'}
                            </button>
                        </div>

                        {historico.length > 0 && (
                            <div className="divide-y divide-gray-200">
                                {historico.map((alteracao) => (
                                    <div key={alteracao.id} className="p-6">
                                        <div className="mb-3 flex items-center justify-between">
                                            <span className="text-sm font-medium text-gray-900">
                                                Alteração de{' '}
                                                {alteracao.data_alteracao}
                                            </span>
                                            {alteracao.diploma_alterador_eli_id && (
                                                <span className="text-xs text-gray-500">
                                                    Diploma alterador:{' '}
                                                    {
                                                        alteracao.diploma_alterador_eli_id
                                                    }
                                                </span>
                                            )}
                                        </div>
                                        <DiffView hunks={alteracao.blocos} />
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
