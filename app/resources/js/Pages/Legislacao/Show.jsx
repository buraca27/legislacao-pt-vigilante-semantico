import DiffView from '@/Components/DiffView';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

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
        if (flash.status === 'historico-sem-novidades') {
            return 'Histórico já estava completo — nenhuma alteração adicional encontrada no repositório de origem.';
        }
        if (flash.status.startsWith('historico-carregado:')) {
            const n = flash.status.split(':')[1];
            return `Histórico completo carregado — ${n} alteração(ões) adicional(is) encontrada(s).`;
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
                        <p className="text-sm text-gray-500">
                            {publicacao.eli_id} · {publicacao.tipo} · publicado
                            em {publicacao.data_publicacao}
                        </p>

                        <div className="mt-4 max-w-none whitespace-pre-wrap text-sm leading-relaxed text-gray-800">
                            {publicacao.texto_completo}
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
