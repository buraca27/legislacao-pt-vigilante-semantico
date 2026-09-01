import { test, expect } from '@playwright/test';
import { execSync } from 'node:child_process';

/**
 * Fluxo principal exigido pela spec (checklist de testes obrigatórios):
 * "E2E: criar perfil -> publicação relevante entra -> notificação é
 * gerada (pode mockar a parte de email real)".
 *
 * A "publicação relevante" já está semeada em base de dados antes deste
 * teste correr (ver playwright.config.js -> webServer -> E2eDemoSeeder).
 * O motor de matching (F4) e a explicação (F5) correm a sério; só o envio
 * de email (F6) usa o driver 'array' em vez de SMTP real.
 */
test('criar perfil -> publicação relevante -> notificação aparece no dashboard', async ({ page }) => {
    const email = `e2e-${Date.now()}@example.com`;

    await page.goto('/register');
    await page.getByLabel('Name').fill('Utilizador E2E');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password123');
    await page.getByLabel('Confirm Password').fill('password123');
    await page.getByRole('button', { name: 'Register' }).click();

    await expect(page).toHaveURL(/dashboard/);

    await page.goto('/perfis-interesse');
    await page.getByLabel('Nome do perfil').fill('TVDE');
    await page
        .getByLabel('Descrição do interesse')
        .fill('Regulação da atividade de TVDE e transporte de passageiros em plataformas eletrónicas.');
    await page.getByRole('button', { name: /Criar perfil/ }).click();

    // A criação do perfil é síncrona (F3): ao voltar à lista, o perfil já
    // tem embedding gravado — não há estado "pendente" para esperar aqui.
    await expect(page.getByText(/perfil criado com sucesso/i)).toBeVisible();
    await expect(page.getByText('TVDE', { exact: true }).first()).toBeVisible();

    // O motor de matching noturno (F4/F5/F6) corre como job agendado, não
    // como reação a um pedido HTTP — disparamo-lo aqui tal como o
    // scheduler faria, contra a mesma base de dados do servidor E2E.
    execSync('php artisan legislacao:notificar-perfis', {
        cwd: process.cwd(),
        env: {
            ...process.env,
            DB_DATABASE: 'legislacao_pt_e2e',
            MAIL_MAILER: 'array',
        },
        stdio: 'pipe',
    });

    await page.goto('/dashboard');

    await expect(
        page.getByText('Decreto-Lei de demonstração E2E sobre TVDE'),
    ).toBeVisible();
    await expect(page.getByText('Similaridade 100%', { exact: false })).toBeVisible();
});
