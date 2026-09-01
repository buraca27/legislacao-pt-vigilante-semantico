// Script pontual para tirar screenshots reais da app a correr na stack
// Docker Compose real, como prova visual do ciclo de verificação manual.
import { chromium } from '@playwright/test';
import fs from 'node:fs';

const email = process.argv[2];
const password = 'password123';

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

await page.goto('http://localhost:8080/login');
await page.getByLabel('Email').fill(email);
await page.getByLabel('Password').fill(password);
await page.getByRole('button', { name: 'Log in' }).click();
await page.waitForURL(/dashboard/);

fs.mkdirSync('storage/app/verificacao-manual', { recursive: true });

await page.screenshot({ path: 'storage/app/verificacao-manual/dashboard.png', fullPage: true });
console.log('[ok] screenshot do dashboard');

await page.goto('http://localhost:8080/legislacao');
await page.screenshot({ path: 'storage/app/verificacao-manual/legislacao.png', fullPage: true });
console.log('[ok] screenshot da lista de legislação');

await page.goto('http://localhost:8080/perfis-interesse');
await page.screenshot({ path: 'storage/app/verificacao-manual/perfis.png', fullPage: true });
console.log('[ok] screenshot dos perfis de interesse');

await browser.close();
