import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, type APIRequestContext, type Locator, type Page, type TestInfo } from '@playwright/test';

/** Set by `dev.sh validate video` (see playwright.config.ts). */
const RECORDING = process.env.VALIDATE_VIDEO === '1';

/** Name of the flow's video, in Portuguese (validate.mjs: videos/01-painel-e-produto.webm). */
export function video(name: string): { annotation: { type: string; description: string } } {
    return { annotation: { type: 'video', description: name } };
}

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot: e2e/screenshots or, with `dev.sh validate`, the local report
 * (SHOTS_DIR = validacao/<data>/screenshots). With REVIEW_DIR (CI), also a small JPEG
 * copy, printed into the job log for review.
 *
 * Every screen captured is also checked for accessibility, in the state it is in (errors
 * on display included). `audit: false` is for pages of other applications (Mailpit).
 */
export async function shot(page: Page, info: TestInfo, name: string, { audit = true } = {}): Promise<void> {
    // A full-page capture and the audit would make the video jump: the screen only holds still.
    if (RECORDING) return page.waitForTimeout(1_500);
    const file = `${info.project.name}-${name}`;
    await page.screenshot({ path: `${process.env.SHOTS_DIR ?? 'screenshots'}/${file}.png`, fullPage: true });
    if (process.env.REVIEW_DIR) {
        await page.screenshot({ path: `${process.env.REVIEW_DIR}/${file}.jpg`, fullPage: true, type: 'jpeg', quality: 45 });
    }
    if (audit) await expectAccessible(page, name);
}

/**
 * No WCAG 2.1 A/AA violation that axe-core can detect: contrast, labels, landmarks, ARIA.
 * Soft, so that one run reports the problems of every screen instead of only the first.
 */
export async function expectAccessible(page: Page, screen: string): Promise<void> {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    const problems = violations.flatMap(({ id, impact, nodes }) =>
        nodes.map((node) => `${id} (${impact}) ${node.target.join(' ')}: ${node.any[0]?.message ?? node.failureSummary}`),
    );
    expect.soft(problems, `accessibility of ${screen}`).toEqual([]);
}

/** The field is marked as invalid, has the focus and announces this message. */
export async function expectFocusedError(field: Locator, message: string | RegExp): Promise<void> {
    await expect(field).toBeFocused();
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveAccessibleDescription(message);
}

/** The field is no longer announced, or shown, as having an error. */
export async function expectNoError(field: Locator): Promise<void> {
    await expect(field).not.toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveAccessibleDescription('');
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

/**
 * Makes sure a seeded product can still be bought, editing its stock in the back office
 * when it is low: each run buys some, and a local database keeps what earlier runs sold.
 * Needs an admin signed in.
 */
export async function ensureStock(page: Page, sku: string, minimum: number, restockTo = 40): Promise<void> {
    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: sku, exact: true }) });
    const stock = async (): Promise<number> => {
        await page.goto('/admin/produtos');
        await page.getByLabel('Buscar produtos').fill(sku);
        await expect(page.locator('.admin-table tbody tr')).toHaveCount(1);
        await expect(row).toBeVisible();
        return Number(await row.locator('td').nth(4).innerText());
    };
    if ((await stock()) >= minimum) return;

    await row.getByRole('link', { name: 'Editar' }).click();
    await page.getByLabel('Estoque').fill(String(restockTo));
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expect(page).toHaveURL(/\/admin\/produtos$/);
    expect(await stock()).toBe(restockTo);
}

// Mailpit of the compose stack (MAILPIT_PORT in .env); the queue worker delivers the e-mails there.
export const MAILPIT = process.env.MAILPIT_URL ?? 'http://localhost:8075';

export type MailpitMessage = { ID: string; Subject: string };

/** Waits for the queue worker to deliver a message matching the Mailpit search query. */
export async function waitForMail(request: APIRequestContext, query: string): Promise<MailpitMessage> {
    let found: MailpitMessage | undefined;
    await expect
        .poll(
            async () => {
                const response = await request.get(`${MAILPIT}/api/v1/search`, { params: { query } });
                const body = (await response.json()) as { messages?: MailpitMessage[] };
                found = body.messages?.[0];
                return found !== undefined;
            },
            { timeout: 30_000, message: `e-mail "${query}" in Mailpit` },
        )
        .toBe(true);
    return found as MailpitMessage;
}

/**
 * The e-mail as the customer sees it, signed by the store. Not checked for accessibility:
 * the frame around the message is Mailpit's, not ours.
 */
export async function shotOfMail(page: Page, info: TestInfo, message: MailpitMessage, name: string): Promise<void> {
    const mail = await page.context().newPage();
    await mail.goto(`${MAILPIT}/view/${message.ID}.html`);
    await expect(mail.locator('body')).toContainText('Furniture');
    await expect(mail.locator('body')).toContainText('Todos os direitos reservados.');
    await expect(mail.locator('body')).not.toContainText('Laravel');
    await shot(mail, info, name, { audit: false });
    await mail.close();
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
