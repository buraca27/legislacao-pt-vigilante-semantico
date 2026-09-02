import NotificacoesPorDiaChart from '@/Components/NotificacoesPorDiaChart';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

export default function Dashboard({ perfis, notificacoes, notificacoesPorDia }) {
    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    As minhas leis seguidas
                </h2>
            }
        >
            <Head title="Dashboard" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    {notificacoesPorDia?.some((d) => d.total > 0) && (
                        <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="border-b border-gray-200 p-6 pb-2 dark:border-gray-700">
                                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                    Notificações por dia (últimos 14 dias)
                                </h2>
                            </div>
                            <NotificacoesPorDiaChart dados={notificacoesPorDia} />
                        </div>
                    )}

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <div className="flex items-center justify-between border-b border-gray-200 p-6 dark:border-gray-700">
                            <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                Os meus perfis
                            </h2>
                            <Link
                                href={route('perfis-interesse.index')}
                                className="text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                            >
                                Gerir perfis →
                            </Link>
                        </div>

                        {perfis.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 p-10 text-center">
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.5"
                                    className="h-10 w-10 text-gray-300 dark:text-gray-600"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M12 4.5v15m7.5-7.5h-15"
                                    />
                                </svg>
                                <p className="text-sm text-gray-500 dark:text-gray-400">
                                    Ainda não tens nenhum perfil de
                                    interesse.{' '}
                                    <Link
                                        href={route(
                                            'perfis-interesse.index',
                                        )}
                                        className="text-indigo-600 underline dark:text-indigo-400"
                                    >
                                        Cria o primeiro
                                    </Link>{' '}
                                    para começares a receber alertas.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {perfis.map((perfil) => (
                                    <li
                                        key={perfil.id}
                                        className="flex items-center justify-between p-4"
                                    >
                                        <span className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                            {perfil.nome_perfil}
                                        </span>
                                        <span className="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                            {perfil.notificacoes_count}{' '}
                                            {perfil.notificacoes_count === 1
                                                ? 'notificação'
                                                : 'notificações'}
                                            <span
                                                className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-medium ring-1 ring-inset ${
                                                    perfil.ativo
                                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-400 dark:ring-emerald-500/30'
                                                        : 'bg-gray-50 text-gray-600 ring-gray-500/20 dark:bg-gray-700 dark:text-gray-300 dark:ring-gray-500/30'
                                                }`}
                                            >
                                                <span
                                                    className={`h-1.5 w-1.5 rounded-full ${perfil.ativo ? 'bg-emerald-500' : 'bg-gray-400'}`}
                                                />
                                                {perfil.ativo
                                                    ? 'ativo'
                                                    : 'inativo'}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <div className="border-b border-gray-200 p-6 dark:border-gray-700">
                            <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                Notificações recentes
                            </h2>
                        </div>

                        {notificacoes.data.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 p-10 text-center">
                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.5"
                                    className="h-10 w-10 text-gray-300 dark:text-gray-600"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"
                                    />
                                </svg>
                                <p className="text-sm text-gray-500 dark:text-gray-400">
                                    Ainda não recebeste nenhuma notificação.
                                    Assim que uma publicação relevante para
                                    um dos teus perfis for identificada,
                                    aparece aqui.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {notificacoes.data.map((n) => (
                                    <li key={n.id} className="p-4">
                                        <div className="flex items-start justify-between gap-4">
                                            <div className="min-w-0">
                                                <Link
                                                    href={route(
                                                        'legislacao.show',
                                                        n.publicacao_id,
                                                    )}
                                                    className="font-medium text-indigo-700 hover:underline dark:text-indigo-400"
                                                >
                                                    {n.publicacao_titulo}
                                                </Link>
                                                <p className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                                    <span>
                                                        Perfil:{' '}
                                                        {n.perfil_nome}
                                                    </span>
                                                    <span
                                                        className={`inline-flex items-center rounded-full px-1.5 py-0.5 font-medium ring-1 ring-inset ${
                                                            n.score_similaridade >=
                                                            0.85
                                                                ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-400 dark:ring-emerald-500/30'
                                                                : 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-950 dark:text-amber-400 dark:ring-amber-500/30'
                                                        }`}
                                                    >
                                                        Similaridade{' '}
                                                        {Math.round(
                                                            n.score_similaridade *
                                                                100,
                                                        )}
                                                        %
                                                    </span>
                                                </p>
                                                {n.explicacao_gerada && (
                                                    <p className="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                                        {n.explicacao_gerada}
                                                    </p>
                                                )}
                                            </div>
                                            <span className="shrink-0 text-xs text-gray-400">
                                                {new Date(
                                                    n.enviado_em,
                                                ).toLocaleDateString('pt-PT')}
                                            </span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {notificacoes.links && notificacoes.data.length > 0 && (
                            <div className="flex flex-wrap gap-2 border-t border-gray-200 p-4 dark:border-gray-700">
                                {notificacoes.links.map((link, i) => (
                                    <Link
                                        key={i}
                                        href={link.url ?? '#'}
                                        preserveScroll
                                        className={`rounded px-3 py-1 text-sm ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-white text-gray-600 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'
                                        } ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
