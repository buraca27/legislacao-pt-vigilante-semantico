import { chromium } from '@playwright/test';

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

await page.goto('http://localhost:8080/');
await page.screenshot({ path: 'storage/app/verificacao-manual/homepage.png', fullPage: true });
console.log('[ok] screenshot da homepage (visitante)');

await browser.close();
