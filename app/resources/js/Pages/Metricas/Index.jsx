import MetricasChart from '@/Components/MetricasChart';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function Index({ metricas }) {
    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Métricas de processamento
                </h2>
            }
        >
            <Head title="Métricas" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    {metricas.length > 0 && (
                        <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <MetricasChart metricas={metricas} />
                        </div>
                    )}

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        {metricas.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500 dark:text-gray-400">
                                Ainda não há métricas registadas — aparecem
                                aqui assim que os jobs de ingestão,
                                embeddings ou notificação correrem pela
                                primeira vez.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 whitespace-nowrap text-sm dark:divide-gray-700">
                                    <thead className="bg-gray-50 dark:bg-gray-700">
                                        <tr>
                                            <th className="px-4 py-2 text-left font-medium text-gray-500 dark:text-gray-300">
                                                Data
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium text-gray-500 dark:text-gray-300">
                                                Publicações processadas
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium text-gray-500 dark:text-gray-300">
                                                Publicações com erro
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium text-gray-500 dark:text-gray-300">
                                                Latência média embedding (ms)
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium text-gray-500 dark:text-gray-300">
                                                Notificações enviadas
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {metricas.map((m) => (
                                            <tr key={m.data}>
                                                <td className="px-4 py-2 text-gray-900 dark:text-gray-100">
                                                    {m.data}
                                                </td>
                                                <td className="px-4 py-2 text-right text-gray-700 dark:text-gray-300">
                                                    {m.publicacoes_processadas}
                                                </td>
                                                <td
                                                    className={`px-4 py-2 text-right ${m.publicacoes_com_erro > 0 ? 'font-medium text-red-600 dark:text-red-400' : 'text-gray-700 dark:text-gray-300'}`}
                                                >
                                                    {m.publicacoes_com_erro}
                                                </td>
                                                <td className="px-4 py-2 text-right text-gray-700 dark:text-gray-300">
                                                    {m.latencia_media_embedding_ms
                                                        ? Math.round(
                                                              m.latencia_media_embedding_ms,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="px-4 py-2 text-right text-gray-700 dark:text-gray-300">
                                                    {m.notificacoes_enviadas}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
