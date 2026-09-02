// Verificação manual (fora do CI): confirma ao vivo o fluxo completo de
// notificações push — subscrição num browser real, envio de um push real
// (via WebPush contra o serviço real da Google/FCM, não um mock), e receção
// confirmada do lado do browser (Notification.getNotifications(), que só
// devolve algo se a Push API entregou o evento e o service worker chamou
// showNotification()).
//
// Uso: node tests/e2e/manual-verificacao-push.mjs <email> <password> <base-url>
const email = process.argv[2];
const password = process.argv[3];
const base = process.argv[4] ?? 'https://localhost:8443';

const { chromium } = await import('playwright');
const { mkdtempSync, rmSync } = await import('node:fs');
const { tmpdir } = await import('node:os');
const path = await import('node:path');

// O Chrome recusa-se deliberadamente a suportar a Push API em modo
// incógnito (crbug.com/41124656) — e `browser.newContext()` do Playwright
// cria sempre um contexto incógnito. Só um perfil persistente real
// (`launchPersistentContext`) consegue subscrever-se de facto.
//
// Também recusa (`AbortError: push service not available`) em modo
// headless — confirmado por diagnóstico direto, não documentação: o mesmo
// código, com o mesmo perfil persistente, falha sempre em headless e
// funciona sempre em headed. Limitação real do Chromium, não algo
// corrigível do lado da aplicação — por isso este script corre com janela.
const userDataDir = mkdtempSync(path.join(tmpdir(), 'playwright-push-'));
const context = await chromium.launchPersistentContext(userDataDir, {
    headless: false,
    ignoreHTTPSErrors: true,
    args: ['--ignore-certificate-errors'],
    permissions: ['notifications'],
});
const page = await context.newPage();
page.on('console', (msg) => console.log('[console]', msg.type(), msg.text()));
page.on('pageerror', (err) => console.log('[pageerror]', err.message));

await page.goto(`${base}/login`);
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForLoadState('networkidle');

await page.goto(`${base}/profile`);
await page.waitForTimeout(3000); // dá tempo ao service worker ficar `active`

const botao = page.getByRole('button', { name: 'Ativar notificações push' });
await botao.waitFor({ state: 'visible', timeout: 10000 });
await botao.click();

// A subscrição é assíncrona (permissão + PushManager.subscribe + POST ao
// servidor) — espera pelo texto do botão mudar em vez de um timeout fixo.
try {
    await page
        .getByRole('button', { name: 'Desativar notificações push' })
        .waitFor({ state: 'visible', timeout: 10000 });
    console.log('subscrição concluída no browser.');
} catch (e) {
    const erro = await page.locator('p.text-red-600').textContent().catch(() => null);
    console.error('botão não mudou de estado. Mensagem de erro no ecrã:', erro);
    await page.screenshot({ path: 'push-debug.png' });
    throw e;
}

const endpoint = await page.evaluate(async () => {
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    return sub?.endpoint;
});
console.log('endpoint da subscrição:', endpoint?.slice(0, 60) + '...');

if (!endpoint) {
    console.error('FALHA: nenhuma subscrição encontrada no browser.');
    await context.close();
    rmSync(userDataDir, { recursive: true, force: true });
    process.exit(1);
}

// Dispara um push real contra este endpoint, via o mesmo serviço que a
// aplicação usa a sério (NotificarPerfis -> PushSender), correndo dentro
// do container para usar a config/chaves VAPID reais do ambiente.
const { execSync } = await import('node:child_process');
const { fileURLToPath } = await import('node:url');
// Raiz do repo (onde vive o docker-compose.yml) = dois níveis acima deste
// ficheiro (app/tests/e2e/) — calculado a partir da própria localização do
// script, não do cwd de onde é invocado, para funcionar de qualquer sítio.
const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');

const script = `
$user = App\\Models\\User::where('email', '${email}')->firstOrFail();
$push = app(App\\Services\\Notificacoes\\PushSender::class);
$push->enviarParaUtilizador($user, 'Verificação manual', 'Se vês isto, o push real funcionou.', '/dashboard');
echo 'push enviado';
`;
console.log(execSync(
    `docker compose exec -T app php artisan tinker --execute="${script.replace(/"/g, '\\"').replace(/\n/g, ' ')}"`,
    { cwd: repoRoot, encoding: 'utf-8' },
));

// A entrega via FCM é quase imediata mas não instantânea — dá-lhe margem.
await page.waitForTimeout(5000);
const notificacoes = await page.evaluate(async () => {
    const reg = await navigator.serviceWorker.ready;
    const notifs = await reg.getNotifications();
    return notifs.map((n) => ({ title: n.title, body: n.body }));
});
console.log('notificações recebidas no browser:', notificacoes);

if (notificacoes.some((n) => n.title === 'Verificação manual')) {
    console.log('SUCESSO: push real entregue e mostrado pelo service worker.');
} else {
    console.error('FALHA: nenhuma notificação com o título esperado foi recebida.');
    process.exit(1);
}

await context.close();
rmSync(userDataDir, { recursive: true, force: true });
