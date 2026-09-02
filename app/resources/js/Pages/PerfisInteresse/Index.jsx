import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, usePage } from '@inertiajs/react';
import CriarPerfilForm from './Partials/CriarPerfilForm';
import PerfilCard from './Partials/PerfilCard';

const MENSAGENS_STATUS = {
    'perfil-criado': 'Perfil criado com sucesso.',
    'perfil-atualizado': 'Perfil atualizado.',
    'perfil-apagado': 'Perfil apagado.',
    'perfil-partilhado': 'Perfil partilhado com sucesso.',
    'perfil-despartilhado': 'Acesso removido.',
};

export default function Index({ perfis, perfisPartilhadosComigo }) {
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
                    {flash?.status && MENSAGENS_STATUS[flash.status] && (
                        <div className="rounded-md bg-green-50 p-4 text-sm text-green-800 dark:bg-green-950 dark:text-green-300">
                            {MENSAGENS_STATUS[flash.status]}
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

                    {perfisPartilhadosComigo?.length > 0 && (
                        <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="border-b border-gray-200 p-6 dark:border-gray-700">
                                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                                    Partilhados comigo
                                </h2>
                                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    Perfis de outras pessoas a que tens acesso — recebes as mesmas notificações, mas só o dono os pode editar.
                                </p>
                            </div>
                            <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                                {perfisPartilhadosComigo.map((perfil) => (
                                    <li key={perfil.id} className="p-4">
                                        <div className="flex items-center gap-2">
                                            <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                                {perfil.nome_perfil}
                                            </h3>
                                            <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                                de {perfil.dono_nome}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                            {perfil.descricao_texto}
                                        </p>
                                        <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                            {perfil.notificacoes_count}{' '}
                                            {perfil.notificacoes_count === 1
                                                ? 'notificação recebida'
                                                : 'notificações recebidas'}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
