const email = process.argv[2];
const password = process.argv[3];
const base = process.argv[4] ?? 'http://localhost:8080';
const publicacaoId = process.argv[5] ?? '42128';
const outPath = process.argv[6];

const { chromium } = await import('playwright');
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await context.newPage();

await page.goto(`${base}/login`);
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForLoadState('networkidle');

await page.goto(`${base}/legislacao/${publicacaoId}`);
await page.waitForLoadState('networkidle');
await page.screenshot({ path: outPath, fullPage: true });

await browser.close();
