import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

export default function Dashboard({ perfis, notificacoes }) {
    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    As minhas leis seguidas
                </h2>
            }
        >
            <Head title="Dashboard" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="flex items-center justify-between border-b border-gray-200 p-6">
                            <h2 className="text-lg font-medium text-gray-900">
                                Os meus perfis
                            </h2>
                            <Link
                                href={route('perfis-interesse.index')}
                                className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                            >
                                Gerir perfis →
                            </Link>
                        </div>

                        {perfis.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500">
                                Ainda não tens nenhum perfil de interesse.{' '}
                                <Link
                                    href={route('perfis-interesse.index')}
                                    className="text-indigo-600 underline"
                                >
                                    Cria o primeiro
                                </Link>{' '}
                                para começares a receber alertas.
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-200">
                                {perfis.map((perfil) => (
                                    <li
                                        key={perfil.id}
                                        className="flex items-center justify-between p-4"
                                    >
                                        <span className="text-sm font-medium text-gray-900">
                                            {perfil.nome_perfil}
                                        </span>
                                        <span className="text-xs text-gray-500">
                                            {perfil.notificacoes_count}{' '}
                                            {perfil.notificacoes_count === 1
                                                ? 'notificação'
                                                : 'notificações'}{' '}
                                            ·{' '}
                                            {perfil.ativo ? 'ativo' : 'inativo'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="border-b border-gray-200 p-6">
                            <h2 className="text-lg font-medium text-gray-900">
                                Notificações recentes
                            </h2>
                        </div>

                        {notificacoes.data.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500">
                                Ainda não recebeste nenhuma notificação. Assim
                                que uma publicação relevante para um dos teus
                                perfis for identificada, aparece aqui.
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-200">
                                {notificacoes.data.map((n) => (
                                    <li key={n.id} className="p-4">
                                        <div className="flex items-start justify-between gap-4">
                                            <div className="min-w-0">
                                                <Link
                                                    href={route(
                                                        'legislacao.show',
                                                        n.publicacao_id,
                                                    )}
                                                    className="font-medium text-indigo-700 hover:underline"
                                                >
                                                    {n.publicacao_titulo}
                                                </Link>
                                                <p className="mt-1 text-xs text-gray-500">
                                                    Perfil: {n.perfil_nome} ·
                                                    Similaridade{' '}
                                                    {Math.round(
                                                        n.score_similaridade *
                                                            100,
                                                    )}
                                                    %
                                                </p>
                                                {n.explicacao_gerada && (
                                                    <p className="mt-2 text-sm text-gray-700">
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
                            <div className="flex flex-wrap gap-2 border-t border-gray-200 p-4">
                                {notificacoes.links.map((link, i) => (
                                    <Link
                                        key={i}
                                        href={link.url ?? '#'}
                                        preserveScroll
                                        className={`rounded px-3 py-1 text-sm ${
                                            link.active
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-white text-gray-600 hover:bg-gray-100'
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
