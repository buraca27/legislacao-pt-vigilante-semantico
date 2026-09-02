import {
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { Line } from 'react-chartjs-2';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Tooltip, Legend);

/**
 * Dashboard com gráficos (extra, fora do F1-F9) — dados reais de
 * metricas_processamento (F9), não inventados; um dia sem nenhum job a
 * correr aparece corretamente como 0, não é omitido.
 */
export default function MetricasChart({ metricas }) {
    // O controller devolve do mais recente para o mais antigo (para a
    // tabela); o gráfico lê-se da esquerda (mais antigo) para a direita
    // (mais recente), como qualquer série temporal.
    const cronologica = [...metricas].reverse();

    const escuro = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
    const corTexto = escuro ? '#9ca3af' : '#6b7280';
    const corGrelha = escuro ? '#374151' : '#e5e7eb';

    const data = {
        labels: cronologica.map((m) => m.data),
        datasets: [
            {
                label: 'Publicações processadas',
                data: cronologica.map((m) => m.publicacoes_processadas),
                borderColor: '#4f46e5',
                backgroundColor: '#4f46e5',
                tension: 0.2,
            },
            {
                label: 'Publicações com erro',
                data: cronologica.map((m) => m.publicacoes_com_erro),
                borderColor: '#dc2626',
                backgroundColor: '#dc2626',
                tension: 0.2,
            },
            {
                label: 'Notificações enviadas',
                data: cronologica.map((m) => m.notificacoes_enviadas),
                borderColor: '#059669',
                backgroundColor: '#059669',
                tension: 0.2,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { labels: { color: corTexto } },
        },
        scales: {
            x: { ticks: { color: corTexto, maxTicksLimit: 12 }, grid: { color: corGrelha } },
            y: { ticks: { color: corTexto }, grid: { color: corGrelha }, beginAtZero: true },
        },
    };

    return (
        <div className="h-72 p-6">
            <Line data={data} options={options} />
        </div>
    );
}
