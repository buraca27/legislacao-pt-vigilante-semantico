import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

const LARGURA = 720;
const ALTURA = 420;
const CENTRO_X = LARGURA / 2;
const CENTRO_Y = ALTURA / 2;
const RAIO_NOS = 34;

/**
 * Distribui N nós num arco (metade de cima para "alteradaPor", metade de
 * baixo para "alterou") — layout radial simples, deliberado em vez de um
 * force-directed graph completo: com os dados reais desta heurística
 * (DiplomaAlteradorHeuristica), cada lei tem tipicamente 0-3 ligações, um
 * arco fixo é mais legível do que física de grafo para tão poucos nós.
 */
function posicoesEmArco(total, y, viradoParaCima) {
    if (total === 0) return [];
    const anguloTotal = Math.min(140, 30 + total * 25) * (Math.PI / 180);
    const anguloInicial = -anguloTotal / 2;

    return Array.from({ length: total }, (_, i) => {
        const t = total === 1 ? 0.5 : i / (total - 1);
        const angulo = anguloInicial + t * anguloTotal;
        const raio = 160;
        const x = CENTRO_X + Math.sin(angulo) * raio;
        const yPos = viradoParaCima ? y - Math.cos(angulo) * raio + raio : y + Math.cos(angulo) * raio - raio;

        return { x, y: yPos };
    });
}

function No({ x, y, titulo, href, cor, ehCentro = false }) {
    return (
        <Link href={href} className="group">
            <circle
                cx={x}
                cy={y}
                r={ehCentro ? RAIO_NOS + 6 : RAIO_NOS}
                className={`${cor} stroke-white transition group-hover:opacity-80 dark:stroke-gray-800`}
                strokeWidth="3"
            />
            <foreignObject x={x - 55} y={y - RAIO_NOS - 34} width="110" height="30">
                <p className="truncate text-center text-[10px] font-medium text-gray-700 dark:text-gray-300" title={titulo}>
                    {titulo}
                </p>
            </foreignObject>
        </Link>
    );
}

export default function Grafo({ publicacao, alteradaPor, alterou }) {
    const nosAlteradaPor = posicoesEmArco(alteradaPor.length, CENTRO_Y, true);
    const nosAlterou = posicoesEmArco(alterou.length, CENTRO_Y, false);

    const semNada = alteradaPor.length === 0 && alterou.length === 0;

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">
                    Grafo de citações — {publicacao.titulo}
                </h2>
            }
        >
            <Head title={`Grafo — ${publicacao.titulo}`} />

            <div className="py-12">
                <div className="mx-auto max-w-4xl space-y-4 px-4 sm:px-6 lg:px-8">
                    <Link
                        href={route('legislacao.show', publicacao.id)}
                        className="text-sm text-indigo-600 hover:underline dark:text-indigo-400"
                    >
                        ← Voltar à lei
                    </Link>

                    <div className="overflow-hidden bg-white p-6 shadow-sm dark:bg-gray-800 sm:rounded-lg">
                        <p className="mb-4 text-sm text-gray-600 dark:text-gray-400">
                            Diplomas que alteraram esta lei (heurística, pode estar incompleta) e leis que esta própria lei alterou — um salto a partir da lei atual, não o grafo completo do corpus.
                        </p>

                        {semNada ? (
                            <p className="p-6 text-center text-sm text-gray-400 dark:text-gray-500">
                                Sem alterações nem citações conhecidas para esta lei.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <svg width={LARGURA} height={ALTURA} className="mx-auto">
                                    {nosAlteradaPor.map((pos, i) => (
                                        <line
                                            key={`linha-alteradapor-${i}`}
                                            x1={CENTRO_X}
                                            y1={CENTRO_Y}
                                            x2={pos.x}
                                            y2={pos.y}
                                            className="stroke-amber-300 dark:stroke-amber-700"
                                            strokeWidth="2"
                                        />
                                    ))}
                                    {nosAlterou.map((pos, i) => (
                                        <line
                                            key={`linha-alterou-${i}`}
                                            x1={CENTRO_X}
                                            y1={CENTRO_Y}
                                            x2={pos.x}
                                            y2={pos.y}
                                            className="stroke-indigo-300 dark:stroke-indigo-700"
                                            strokeWidth="2"
                                        />
                                    ))}

                                    {alteradaPor.map((lei, i) => (
                                        <No
                                            key={`alteradapor-${lei.id}`}
                                            x={nosAlteradaPor[i].x}
                                            y={nosAlteradaPor[i].y}
                                            titulo={lei.titulo}
                                            href={route('legislacao.show', lei.id)}
                                            cor="fill-amber-400"
                                        />
                                    ))}
                                    {alterou.map((lei, i) => (
                                        <No
                                            key={`alterou-${lei.id}`}
                                            x={nosAlterou[i].x}
                                            y={nosAlterou[i].y}
                                            titulo={lei.titulo}
                                            href={route('legislacao.show', lei.id)}
                                            cor="fill-indigo-400"
                                        />
                                    ))}

                                    <No
                                        x={CENTRO_X}
                                        y={CENTRO_Y}
                                        titulo={publicacao.titulo}
                                        href={route('legislacao.show', publicacao.id)}
                                        cor="fill-gray-600"
                                        ehCentro
                                    />
                                </svg>

                                <div className="mt-4 flex items-center justify-center gap-6 text-xs text-gray-500 dark:text-gray-400">
                                    <span className="flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-amber-400" /> alteraram esta lei
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-full bg-indigo-400" /> alteradas por esta lei
                                    </span>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
