import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import ReactMarkdown from 'react-markdown';

export default function Comparar({ publicacao, opcoes, de, para }) {
    const mudar = (campo, valor) => {
        router.get(
            route('legislacao.comparar', publicacao.id),
            { de: campo === 'de' ? valor : de.id, para: campo === 'para' ? valor : para.id },
            { preserveState: true },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Comparar versões — {publicacao.titulo}
                </h2>
            }
        >
            <Head title={`Comparar — ${publicacao.titulo}`} />

            <div className="py-12">
                <div className="mx-auto max-w-6xl space-y-4 px-4 sm:px-6 lg:px-8">
                    <Link
                        href={route('legislacao.show', publicacao.id)}
                        className="text-sm text-indigo-600 hover:underline dark:text-indigo-400"
                    >
                        ← Voltar à lei
                    </Link>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <select
                            value={de.id}
                            onChange={(e) => mudar('de', e.target.value)}
                            className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                        >
                            {opcoes.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                        <select
                            value={para.id}
                            onChange={(e) => mudar('para', e.target.value)}
                            className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                        >
                            {opcoes.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="overflow-hidden bg-white p-6 shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="prose prose-sm max-w-none text-gray-800 dark:prose-invert dark:text-gray-200">
                                <ReactMarkdown>{de.texto ?? ''}</ReactMarkdown>
                            </div>
                        </div>
                        <div className="overflow-hidden bg-white p-6 shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="prose prose-sm max-w-none text-gray-800 dark:prose-invert dark:text-gray-200">
                                <ReactMarkdown>{para.texto ?? ''}</ReactMarkdown>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
