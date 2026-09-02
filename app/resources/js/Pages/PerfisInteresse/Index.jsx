import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, usePage } from '@inertiajs/react';
import CriarPerfilForm from './Partials/CriarPerfilForm';
import PerfilCard from './Partials/PerfilCard';

export default function Index({ perfis }) {
    const { flash } = usePage().props;

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Os meus perfis de interesse
                </h2>
            }
        >
            <Head title="Perfis de interesse" />

            <div className="py-12">
                <div className="mx-auto max-w-3xl space-y-6 sm:px-6 lg:px-8">
                    {flash?.status && (
                        <div className="rounded-md bg-green-50 p-4 text-sm text-green-800 dark:bg-green-950 dark:text-green-300">
                            {
                                {
                                    'perfil-criado': 'Perfil criado com sucesso.',
                                    'perfil-atualizado': 'Perfil atualizado.',
                                    'perfil-apagado': 'Perfil apagado.',
                                }[flash.status]
                            }
                        </div>
                    )}

                    <div className="overflow-hidden bg-white p-6 shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <CriarPerfilForm />
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <div className="border-b border-gray-200 p-6 dark:border-gray-700">
                            <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                Perfis existentes
                            </h2>
                        </div>

                        {perfis.length === 0 ? (
                            <p className="p-6 text-sm text-gray-500 dark:text-gray-400">
                                Ainda não criaste nenhum perfil de interesse.
                                Usa o formulário acima para começar a receber
                                alertas relevantes.
                            </p>
                        ) : (
                            perfis.map((perfil) => (
                                <PerfilCard key={perfil.id} perfil={perfil} />
                            ))
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
