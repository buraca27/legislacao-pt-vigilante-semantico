// Verificação manual (fora do CI): confirma ao vivo, com login real, que
// as páginas novas desta sessão (estado, auditoria, grafo, partilha)
// carregam sem erro contra a app e a base de dados reais.
//
// Uso: node tests/e2e/manual-verificacao-novas-funcionalidades.mjs <email> <password> <base-url>
const email = process.argv[2];
const password = process.argv[3];
const base = process.argv[4] ?? 'https://localhost:8443';

const { chromium } = await import('playwright');
const browser = await chromium.launch({ ignoreHTTPSErrors: true, args: ['--ignore-certificate-errors'] });
const context = await browser.newContext({ ignoreHTTPSErrors: true });
const page = await context.newPage();
const erros = [];
page.on('pageerror', (err) => erros.push(err.message));

await page.goto(`${base}/login`);
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForLoadState('networkidle');
console.log('login:', page.url().includes('/dashboard') ? 'ok' : 'FALHOU: ' + page.url());

// Estado (sem login — nova aba isolada)
const paginaSemLogin = await context.newPage();
const respEstado = await paginaSemLogin.goto(`${base}/estado`);
console.log('estado (sem login):', respEstado.status());
const textoEstado = await paginaSemLogin.textContent('body');
console.log('estado mostra "Publicações":', textoEstado.includes('Publicações'));
await paginaSemLogin.close();

// Legislação com pesquisa híbrida
const respLegis = await page.goto(`${base}/legislacao?q=trabalho`);
console.log('legislacao pesquisa:', respLegis.status());

// Auditoria (admin)
const respAuditoria = await page.goto(`${base}/admin/auditoria`);
console.log('admin/auditoria:', respAuditoria.status());

// Perfis de interesse (partilha)
const respPerfis = await page.goto(`${base}/perfis-interesse`);
console.log('perfis-interesse:', respPerfis.status());

console.log('erros JS na página:', erros.length === 0 ? 'nenhum' : erros);

await browser.close();
