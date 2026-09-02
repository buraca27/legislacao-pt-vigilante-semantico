import FavoritoButton from '@/Components/FavoritoButton';
import TipoBadge from '@/Components/TipoBadge';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

export default function Index({ favoritos }) {
    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Favoritos
                </h2>
            }
        >
            <Head title="Favoritos" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        {favoritos.data.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 p-10 text-center">
                                <svg
                                    className="h-10 w-10 text-gray-300 dark:text-gray-600"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.5"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.562.562 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"
                                    />
                                </svg>
                                <p className="text-sm text-gray-500 dark:text-gray-400">
                                    Ainda não marcaste nenhuma lei como
                                    favorita — a estrela em cada publicação
                                    adiciona-a aqui.
                                </p>
                                <Link
                                    href={route('legislacao.index')}
                                    className="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                >
                                    Ver legislação
                                </Link>
                            </div>
                        ) : (
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {favoritos.data.map((p) => (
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
                                                    {p.titulo}
                                                </span>
                                                <span className="shrink-0 text-xs text-gray-500 dark:text-gray-400">
                                                    {p.data_publicacao}
                                                </span>
                                            </div>
                                            <div className="mt-1.5 flex items-center gap-2">
                                                <TipoBadge tipo={p.tipo} />
                                                <span className="text-xs text-gray-500 dark:text-gray-400">
                                                    {p.eli_id}
                                                </span>
                                            </div>
                                        </Link>
                                        <FavoritoButton
                                            publicacaoId={p.id}
                                            inicial={true}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {favoritos.links && (
                        <div className="flex flex-wrap gap-2">
                            {favoritos.links.map((link, i) => (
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
