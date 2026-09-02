import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';

export default function CriarPerfilForm({ className = '' }) {
    const { data, setData, post, errors, processing, reset } = useForm({
        nome_perfil: '',
        descricao_texto: '',
        threshold_similaridade: 0.75,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('perfis-interesse.store'), {
            onSuccess: () => reset(),
        });
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                    Criar novo perfil de interesse
                </h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Descreve, em texto livre, a área que te interessa
                    acompanhar. É este texto que é comparado semanticamente
                    com cada publicação nova do Diário da República — quanto
                    mais específico, melhor a relevância dos alertas.
                </p>
            </header>

            <form onSubmit={submit} className="mt-6 space-y-6">
                <div>
                    <InputLabel htmlFor="nome_perfil" value="Nome do perfil" />
                    <TextInput
                        id="nome_perfil"
                        className="mt-1 block w-full"
                        value={data.nome_perfil}
                        onChange={(e) => setData('nome_perfil', e.target.value)}
                        placeholder="ex.: TVDE, Direito do Trabalho, Ambiente"
                        required
                    />
                    <InputError className="mt-2" message={errors.nome_perfil} />
                </div>

                <div>
                    <InputLabel
                        htmlFor="descricao_texto"
                        value="Descrição do interesse"
                    />
                    <textarea
                        id="descricao_texto"
                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                        rows={4}
                        value={data.descricao_texto}
                        onChange={(e) =>
                            setData('descricao_texto', e.target.value)
                        }
                        placeholder="ex.: Regulação da atividade de transporte individual remunerado de passageiros em veículos descaracterizados (TVDE), plataformas eletrónicas de mobilidade."
                        required
                    />
                    <InputError
                        className="mt-2"
                        message={errors.descricao_texto}
                    />
                </div>

                <div>
                    <InputLabel
                        htmlFor="threshold_similaridade"
                        value={`Sensibilidade do alerta (threshold: ${data.threshold_similaridade})`}
                    />
                    <input
                        id="threshold_similaridade"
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
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Mais alto = menos alertas, mas mais relevantes. Mais
                        baixo = mais alertas, com mais falsos positivos.
                    </p>
                    <InputError
                        className="mt-2"
                        message={errors.threshold_similaridade}
                    />
                </div>

                <div className="flex items-center gap-4">
                    <PrimaryButton disabled={processing}>
                        {processing ? 'A gerar embedding...' : 'Criar perfil'}
                    </PrimaryButton>
                </div>
            </form>
        </section>
    );
}
