// Script pontual: confirma que o streaming SSE do assistente chega a
// pedaços (não tudo de uma vez no fim) através da stack real
// (browser -> nginx -> php-fpm -> LM Studio).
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
await page.getByPlaceholder('Escreve a tua pergunta...').fill('Quem pode exercer a atividade de TVDE?');
await page.getByRole('button', { name: 'Perguntar' }).click();

const amostras = [];
const inicio = Date.now();
const campoInput = page.getByPlaceholder('Escreve a tua pergunta...');

while (Date.now() - inicio < 150000) {
    const textos = await page.locator('.bg-gray-100').allInnerTexts();
    const ultimo = textos[textos.length - 1] || '';
    amostras.push({ t: Date.now() - inicio, tamanho: ultimo.length, texto: ultimo.slice(0, 60) });

    // O campo só volta a ficar ativo quando aEnviar passa a false, ou
    // seja, quando o pedido (streaming incluído) terminou de facto.
    const inputAtivo = await campoInput.isEnabled();
    if (inputAtivo && Date.now() - inicio > 2000) break;

    await page.waitForTimeout(2000);
}

console.log('Amostras ao longo do tempo (prova de streaming, não tudo de uma vez):');
amostras.forEach((a) => console.log(`  t=${a.t}ms  tamanho=${a.tamanho}  "${a.texto}"`));

const textoFinal = await page.locator('.bg-gray-100').last().innerText();
console.log('\n[texto final completo]');
console.log(textoFinal);

await browser.close();
