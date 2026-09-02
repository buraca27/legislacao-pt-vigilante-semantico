/**
 * "Os meus dados" (extra, fora do F1-F9) — descarrega tudo o que a conta
 * tem nesta plataforma (perfis, favoritos, conversas do assistente) num
 * único ficheiro JSON. Um <a> normal, não um pedido via fetch/Inertia —
 * é um download simples, não precisa de mais do que isso.
 */
export default function ExportarDadosForm({ className = '' }) {
    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                    Os meus dados
                </h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Descarrega tudo o que a tua conta tem nesta plataforma — perfis de interesse, favoritos e conversas do assistente — num único ficheiro.
                </p>
            </header>

            <a
                href={route('profile.exportar-dados')}
                className="mt-4 inline-block rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
            >
                Descarregar os meus dados (.json)
            </a>
        </section>
    );
}
