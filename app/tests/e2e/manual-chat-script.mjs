// Script pontual para testar o assistente de chat (RAG) a sério, contra a
// stack Docker Compose real com o LM Studio local já a correr.
import { chromium } from '@playwright/test';

const email = process.argv[2];

const browser = await chromium.launch();
const page = await browser.newPage();

await page.goto('http://localhost:8080/login');
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill('password123');
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForURL(/dashboard/);

await page.goto('http://localhost:8080/assistente');
await page.getByPlaceholder('Escreve a tua pergunta...').fill('O que regula a atividade de TVDE em Portugal?');
await page.getByRole('button', { name: 'Perguntar' }).click();

await page.waitForSelector('text=/A pensar/', { state: 'hidden', timeout: 60000 });
await page.screenshot({ path: 'storage/app/verificacao-manual/assistente.png', fullPage: true });

const resposta = await page.locator('.bg-gray-100.px-4.py-2').last().innerText();
console.log('[resposta do assistente]');
console.log(resposta);

await browser.close();
