// Verificação manual (fora do CI, deliberadamente): confirma ao vivo que
// o texto de uma lei real (com artigos, "#####" no markdown de origem) é
// renderizado como títulos verdadeiros, não como símbolos crus — bug real
// reportado pelo utilizador ao ver o Decreto-Lei n.º 17/... no telemóvel.
//
// Uso: node tests/e2e/manual-verificacao-markdown.mjs <email> <password> <base-url> <publicacao-id>
const email = process.argv[2];
const password = process.argv[3];
const base = process.argv[4] ?? 'http://localhost:8080';
const publicacaoId = process.argv[5] ?? '42128';

const { chromium } = await import('playwright');
const browser = await chromium.launch();
const page = await browser.newPage();

await page.goto(`${base}/login`);
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForLoadState('networkidle');

await page.goto(`${base}/legislacao/${publicacaoId}`);
await page.waitForLoadState('networkidle');

const corpoHtml = await page.locator('.prose').innerHTML();
const temHashCru = corpoHtml.includes('#####');
const temTituloRenderizado = /<h[1-6][^>]*>/.test(corpoHtml);

console.log('tem "#####" cru no HTML final:', temHashCru);
console.log('tem elemento <h1-6> real:', temTituloRenderizado);

await browser.close();
