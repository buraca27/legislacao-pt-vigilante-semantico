import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Index({ publicacoes, termo }) {
    const [pesquisa, setPesquisa] = useState(termo ?? '');

    const pesquisar = (e) => {
        e.preventDefault();
        router.get(route('legislacao.index'), { q: pesquisa }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Legislação
                </h2>
            }
        >
            <Head title="Legislação" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    <form onSubmit={pesquisar} className="flex gap-2">
                        <input
                            type="text"
                            value={pesquisa}
                            onChange={(e) => setPesquisa(e.target.value)}
                            placeholder="Pesquisar por título ou identificador (ex.: DRE-DL-7-2009)"
                            className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        />
                        <button
                            type="submit"
                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                        >
                            Pesquisar
                        </button>
                    </form>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        {publicacoes.data.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500">
                                Nenhuma publicação encontrada.
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-200">
                                {publicacoes.data.map((p) => (
                                    <li key={p.id} className="p-4 hover:bg-gray-50">
                                        <Link
                                            href={route('legislacao.show', p.id)}
                                            className="block"
                                        >
                                            <div className="flex items-center justify-between">
                                                <span className="font-medium text-indigo-700">
                                                    {p.titulo}
                                                </span>
                                                <span className="text-xs text-gray-500">
                                                    {p.data_publicacao}
                                                </span>
                                            </div>
                                            <span className="text-xs text-gray-500">
                                                {p.eli_id} · {p.tipo}
                                            </span>
                                        </Link>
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
                                            : 'bg-white text-gray-600 hover:bg-gray-100'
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
