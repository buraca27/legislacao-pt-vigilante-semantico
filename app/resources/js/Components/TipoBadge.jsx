// Cor por família do tipo de diploma — ajuda a reconhecer o tipo de relance
// numa lista longa (Legislação tem ~110 mil entradas) sem ter de ler o
// texto todo. Leis (indigo) são a família mais "solene"; decretos (azul)
// são a maior família; portarias (âmbar) e resoluções (esmeralda) têm
// cores próprias por serem tipos distintos e frequentes.
const CORES = {
    lei: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    'lei-constitucional': 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    'lei-organica': 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    decreto: 'bg-blue-50 text-blue-700 ring-blue-600/20',
    'decreto-lei': 'bg-blue-50 text-blue-700 ring-blue-600/20',
    'decreto-regulamentar': 'bg-blue-50 text-blue-700 ring-blue-600/20',
    'decreto-legislativo-regional': 'bg-blue-50 text-blue-700 ring-blue-600/20',
    'decreto-regulamentar-regional': 'bg-blue-50 text-blue-700 ring-blue-600/20',
    portaria: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    resolucao: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
};

const NOMES = {
    decreto: 'Decreto',
    'decreto-legislativo-regional': 'Decreto Leg. Regional',
    'decreto-lei': 'Decreto-Lei',
    'decreto-regulamentar': 'Decreto Regulamentar',
    'decreto-regulamentar-regional': 'Decreto Reg. Regional',
    lei: 'Lei',
    'lei-constitucional': 'Lei Constitucional',
    'lei-organica': 'Lei Orgânica',
    portaria: 'Portaria',
    resolucao: 'Resolução',
};

export default function TipoBadge({ tipo, className = '' }) {
    const cor = CORES[tipo] ?? 'bg-gray-50 text-gray-700 ring-gray-600/20';
    const nome = NOMES[tipo] ?? tipo;

    return (
        <span
            className={`inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${cor} ${className}`}
        >
            {nome}
        </span>
    );
}
