import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

const NOMES_ACAO = {
    'admin.promovido': 'Utilizador promovido a admin',
    'admin.revogado': 'Estatuto de admin revogado',
    'backup.criado': 'Backup da base de dados criado',
};

export default function Auditoria({ logs }) {
    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Log de auditoria
                </h2>
            }
        >
            <Head title="Auditoria" />

            <div className="py-12">
                <div className="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        {logs.data.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500 dark:text-gray-400">
                                Ainda não há nenhuma ação administrativa registada.
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {logs.data.map((log) => (
                                    <li key={log.id} className="p-4">
                                        <div className="flex items-start justify-between gap-4">
                                            <div>
                                                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                                    {NOMES_ACAO[log.acao] ?? log.acao}
                                                </p>
                                                <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                    {log.utilizador}
                                                </p>
                                                {log.detalhes && (
                                                    <pre className="mt-1.5 whitespace-pre-wrap text-xs text-gray-400 dark:text-gray-500">
                                                        {JSON.stringify(log.detalhes)}
                                                    </pre>
                                                )}
                                            </div>
                                            <span className="shrink-0 text-xs text-gray-400 dark:text-gray-500">
                                                {new Date(log.created_at).toLocaleString('pt-PT')}
                                            </span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {logs.links && logs.data.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {logs.links.map((link, i) => (
                                <Link
                                    key={i}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={`rounded px-3 py-1 text-sm ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : 'bg-white text-gray-600 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                                    } ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
