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

/**
 * The page h1 is not hidden under the sticky navigation, no image is broken and
 * the page does not scroll sideways (phones included).
 */
export async function expectLayoutIntact(page: Page): Promise<void> {
    await page.evaluate(() => window.scrollTo(0, 0));
    const problems = await page.evaluate(() => {
        const found: string[] = [];
        const nav = document.querySelector('.site-nav')?.getBoundingClientRect();
        const h1 = document.querySelector('main h1')?.getBoundingClientRect();
        if (nav && h1 && h1.top < nav.bottom - 1) {
            found.push(`h1 under the navigation (h1 top ${h1.top}, nav bottom ${nav.bottom})`);
        }
        document.querySelectorAll('img').forEach((img) => {
            if (img.complete && img.naturalWidth === 0) {
                found.push(`broken image ${img.getAttribute('src')}`);
            }
        });
        const root = document.documentElement;
        if (root.scrollWidth > root.clientWidth + 1) {
            const sticksOut = (el: Element | null): boolean => el !== null && el.getBoundingClientRect().right > root.clientWidth + 1;
            // Report where the overflow starts: elements beyond the edge whose parent is not,
            // plus absolutely positioned ones (they escape a scrolling parent).
            const escapes = (el: Element): boolean => ['absolute', 'fixed'].includes(getComputedStyle(el).position);
            const wide = [...document.querySelectorAll('body *')]
                .filter((el) => sticksOut(el) && (escapes(el) || !sticksOut(el.parentElement)))
                .slice(0, 5)
                .map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
            found.push(`horizontal scroll (${root.scrollWidth} > ${root.clientWidth}): ${wide.join(', ')}`);
        }
        return found;
    });
    expect(problems).toEqual([]);
}
