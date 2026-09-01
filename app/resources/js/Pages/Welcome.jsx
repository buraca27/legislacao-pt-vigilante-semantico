import ApplicationLogo from '@/Components/ApplicationLogo';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Welcome({ canLogin, canRegister, totalPublicacoes, totalComEmbedding }) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Legislação PT: Vigilante Semântico" />

            <div className="min-h-screen bg-gray-50 text-gray-800">
                <header className="border-b border-gray-100 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                        <div className="flex items-center gap-2">
                            <ApplicationLogo className="h-8 w-8 fill-current text-indigo-600" />
                            <span className="text-sm font-semibold text-gray-900">
                                Legislação PT
                                <span className="ml-1 font-normal text-gray-400">
                                    · Vigilante Semântico
                                </span>
                            </span>
                        </div>

                        <nav className="flex items-center gap-4 text-sm">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500"
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    {canLogin && (
                                        <Link
                                            href={route('login')}
                                            className="text-gray-600 hover:text-gray-900"
                                        >
                                            Entrar
                                        </Link>
                                    )}
                                    {canRegister && (
                                        <Link
                                            href={route('register')}
                                            className="rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500"
                                        >
                                            Criar conta
                                        </Link>
                                    )}
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                <main>
                    <section className="mx-auto max-w-4xl px-6 py-20 text-center">
                        <h1 className="text-4xl font-bold tracking-tight text-gray-900 sm:text-5xl">
                            Legislação portuguesa,{' '}
                            <span className="text-indigo-600">
                                filtrada pelo que realmente importa
                            </span>
                        </h1>
                        <p className="mx-auto mt-6 max-w-2xl text-lg text-gray-600">
                            Os alertas oficiais do Diário da República funcionam
                            por palavra-chave e enchem-te a caixa de entrada de
                            falsos positivos. Aqui descreves o teu interesse
                            numa frase e o sistema compara o{' '}
                            <strong className="text-gray-800">significado</strong>{' '}
                            de cada publicação nova com esse interesse — não a
                            presença de uma palavra.
                        </p>

                        <div className="mt-10 flex justify-center gap-4">
                            {auth.user ? (
                                <Link
                                    href={route('perfis-interesse.index')}
                                    className="rounded-md bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                                >
                                    Criar um perfil de interesse
                                </Link>
                            ) : (
                                canRegister && (
                                    <Link
                                        href={route('register')}
                                        className="rounded-md bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                                    >
                                        Começar gratuitamente
                                    </Link>
                                )
                            )}
                            <a
                                href="https://github.com/legalize-dev/legalize-pt"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="rounded-md border border-gray-300 bg-white px-6 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                            >
                                Ver fonte dos dados
                            </a>
                        </div>

                        <dl className="mx-auto mt-16 grid max-w-lg grid-cols-2 gap-8 border-t border-gray-200 pt-10">
                            <div>
                                <dt className="text-sm text-gray-500">
                                    Publicações ingeridas
                                </dt>
                                <dd className="mt-1 text-3xl font-semibold text-gray-900">
                                    {totalPublicacoes.toLocaleString('pt-PT')}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-gray-500">
                                    Com pesquisa semântica ativa
                                </dt>
                                <dd className="mt-1 text-3xl font-semibold text-gray-900">
                                    {totalComEmbedding.toLocaleString('pt-PT')}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section className="border-t border-gray-200 bg-white py-16">
                        <div className="mx-auto max-w-6xl px-6">
                            <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                                <Feature
                                    titulo="Alertas semânticos"
                                    texto="Compara o significado de cada lei nova com o teu perfil, via embeddings — não correspondência de texto."
                                />
                                <Feature
                                    titulo="Histórico de alterações"
                                    texto="Vê como uma lei evoluiu ao longo do tempo, com diff visual entre versões, estilo GitHub."
                                />
                                <Feature
                                    titulo="Explicação automática"
                                    texto="Cada alerta vem com uma frase gerada por IA a explicar porque é relevante para ti."
                                />
                                <Feature
                                    titulo="Assistente de perguntas"
                                    texto="Pergunta em linguagem natural sobre a legislação já ingerida e recebe respostas fundamentadas, com fonte citada."
                                />
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="border-t border-gray-200 py-8">
                    <div className="mx-auto max-w-6xl px-6 text-center text-xs text-gray-400">
                        Dados de legislação fornecidos por{' '}
                        <a
                            href="https://github.com/legalize-dev/legalize-pt"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-gray-500 underline hover:text-gray-700"
                        >
                            legalize-dev/legalize-pt
                        </a>{' '}
                        (MIT / domínio público) — cobertura da Série I do Diário
                        da República.
                    </div>
                </footer>
            </div>
        </>
    );
}

function Feature({ titulo, texto }) {
    return (
        <div>
            <h3 className="text-sm font-semibold text-gray-900">{titulo}</h3>
            <p className="mt-2 text-sm leading-relaxed text-gray-600">{texto}</p>
        </div>
    );
}
