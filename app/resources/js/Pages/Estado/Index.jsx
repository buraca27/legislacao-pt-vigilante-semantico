import ApplicationLogo from '@/Components/ApplicationLogo';
import { Head, Link } from '@inertiajs/react';

function Estatistica({ etiqueta, valor }) {
    return (
        <div className="rounded-lg bg-gray-50 p-4 text-center dark:bg-gray-700">
            <p className="text-2xl font-semibold text-gray-900 dark:text-gray-100">{valor}</p>
            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{etiqueta}</p>
        </div>
    );
}

export default function Index({
    totalPublicacoes,
    totalComEmbedding,
    totalChunks,
    totalUtilizadores,
    ultimaSincronizacao,
    embeddingsServiceOk,
}) {
    const formatador = new Intl.NumberFormat('pt-PT');

    return (
        <div className="min-h-screen bg-gray-100 dark:bg-gray-900">
            <Head title="Estado do sistema" />

            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="mb-6 flex items-center gap-3">
                    <ApplicationLogo className="h-10 w-10 fill-current text-gray-700 dark:text-gray-300" />
                    <h1 className="text-xl font-semibold text-gray-900 dark:text-gray-100">
                        Legislação PT — Estado do sistema
                    </h1>
                </div>

                <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                    <div className="flex items-center justify-between border-b border-gray-200 p-6 dark:border-gray-700">
                        <span className="text-sm font-medium text-gray-900 dark:text-gray-100">
                            Microserviço de embeddings
                        </span>
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                                embeddingsServiceOk
                                    ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-400 dark:ring-emerald-500/30'
                                    : 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-950 dark:text-red-400 dark:ring-red-500/30'
                            }`}
                        >
                            <span className={`h-1.5 w-1.5 rounded-full ${embeddingsServiceOk ? 'bg-emerald-500' : 'bg-red-500'}`} />
                            {embeddingsServiceOk ? 'operacional' : 'indisponível'}
                        </span>
                    </div>

                    <div className="grid grid-cols-2 gap-3 p-6 sm:grid-cols-4">
                        <Estatistica etiqueta="Publicações" valor={formatador.format(totalPublicacoes)} />
                        <Estatistica etiqueta="Com embedding" valor={formatador.format(totalComEmbedding)} />
                        <Estatistica etiqueta="Chunks" valor={formatador.format(totalChunks)} />
                        <Estatistica etiqueta="Utilizadores" valor={formatador.format(totalUtilizadores)} />
                    </div>

                    <div className="border-t border-gray-200 p-6 dark:border-gray-700">
                        <p className="text-sm text-gray-600 dark:text-gray-400">
                            Última sincronização registada:{' '}
                            <span className="font-medium text-gray-900 dark:text-gray-100">
                                {ultimaSincronizacao
                                    ? new Date(ultimaSincronizacao).toLocaleString('pt-PT')
                                    : 'ainda nenhuma'}
                            </span>
                        </p>
                    </div>
                </div>

                <p className="mt-6 text-center text-xs text-gray-400 dark:text-gray-500">
                    <Link href="/login" className="hover:underline">
                        Entrar
                    </Link>
                </p>
            </div>
        </div>
    );
}
