import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    LinearScale,
    Tooltip,
} from 'chart.js';
import { Bar } from 'react-chartjs-2';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip);

/**
 * Dashboard com gráficos (extra, fora do F1-F9) — versão pessoal, para
 * qualquer utilizador (não só admins, que já têm o gráfico de
 * Metricas/Index.jsx): notificações recebidas por dia, últimos 14 dias.
 */
export default function NotificacoesPorDiaChart({ dados }) {
    const escuro = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');
    const corTexto = escuro ? '#9ca3af' : '#6b7280';
    const corGrelha = escuro ? '#374151' : '#e5e7eb';

    const data = {
        labels: dados.map((d) => d.data.slice(5)), // "MM-DD", mais legível num gráfico pequeno
        datasets: [
            {
                label: 'Notificações',
                data: dados.map((d) => d.total),
                backgroundColor: '#4f46e5',
                borderRadius: 3,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: corTexto }, grid: { display: false } },
            y: {
                ticks: { color: corTexto, precision: 0 },
                grid: { color: corGrelha },
                beginAtZero: true,
            },
        },
    };

    return (
        <div className="h-40 p-4">
            <Bar data={data} options={options} />
        </div>
    );
}
