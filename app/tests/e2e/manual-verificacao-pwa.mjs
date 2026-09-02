// Verificação manual (fora do CI): confirma ao vivo que o manifest é
// válido e o service worker regista e ativa — os dois requisitos reais de
// instalabilidade de uma PWA, não só "os ficheiros existem".
//
// Uso: node tests/e2e/manual-verificacao-pwa.mjs <email> <password> <base-url>
const email = process.argv[2];
const password = process.argv[3];
const base = process.argv[4] ?? 'https://localhost:8443';

const { chromium } = await import('playwright');
const browser = await chromium.launch({
    ignoreHTTPSErrors: true,
    args: ['--ignore-certificate-errors'],
});
const context = await browser.newContext({ ignoreHTTPSErrors: true });
const page = await context.newPage();
page.on('console', (msg) => console.log('[console]', msg.type(), msg.text()));
page.on('pageerror', (err) => console.log('[pageerror]', err.message));

await page.goto(`${base}/login`);
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForLoadState('networkidle');

const manifestResp = await page.request.get(`${base}/manifest.json`);
const manifest = await manifestResp.json();
console.log('manifest status:', manifestResp.status());
console.log('manifest.name:', manifest.name);
console.log('manifest.icons:', manifest.icons.length);

// Dá tempo ao service worker instalar-se (registado em `load`) e verifica
// o estado real, sem bloquear indefinidamente em `.ready` se algo falhar.
await page.waitForTimeout(3000);
const estado = await page.evaluate(async () => {
    const reg = await navigator.serviceWorker.getRegistration();
    if (!reg) return { registado: false };
    return {
        registado: true,
        scope: reg.scope,
        installing: !!reg.installing,
        waiting: !!reg.waiting,
        active: !!reg.active,
        scriptURL: reg.active?.scriptURL ?? reg.installing?.scriptURL,
    };
});
console.log('service worker:', estado);

await browser.close();
