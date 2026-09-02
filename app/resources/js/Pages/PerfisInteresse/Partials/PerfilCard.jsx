import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function PerfilCard({ perfil }) {
    const [aEditar, setAEditar] = useState(false);
    const [confirmarRemocao, setConfirmarRemocao] = useState(false);
    const [aPartilhar, setAPartilhar] = useState(false);
    const {
        data: dadosPartilha,
        setData: setDadosPartilha,
        post: postPartilha,
        errors: errosPartilha,
        processing: aProcessarPartilha,
        reset: resetPartilha,
    } = useForm({ email: '' });

    const partilhar = (e) => {
        e.preventDefault();
        postPartilha(route('perfis-interesse.partilhar', perfil.id), {
            preserveScroll: true,
            onSuccess: () => resetPartilha(),
        });
    };

    const despartilhar = (utilizadorId) => {
        router.delete(route('perfis-interesse.despartilhar', [perfil.id, utilizadorId]), {
            preserveScroll: true,
        });
    };

    const { data, setData, put, delete: destroy, errors, processing, reset } =
        useForm({
            nome_perfil: perfil.nome_perfil,
            descricao_texto: perfil.descricao_texto,
            threshold_similaridade: perfil.threshold_similaridade,
            ativo: perfil.ativo,
        });

    const guardar = (e) => {
        e.preventDefault();
        put(route('perfis-interesse.update', perfil.id), {
            onSuccess: () => setAEditar(false),
            preserveScroll: true,
        });
    };

    const alternarAtivo = () => {
        const novoEstadoAtivo = !data.ativo;

        router.put(
            route('perfis-interesse.update', perfil.id),
            {
                nome_perfil: data.nome_perfil,
                descricao_texto: data.descricao_texto,
                threshold_similaridade: data.threshold_similaridade,
                ativo: novoEstadoAtivo,
            },
            { preserveScroll: true },
        );
        setData('ativo', novoEstadoAtivo);
    };

    const apagar = () => {
        destroy(route('perfis-interesse.destroy', perfil.id), {
            preserveScroll: true,
        });
    };

    return (
        <div className="border-b border-gray-200 p-6 last:border-b-0 dark:border-gray-700">
            {!aEditar ? (
                <div className="flex items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2">
                            <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                {perfil.nome_perfil}
                            </h3>
                            <span
                                className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${
                                    perfil.ativo
                                        ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300'
                                        : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                                }`}
                            >
                                {perfil.ativo ? 'Ativo' : 'Inativo'}
                            </span>
                        </div>
                        <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            {perfil.descricao_texto}
                        </p>
                        <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Threshold: {perfil.threshold_similaridade} ·{' '}
                            {perfil.notificacoes_count}{' '}
                            {perfil.notificacoes_count === 1
                                ? 'notificação recebida'
                                : 'notificações recebidas'}
                            {perfil.partilhado_com?.length > 0 && (
                                <>
                                    {' '}
                                    · partilhado com {perfil.partilhado_com.length}{' '}
                                    {perfil.partilhado_com.length === 1 ? 'pessoa' : 'pessoas'}
                                </>
                            )}
                        </p>
                    </div>

                    <div className="flex shrink-0 flex-col gap-2">
                        <SecondaryButton onClick={() => setAEditar(true)}>
                            Editar
                        </SecondaryButton>
                        <SecondaryButton onClick={() => setAPartilhar(true)}>
                            Partilhar
                        </SecondaryButton>
                        <SecondaryButton onClick={alternarAtivo}>
                            {perfil.ativo ? 'Desativar' : 'Ativar'}
                        </SecondaryButton>
                        <DangerButton onClick={() => setConfirmarRemocao(true)}>
                            Apagar
                        </DangerButton>
                    </div>
                </div>
            ) : (
                <form onSubmit={guardar} className="space-y-4">
                    <div>
                        <InputLabel htmlFor={`nome_${perfil.id}`} value="Nome do perfil" />
                        <TextInput
                            id={`nome_${perfil.id}`}
                            className="mt-1 block w-full"
                            value={data.nome_perfil}
                            onChange={(e) => setData('nome_perfil', e.target.value)}
                            required
                        />
                        <InputError className="mt-2" message={errors.nome_perfil} />
                    </div>

                    <div>
                        <InputLabel htmlFor={`descricao_${perfil.id}`} value="Descrição" />
                        <textarea
                            id={`descricao_${perfil.id}`}
                            className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                            rows={4}
                            value={data.descricao_texto}
                            onChange={(e) => setData('descricao_texto', e.target.value)}
                            required
                        />
                        <InputError className="mt-2" message={errors.descricao_texto} />
                    </div>

                    <div>
                        <InputLabel
                            htmlFor={`threshold_${perfil.id}`}
                            value={`Threshold: ${data.threshold_similaridade}`}
                        />
                        <input
                            id={`threshold_${perfil.id}`}
                            type="range"
                            min="0.5"
                            max="0.95"
                            step="0.01"
                            className="mt-1 block w-full"
                            value={data.threshold_similaridade}
                            onChange={(e) =>
                                setData(
                                    'threshold_similaridade',
                                    parseFloat(e.target.value),
                                )
                            }
                        />
                    </div>

                    <div className="flex gap-3">
                        <PrimaryButton disabled={processing}>
                            {processing ? 'A guardar...' : 'Guardar'}
                        </PrimaryButton>
                        <SecondaryButton
                            type="button"
                            onClick={() => {
                                reset();
                                setAEditar(false);
                            }}
                        >
                            Cancelar
                        </SecondaryButton>
                    </div>
                </form>
            )}

            <Modal show={confirmarRemocao} onClose={() => setConfirmarRemocao(false)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                        Apagar o perfil "{perfil.nome_perfil}"?
                    </h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Esta ação não pode ser desfeita. O histórico de
                        notificações já enviadas para este perfil também é
                        apagado.
                    </p>
                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setConfirmarRemocao(false)}>
                            Cancelar
                        </SecondaryButton>
                        <DangerButton onClick={apagar}>Apagar definitivamente</DangerButton>
                    </div>
                </div>
            </Modal>

            <Modal show={aPartilhar} onClose={() => setAPartilhar(false)}>
                <div className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                        Partilhar "{perfil.nome_perfil}"
                    </h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Quem tiver o email abaixo com uma conta nesta plataforma passa a ver este perfil e a receber as mesmas notificações, mas não o pode editar, apagar nem partilhar.
                    </p>

                    {perfil.partilhado_com?.length > 0 && (
                        <ul className="mt-4 space-y-2">
                            {perfil.partilhado_com.map((u) => (
                                <li key={u.id} className="flex items-center justify-between text-sm">
                                    <span className="text-gray-700 dark:text-gray-300">
                                        {u.name} ({u.email})
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => despartilhar(u.id)}
                                        className="text-xs text-red-600 hover:underline dark:text-red-400"
                                    >
                                        Remover acesso
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={partilhar} className="mt-4 flex gap-2">
                        <TextInput
                            type="email"
                            value={dadosPartilha.email}
                            onChange={(e) => setDadosPartilha('email', e.target.value)}
                            placeholder="email@exemplo.pt"
                            className="block w-full"
                            required
                        />
                        <PrimaryButton disabled={aProcessarPartilha}>Adicionar</PrimaryButton>
                    </form>
                    <InputError className="mt-2" message={errosPartilha.email} />

                    <div className="mt-6 flex justify-end">
                        <SecondaryButton onClick={() => setAPartilhar(false)}>Fechar</SecondaryButton>
                    </div>
                </div>
            </Modal>
        </div>
    );
}
