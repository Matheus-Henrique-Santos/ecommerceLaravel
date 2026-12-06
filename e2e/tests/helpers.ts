import { execFileSync } from 'node:child_process';
import { expect, type Page, type TestInfo } from '@playwright/test';

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot kept as a CI artifact (e2e/screenshots), plus a small JPEG
 * copy (e2e/screenshots/review) that the CI also prints into the job log for review.
 */
export async function shot(page: Page, info: TestInfo, name: string): Promise<void> {
    const file = `${info.project.name}-${name}`;
    await page.screenshot({ path: `screenshots/${file}.png`, fullPage: true });
    await page.screenshot({ path: `screenshots/review/${file}.jpg`, fullPage: true, type: 'jpeg', quality: 45 });
}

export async function signIn(page: Page, login: string, password: string): Promise<void> {
    await page.goto('/entrar');
    await page.getByLabel('Usuário ou e-mail').fill(login);
    await page.getByLabel('Senha').fill(password);
    await page.getByRole('button', { name: 'Entrar' }).click();
}

/** Runs an artisan command inside the app container of the compose stack. */
export function artisan(...args: string[]): string {
    return execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', ...args], {
        cwd: '..',
        encoding: 'utf8',
    });
}

export function uniqueSuffix(): string {
    return `${Date.now().toString(36)}${Math.floor(Math.random() * 1000)}`;
}

export async function expectNoServerError(page: Page): Promise<void> {
    await expect(page.locator('body')).not.toContainText('Server Error');
}
