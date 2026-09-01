// Script pontual (NÃO faz parte da suite de testes) para o ciclo de
// verificação manual pedido pela spec: usar a UI real, contra a stack
// Docker Compose real (não o servidor de testes), para confirmar que o
// fluxo principal funciona de facto. Corre com:
//   node tests/e2e/manual-verification-script.mjs
import { chromium } from '@playwright/test';

const email = `verificacao-manual-${Date.now()}@example.com`;

const browser = await chromium.launch();
const page = await browser.newPage();

await page.goto('http://localhost:8080/register');
await page.getByLabel('Name').fill('Verificação Manual');
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password', { exact: true }).fill('password123');
await page.getByLabel('Confirm Password').fill('password123');
await page.getByRole('button', { name: 'Register' }).click();
await page.waitForURL(/dashboard/);
console.log(`[ok] conta registada: ${email}`);

await page.goto('http://localhost:8080/perfis-interesse');
await page.getByLabel('Nome do perfil').fill('TVDE');
await page
    .getByLabel('Descrição do interesse')
    .fill('Regulação da atividade de transporte individual remunerado de passageiros (TVDE) e plataformas eletrónicas de mobilidade.');
await page.getByRole('button', { name: /Criar perfil/ }).click();
await page.waitForSelector('text=/perfil criado com sucesso/i');
console.log('[ok] perfil "TVDE" criado (embedding real gerado pelo microserviço)');

await browser.close();
