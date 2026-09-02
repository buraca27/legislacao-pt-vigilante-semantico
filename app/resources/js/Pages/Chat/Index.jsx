import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function lerCookie(nome) {
    const match = document.cookie.match(new RegExp('(?:^|; )' + nome + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * Lê a resposta como Server-Sent Events (`data: {...}\n\n`, terminado por
 * `data: [DONE]`) e chama onEvento para cada um. Formato confirmado contra
 * o LM Studio real (compatível com OpenAI) — ver
 * app/Services/Llm/OpenAiCompatibleClient.php::chatStream().
 */
async function lerEventosStream(response, onEvento) {
    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    while (true) {
        const { done, value } = await reader.read();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });

        let indiceSeparador;
        while ((indiceSeparador = buffer.indexOf('\n\n')) !== -1) {
            const bloco = buffer.slice(0, indiceSeparador);
            buffer = buffer.slice(indiceSeparador + 2);

            const linhaDados = bloco.split('\n').find((l) => l.startsWith('data: '));
            if (!linhaDados) continue;

            const dados = linhaDados.slice('data: '.length);
            if (dados === '[DONE]') return;

            onEvento(JSON.parse(dados));
        }
    }
}

export default function Index({ conversas, conversaAtual }) {
    const [mensagens, setMensagens] = useState(
        conversaAtual?.mensagens.map((m) => ({ ...m, aEscrever: false })) ?? [],
    );
    const [pergunta, setPergunta] = useState('');
    const [aEnviar, setAEnviar] = useState(false);
    const [erro, setErro] = useState(null);
    const fimRef = useRef(null);
    const listaRef = useRef(null);
    // O id da conversa atual muda a meio de um pedido (a primeira pergunta
    // de uma conversa nova só recebe o id depois do stream começar) — uma
    // ref, não estado, porque é lido dentro do próprio handler do stream
    // sem precisar de disparar um re-render.
    const conversaIdRef = useRef(conversaAtual?.id ?? null);
    // Segue o fundo automaticamente só enquanto o utilizador já lá está — a
    // resposta chega token a token (streaming real, confirmado ~20ms entre
    // eventos) e sem isto o scroll para o fundo disparava a cada token,
    // impossibilitando fazer scroll para cima a meio de uma resposta.
    const estaNoFundoRef = useRef(true);

    useEffect(() => {
        setMensagens(conversaAtual?.mensagens.map((m) => ({ ...m, aEscrever: false })) ?? []);
        conversaIdRef.current = conversaAtual?.id ?? null;
    }, [conversaAtual]);

    const aoFazerScroll = () => {
        const el = listaRef.current;
        if (!el) return;
        estaNoFundoRef.current =
            el.scrollHeight - el.scrollTop - el.clientHeight < 80;
    };

    const atualizarUltimaMensagem = (atualizar) => {
        setMensagens((m) => {
            const copia = [...m];
            copia[copia.length - 1] = atualizar(copia[copia.length - 1]);
            return copia;
        });
        if (estaNoFundoRef.current) {
            setTimeout(() => fimRef.current?.scrollIntoView({ behavior: 'smooth' }), 30);
        }
    };

    const enviar = async (e) => {
        e.preventDefault();
        if (pergunta.trim().length < 5 || aEnviar) return;

        const perguntaAtual = pergunta.trim();

        // Últimas trocas desta conversa (autor + texto só, sem fontes nem
        // raciocínio) — o backend usa isto para perguntas de seguimento
        // como "e essa lei, quando entrou em vigor?". Cap de 8 imposto
        // aqui e também no PerguntarChatRequest (o servidor nunca confia
        // só no que o cliente diz que está a mandar).
        const historico = mensagens
            .filter((m) => m.texto.trim() !== '')
            .slice(-8)
            .map((m) => ({ autor: m.autor, texto: m.texto }));

        // Uma pergunta nova do próprio utilizador desce sempre para o fundo,
        // independentemente de onde estava o scroll antes.
        estaNoFundoRef.current = true;
        setMensagens((m) => [
            ...m,
            { autor: 'utilizador', texto: perguntaAtual },
            { autor: 'assistente', texto: '', raciocinio: '', fontes: [], aEscrever: true },
        ]);
        setTimeout(() => fimRef.current?.scrollIntoView({ behavior: 'smooth' }), 30);
        setPergunta('');
        setErro(null);
        setAEnviar(true);

        try {
            const response = await fetch(route('chat.perguntar-stream'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'text/event-stream',
                    'X-XSRF-TOKEN': lerCookie('XSRF-TOKEN'),
                },
                body: JSON.stringify({
                    pergunta: perguntaAtual,
                    historico,
                    conversa_id: conversaIdRef.current,
                }),
            });

            if (!response.ok) {
                const corpo = await response.json().catch(() => ({}));
                throw new Error(
                    corpo.errors?.pergunta?.[0] || 'Não foi possível obter resposta agora.',
                );
            }

            await lerEventosStream(response, (evento) => {
                if (evento.type === 'conversa') {
                    // Primeira pergunta de uma conversa nova — o backend
                    // acabou de a criar. Atualiza o URL sem navegar (não
                    // interromper o streaming em curso), para um refresh
                    // da página a partir daqui continuar na mesma conversa.
                    conversaIdRef.current = evento.id;
                    window.history.replaceState({}, '', route('chat.show', evento.id));
                } else if (evento.type === 'fontes') {
                    atualizarUltimaMensagem((msg) => ({ ...msg, fontes: evento.fontes }));
                } else if (evento.type === 'reasoning') {
                    atualizarUltimaMensagem((msg) => ({
                        ...msg,
                        raciocinio: msg.raciocinio + evento.text,
                    }));
                } else if (evento.type === 'content') {
                    atualizarUltimaMensagem((msg) => ({
                        ...msg,
                        texto: msg.texto + evento.text,
                    }));
                } else if (evento.type === 'erro') {
                    setErro(evento.text);
                }
            });
        } catch (err) {
            setErro(err.message || 'Não foi possível obter resposta agora.');
        } finally {
            atualizarUltimaMensagem((msg) => ({ ...msg, aEscrever: false }));
            setAEnviar(false);
        }
    };

    const apagarConversa = (id) => {
        router.delete(route('chat.destroy', id), {
            preserveScroll: true,
            onSuccess: () => {
                if (conversaIdRef.current === id) {
                    conversaIdRef.current = null;
                }
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Assistente de legislação
                </h2>
            }
        >
            <Head title="Assistente" />

            <div className="py-12">
                <div className="mx-auto flex max-w-6xl gap-6 px-4 sm:px-6 lg:px-8">
                    <aside className="hidden w-56 shrink-0 md:block">
                        <Link
                            href={route('chat.index')}
                            className="mb-3 block rounded-md bg-indigo-600 px-3 py-2 text-center text-sm font-medium text-white hover:bg-indigo-500"
                        >
                            + Nova conversa
                        </Link>
                        <ul className="space-y-1">
                            {conversas.map((c) => (
                                <li key={c.id} className="group flex items-center">
                                    <Link
                                        href={route('chat.show', c.id)}
                                        className={`block flex-1 truncate rounded-md px-3 py-2 text-sm ${
                                            conversaAtual?.id === c.id
                                                ? 'bg-indigo-50 font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'
                                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700'
                                        }`}
                                        title={c.titulo}
                                    >
                                        {c.titulo}
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => apagarConversa(c.id)}
                                        className="hidden shrink-0 px-2 text-gray-400 hover:text-red-600 group-hover:block"
                                        title="Apagar conversa"
                                    >
                                        ×
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </aside>

                    <div className="min-w-0 flex-1">
                        <div className="overflow-hidden bg-white shadow-sm dark:bg-gray-800 sm:rounded-lg">
                            <div className="border-b border-gray-200 p-6 dark:border-gray-700">
                                <p className="text-sm text-gray-600 dark:text-gray-400">
                                    Pergunta em linguagem natural sobre a
                                    legislação já ingerida no sistema. As
                                    respostas baseiam-se só nas publicações que
                                    já foram processadas — se não houver nenhuma
                                    relacionada, o assistente diz isso em vez de
                                    inventar. A resposta vai aparecendo à medida
                                    que é gerada. As conversas ficam guardadas
                                    na barra lateral.
                                </p>
                            </div>

                            <div
                                ref={listaRef}
                                onScroll={aoFazerScroll}
                                className="max-h-[28rem] space-y-4 overflow-y-auto p-6"
                            >
                                {mensagens.length === 0 && (
                                    <p className="text-sm text-gray-400 dark:text-gray-500">
                                        ex.: "O que regula a atividade de TVDE em
                                        Portugal?"
                                    </p>
                                )}

                                {mensagens.map((m, i) => (
                                    <div
                                        key={i}
                                        className={
                                            m.autor === 'utilizador'
                                                ? 'ml-auto max-w-[85%] rounded-lg bg-indigo-600 px-4 py-2 text-sm text-white'
                                                : 'mr-auto max-w-[85%] rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-800 dark:bg-gray-700 dark:text-gray-100'
                                        }
                                    >
                                        {m.autor === 'assistente' &&
                                            m.texto === '' &&
                                            m.raciocinio !== '' && (
                                                <div className="mb-2">
                                                    <p className="mb-1 text-xs font-medium italic text-gray-400">
                                                        a pensar...
                                                    </p>
                                                    <p className="whitespace-pre-wrap text-xs italic text-gray-400">
                                                        {m.raciocinio}
                                                        {m.aEscrever && (
                                                            <span className="ml-0.5 inline-block h-3 w-1.5 animate-pulse bg-gray-400 align-middle" />
                                                        )}
                                                    </p>
                                                </div>
                                            )}

                                        {m.autor === 'assistente' &&
                                        m.aEscrever &&
                                        m.texto === '' &&
                                        (!m.raciocinio || m.raciocinio === '') ? (
                                            <p className="text-gray-400">A processar...</p>
                                        ) : m.autor === 'assistente' &&
                                          m.aEscrever &&
                                          m.texto === '' &&
                                          m.raciocinio !== '' ? null /* já mostrado no bloco "a pensar..." acima */ : (
                                            <p className="whitespace-pre-wrap">
                                                {m.texto}
                                                {m.aEscrever && (
                                                    <span className="ml-0.5 inline-block h-3 w-1.5 animate-pulse bg-gray-400 align-middle" />
                                                )}
                                            </p>
                                        )}

                                        {m.fontes && m.fontes.length > 0 && (
                                            <div className="mt-2 space-y-1 border-t border-gray-300 pt-2 dark:border-gray-600">
                                                {/* O índice (1-based) tem de bater certo com as
                                                    referências [1], [2]... que o próprio prompt manda
                                                    o modelo usar (LegislacaoChatService::construirMensagens),
                                                    pela mesma ordem em que as fontes chegam aqui. */}
                                                {m.fontes.map((f, i) => (
                                                    <Link
                                                        key={f.id}
                                                        href={route(
                                                            'legislacao.show',
                                                            f.id,
                                                        )}
                                                        className="block text-xs text-indigo-600 hover:underline dark:text-indigo-400"
                                                    >
                                                        [{i + 1}] {f.titulo} (
                                                        {Math.round(
                                                            f.score_similaridade *
                                                                100,
                                                        )}
                                                        %)
                                                    </Link>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ))}

                                <div ref={fimRef} />
                            </div>

                            {erro && (
                                <div className="border-t border-red-100 bg-red-50 px-6 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                                    {erro}
                                </div>
                            )}

                            <form
                                onSubmit={enviar}
                                className="flex gap-2 border-t border-gray-200 p-4 dark:border-gray-700"
                            >
                                <input
                                    type="text"
                                    value={pergunta}
                                    onChange={(e) => setPergunta(e.target.value)}
                                    placeholder="Escreve a tua pergunta..."
                                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                                    disabled={aEnviar}
                                />
                                <button
                                    type="submit"
                                    disabled={aEnviar || pergunta.trim().length < 5}
                                    className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
                                >
                                    Perguntar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
