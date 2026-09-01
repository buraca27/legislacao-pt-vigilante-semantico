import { defineConfig, devices } from '@playwright/test';

/**
 * Config E2E do fluxo principal (F1-F6 integrados via UI):
 * criar perfil -> publicação relevante já semeada -> notificação gerada.
 *
 * Dois servidores arrancam antes dos testes (ver `webServer` abaixo):
 * 1. Um substituto do microserviço de embeddings (vetor fixo,
 *    tests/e2e/stub-embeddings-server.js) — o modelo real já é testado
 *    isoladamente em embeddings-service/tests/test_main.py.
 * 2. `php artisan serve` contra uma base de dados Postgres dedicada
 *    (legislacao_pt_e2e), migrada e semeada de raiz antes de arrancar.
 *
 * O email (F6) usa o driver 'array' aqui — a spec permite explicitamente
 * mockar o envio real de email nesta suite ("pode mockar a parte de email
 * real"); o envio real é testado em tests/Feature/NotificarPerfisTest.php.
 */
const PORTA_APP = 8123;
const PORTA_STUB_EMBEDDINGS = 8099;

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: `http://127.0.0.1:${PORTA_APP}`,
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: [
        {
            command: `node tests/e2e/stub-embeddings-server.js`,
            url: `http://127.0.0.1:${PORTA_STUB_EMBEDDINGS}/health`,
            reuseExistingServer: false,
            env: { STUB_EMBEDDINGS_PORT: String(PORTA_STUB_EMBEDDINGS) },
        },
        {
            command: `php artisan migrate:fresh --seed --seeder="Database\\Seeders\\E2eDemoSeeder" --force && php artisan serve --port=${PORTA_APP}`,
            url: `http://127.0.0.1:${PORTA_APP}`,
            reuseExistingServer: false,
            timeout: 60_000,
            env: {
                DB_DATABASE: 'legislacao_pt_e2e',
                EMBEDDINGS_SERVICE_URL: `http://127.0.0.1:${PORTA_STUB_EMBEDDINGS}`,
                MAIL_MAILER: 'array',
                QUEUE_CONNECTION: 'sync',
            },
        },
    ],
});
