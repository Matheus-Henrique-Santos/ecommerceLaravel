import { expect, test, type APIRequestContext } from '@playwright/test';
import { expectFocusedError, expectLayoutIntact, expectNoServerError, shot, uniqueSuffix } from './helpers';

// Mailpit of the compose stack (MAILPIT_PORT in .env); the queue worker delivers the e-mails there.
const MAILPIT = process.env.MAILPIT_URL ?? 'http://localhost:8075';

type MailpitMessage = { ID: string; Subject: string };

/** Waits for the queue worker to deliver a message matching the Mailpit search query. */
async function waitForMail(request: APIRequestContext, query: string): Promise<MailpitMessage> {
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

test.describe.configure({ mode: 'serial' });

test('about page explains the store and the footer help links jump to its sections', async ({ page }, info) => {
    await page.goto('/sobre-nos');
    await expect(page.getByRole('heading', { level: 1, name: 'Sobre a Furniture' })).toBeVisible();
    await expect(page.getByRole('main')).toContainText('loja de demonstração');
    await expectLayoutIntact(page);
    await shot(page, info, '20-about');

    await page.goto('/shop');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Trocas e devoluções' }).click();
    await expect(page).toHaveURL(/\/sobre-nos#trocas$/);
    await expect(page.getByRole('heading', { name: 'Trocas e devoluções' })).toBeInViewport();
});

test('a visitor subscribes to the newsletter in the footer and unsubscribes from the e-mail link', async ({ page, request }, info) => {
    const email = `newsletter-${uniqueSuffix()}@example.com`;
    const field = page.getByLabel('Seu e-mail para a newsletter');

    await page.goto('/shop');
    await field.fill('sem-arroba');
    await page.getByRole('button', { name: 'Assinar' }).click();
    await expect(page.getByText('Digite um e-mail válido, como nome@exemplo.com.')).toBeVisible();
    await expectFocusedError(field, 'Digite um e-mail válido, como nome@exemplo.com.');
    await expect(page).toHaveURL(/\/shop#newsletter$/);

    await field.fill(email);
    await page.getByRole('button', { name: 'Assinar' }).click();
    await expect(page.getByRole('status')).toContainText('Inscrição feita!');
    await expectNoServerError(page);
    await shot(page, info, '21-newsletter-subscribed');

    const message = await waitForMail(request, `to:"${email}" subject:"newsletter"`);
    expect(message.Subject).toBe('Inscrição na newsletter confirmada');
    const html = (await (await request.get(`${MAILPIT}/api/v1/message/${message.ID}`)).json()).HTML as string;
    const link = html.match(/href="([^"]*\/newsletter\/cancelar\/[^"]+)"/)?.[1];
    expect(link, 'unsubscribe link in the e-mail').toBeTruthy();

    await page.goto(new URL(link!.replaceAll('&amp;', '&')).pathname);
    await expect(page.getByText(email)).toBeVisible();
    await page.getByRole('button', { name: 'Cancelar inscrição' }).click();
    await expect(page.getByRole('status')).toContainText('não vai mais receber a newsletter');
    await shot(page, info, '22-newsletter-unsubscribed');
});

test('the contact form validates in Portuguese and e-mails the store team', async ({ page, request }, info) => {
    const name = `Visitante ${uniqueSuffix()}`;

    await page.goto('/contato');
    await expect(page.getByRole('heading', { level: 1, name: 'Fale com a gente' })).toBeVisible();
    await expectLayoutIntact(page);
    await page.getByRole('button', { name: 'Enviar mensagem' }).click();
    await expect(page.getByText('Informe seu nome.')).toBeVisible();
    await expect(page.getByText('Escreva sua mensagem.')).toBeVisible();
    await expectFocusedError(page.getByLabel('Nome'), 'Informe seu nome.');
    await shot(page, info, '23-contact-errors');

    await page.getByLabel('Nome').fill(name);
    await page.getByLabel('E-mail', { exact: true }).fill('visitante@example.com');
    await page.getByLabel('Assunto').selectOption({ label: 'Trocas e devoluções' });
    await page.getByLabel('Mensagem', { exact: true }).fill('Gostaria de trocar a cor do sofá que comprei.');
    await page.getByRole('button', { name: 'Enviar mensagem' }).click();
    await expect(page.getByRole('status')).toContainText('Mensagem enviada!');
    await shot(page, info, '24-contact-sent');

    const message = await waitForMail(request, `subject:"${name}"`);
    expect(message.Subject).toBe(`[Contato] Trocas e devoluções — ${name}`);
});

test('unknown pages show the store 404 with a way back to the catalog', async ({ page }, info) => {
    const response = await page.goto('/pagina-que-nao-existe');
    expect(response?.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Página não encontrada' })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '25-not-found');

    await page.getByRole('link', { name: 'Ver todos os produtos' }).click();
    await expect(page).toHaveURL(/\/shop$/);
});

test('about, contact, footer and 404 fit a phone @mobile', async ({ page }, info) => {
    for (const [path, heading, name] of [
        ['/sobre-nos', 'Sobre a Furniture', 'about'],
        ['/contato', 'Fale com a gente', 'contact'],
        ['/pagina-que-nao-existe', 'Página não encontrada', 'not-found'],
    ]) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1, name: heading })).toBeVisible();
        await expectLayoutIntact(page);
        await shot(page, info, `26-${name}`);
    }
});

test('cart lines become cards on a phone, with quantity and remove in reach @mobile', async ({ page }, info) => {
    await page.goto('/produto/smartphone-lite-64-gb');
    await page.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
    await expect(page.getByRole('status')).toContainText(/carrinho/i);

    await page.goto('/cart');
    const line = page.locator('.cart-table tbody tr', { hasText: 'Smartphone Lite 64 GB' });
    await expect(line).toHaveCSS('display', 'grid');
    await expect(page.locator('.cart-table thead')).toHaveCSS('position', 'absolute');
    await expectLayoutIntact(page);

    const quantity = line.getByRole('spinbutton', { name: 'Quantidade de Smartphone Lite 64 GB' });
    await quantity.fill('3');
    await quantity.blur();
    await expect(line.locator('.cart-subtotal')).toContainText('2.999,70');
    await shot(page, info, '27-cart-cards');

    const remove = line.getByRole('button', { name: 'Remover Smartphone Lite 64 GB' });
    expect((await remove.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    expect((await quantity.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    await remove.click();
    await expect(line).toHaveCount(0);
});
