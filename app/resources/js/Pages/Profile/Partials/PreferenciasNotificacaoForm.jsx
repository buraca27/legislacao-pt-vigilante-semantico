import { useForm } from '@inertiajs/react';

/**
 * Preferência "resumo diário vs. email imediato" (extra, fora do F1-F9) —
 * ver App\Console\Commands\EnviarResumoDiario.
 */
export default function PreferenciasNotificacaoForm({ frequenciaNotificacao, className = '' }) {
    const { data, setData, patch, processing, recentlySuccessful } = useForm({
        frequencia_notificacao: frequenciaNotificacao,
    });

    const submit = (e) => {
        e.preventDefault();
        patch(route('preferencias-notificacao.update'), { preserveScroll: true });
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                    Preferências de notificação
                </h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Escolhe como queres ser avisado quando uma publicação
                    relevante para um dos teus perfis for encontrada.
                </p>
            </header>

            <form onSubmit={submit} className="mt-4 space-y-3">
                <label className="flex items-start gap-3">
                    <input
                        type="radio"
                        name="frequencia_notificacao"
                        value="imediata"
                        checked={data.frequencia_notificacao === 'imediata'}
                        onChange={(e) => setData('frequencia_notificacao', e.target.value)}
                        className="mt-1 text-indigo-600 focus:ring-indigo-500"
                    />
                    <span className="text-sm text-gray-700 dark:text-gray-300">
                        <strong>Imediata</strong> — um email por cada
                        publicação relevante encontrada.
                    </span>
                </label>
                <label className="flex items-start gap-3">
                    <input
                        type="radio"
                        name="frequencia_notificacao"
                        value="diaria"
                        checked={data.frequencia_notificacao === 'diaria'}
                        onChange={(e) => setData('frequencia_notificacao', e.target.value)}
                        className="mt-1 text-indigo-600 focus:ring-indigo-500"
                    />
                    <span className="text-sm text-gray-700 dark:text-gray-300">
                        <strong>Resumo diário</strong> — um único email por
                        dia com tudo o que foi encontrado (enviado às 08:00).
                    </span>
                </label>

                <div className="flex items-center gap-4">
                    <button
                        type="submit"
                        disabled={processing}
                        className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
                    >
                        Guardar
                    </button>
                    {recentlySuccessful && (
                        <p className="text-sm text-gray-600 dark:text-gray-400">Guardado.</p>
                    )}
                </div>
            </form>
        </section>
    );
}
