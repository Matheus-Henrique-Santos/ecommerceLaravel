import { expect, test, type Dialog } from '@playwright/test';
import { artisan, DEV_LOGIN, ensureStock, expectFocusedError, expectLayoutIntact, expectNoError, expectNoServerError, shot, shotOfMail, signIn, uniqueSuffix, waitForMail, video } from './helpers';

test.describe.configure({ mode: 'serial' });

test('the development login opens the back office and an admin creates and removes a product', video('painel-e-produto'), async ({ page }, info) => {
    await signIn(page, DEV_LOGIN.username, DEV_LOGIN.password);
    await expect(page).toHaveURL(/\/admin$/);
    await expect(page.getByRole('heading', { name: 'Painel administrativo' })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '01-admin-dashboard');

    await page.getByRole('link', { name: 'Gerenciar produtos' }).click();
    await expect(page.getByRole('heading', { name: 'Produtos', exact: true })).toBeVisible();
    const row = page.locator('.admin-table tbody tr').first();
    // Both measured in one step: between two, a late image above could move the row.
    const offset = await row.evaluate((tr) => {
        const middle = (selector: string): number => {
            const box = tr.querySelector(selector)?.getBoundingClientRect();
            return box === undefined ? NaN : box.y + box.height / 2;
        };
        return Math.abs(middle('.admin-actions a') - middle('.admin-status'));
    });
    expect(offset).toBeLessThan(3);
    await shot(page, info, '02-admin-products');

    const sku = `E2E-${uniqueSuffix()}`.toUpperCase().slice(0, 20);
    await page.goto('/admin/produtos/novo');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expectFocusedError(page.getByLabel('Nome'), 'O campo nome é obrigatório.');
    await shot(page, info, '02b-admin-product-errors');
    await page.getByLabel('Nome').fill(`Cadeira Ergonômica ${sku}`);
    await page.getByLabel('Nome').press('Tab');
    await expectNoError(page.getByLabel('Nome'));
    await expect(page.getByLabel('SKU')).toHaveAccessibleDescription('O campo SKU é obrigatório.');
    const category = page.getByLabel('Categoria');
    const firstCategory = await category.locator('option').nth(1).getAttribute('value');
    await category.selectOption(firstCategory ?? '');
    await page.getByLabel('SKU').fill(sku);
    await page.getByLabel('Preço (R$)').fill('1.299,90');
    await page.getByLabel('Estoque').fill('7');
    await page.getByLabel('Descrição').fill('Criada pelo teste de ponta a ponta.');
    await shot(page, info, '03-admin-product-form');
    await page.getByRole('button', { name: 'Salvar' }).click();

    await expect(page).toHaveURL(/\/admin\/produtos$/);
    const created = page.getByRole('row').filter({ hasText: sku });
    await expect(created).toBeVisible();
    await expectNoServerError(page);

    // Removed again, so that repeated runs do not fill the storefront with test products.
    page.once('dialog', (dialog) => void dialog.accept());
    await created.getByRole('button', { name: 'Remover' }).click();
    await expect(created).toHaveCount(0);

    // The next flows buy this one.
    await ensureStock(page, 'CEL-LIT-064', 12);
});

test('a visitor signs up, buys with a coupon and sees the payment approved', video('compra-com-cupom'), async ({ page }, info) => {
    await page.goto('/');
    await expectNoServerError(page);
    const columns = await page.locator('.section-product-main .catalog-grid').evaluate((grid) =>
        getComputedStyle(grid).gridTemplateColumns.split(' ').length,
    );
    expect(columns).toBeGreaterThan(1);
    await shot(page, info, '04-home');

    await page.goto('/shop');
    await expect(page.locator('a[href*="/produto/"]').first()).toBeVisible();
    await shot(page, info, '05-shop');

    await page.goto('/produto/smartphone-lite-64-gb');
    await expect(page.getByRole('heading', { name: 'Smartphone Lite 64 GB' })).toBeVisible();
    await expectLayoutIntact(page);
    await page.getByLabel('Quantidade').fill('2');
    await page.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
    await expect(page.getByRole('status')).toContainText(/carrinho/i);
    await shot(page, info, '06-product');

    await page.goto('/cart');
    await expect(page.getByRole('link', { name: 'Smartphone Lite 64 GB', exact: true }).first()).toBeVisible();
    await shot(page, info, '07-cart');

    // Checkout needs an account: the guest cart is kept through sign up.
    await page.goto('/cadastro');
    const email = `cliente-${uniqueSuffix()}@example.com`;
    await page.getByLabel('Nome').fill('Cliente E2E');
    await page.getByLabel('E-mail', { exact: true }).fill(email);
    await page.getByLabel('Senha', { exact: true }).fill('SenhaForte123');
    await page.getByLabel(/Confirm/).fill('SenhaForte123');
    await page.getByRole('button', { name: 'Cadastrar' }).click();
    await expect(page).toHaveURL(/\/$/);

    await page.goto('/cart');
    await expect(page.getByRole('link', { name: 'Smartphone Lite 64 GB', exact: true }).first()).toBeVisible();
    await page.getByRole('link', { name: 'Finalizar compra' }).click();
    await expect(page).toHaveURL(/\/checkout$/);

    await page.getByLabel('Cupom de desconto').fill('BEMVINDO10');
    await page.getByRole('button', { name: 'Aplicar' }).click();
    await expect(page.getByText('Desconto', { exact: true })).toBeVisible();

    // Refused: the focus goes to the first field to fix, and each error is tied to its field.
    const confirm = page.getByRole('button', { name: 'Confirmar pedido' });
    await confirm.focus();
    await page.keyboard.press('Enter');
    await expectFocusedError(page.getByLabel('CEP'), 'O campo CEP é obrigatório.');
    await expect(page.getByLabel('Cidade')).toHaveAccessibleDescription('O campo cidade é obrigatório.');
    await shot(page, info, '07b-checkout-errors');

    // The message stays while the value is still wrong and goes away once it is right, also
    // after another action of the page (the coupon) brings the form back from the server.
    const zipCode = page.getByLabel('CEP');
    await zipCode.fill('01310');
    await zipCode.press('Tab');
    await expect(zipCode).toHaveAccessibleDescription('O campo CEP é obrigatório.');
    await zipCode.fill('01310-100');
    await zipCode.press('Tab');
    await expectNoError(zipCode);
    await page.getByRole('button', { name: 'Remover' }).click();
    await page.getByLabel('Cupom de desconto').fill('BEMVINDO10');
    await page.getByRole('button', { name: 'Aplicar' }).click();
    await expect(page.getByText('Desconto', { exact: true })).toBeVisible();
    await expectNoError(zipCode);
    await expect(page.getByLabel('Cidade')).toHaveAccessibleDescription('O campo cidade é obrigatório.');
    await shot(page, info, '07c-checkout-partly-fixed');
    await page.getByLabel('Estado').selectOption('SP');
    await page.getByLabel('Endereço').fill('Avenida Paulista');
    await page.getByLabel('Número').fill('1000');
    await page.getByLabel('Bairro').fill('Bela Vista');
    await page.getByLabel('Cidade').fill('São Paulo');
    await shot(page, info, '08-checkout');
    await confirm.click();

    await expect(page).toHaveURL(/\/pedidos\//);
    const heading = page.getByRole('heading', { name: /^Pedido / });
    await expect(heading).toBeVisible();
    await expect(page.getByText('Aguardando pagamento').first()).toBeVisible();
    await shot(page, info, '09-order-placed');

    const number = ((await heading.textContent()) ?? '').replace('Pedido', '').trim();
    expect(number).not.toBe('');

    // Signed webhook through the real endpoint, processed by the queue worker.
    artisan('payments:simulate', number);
    await expect(async () => {
        await page.reload();
        await expect(page.getByText('Pago', { exact: true }).first()).toBeVisible({ timeout: 1_000 });
    }).toPass({ timeout: 30_000 });
    await expect(page.getByText('Aprovado').first()).toBeVisible();
    await shot(page, info, '10-order-paid');

    await page.goto('/pedidos');
    await expect(page.getByRole('link', { name: number })).toBeVisible();
    await shot(page, info, '11-my-orders');
});

test('the back office ships, delivers, returns, cancels and refunds orders', video('pedidos-no-painel'), async ({ page, request }, info) => {
    const paidOrder = async (units = 1): Promise<string> => {
        await signIn(page, 'cliente@example.com', 'password');
        await page.goto('/produto/smartphone-lite-64-gb');
        await page.getByLabel('Quantidade').fill(String(units));
        await page.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
        await expect(page.getByRole('status')).toContainText(/carrinho/i);
        await page.goto('/checkout');
        await page.getByLabel('CEP').fill('01310-100');
        await page.getByLabel('Estado').selectOption('SP');
        await page.getByLabel('Endereço').fill('Avenida Paulista');
        await page.getByLabel('Número').fill('1000');
        await page.getByLabel('Bairro').fill('Bela Vista');
        await page.getByLabel('Cidade').fill('São Paulo');
        await page.getByRole('button', { name: 'Confirmar pedido' }).click();
        await expect(page).toHaveURL(/\/pedidos\//);
        const number = page.url().split('/').pop() ?? '';
        artisan('payments:simulate', number);
        await expect(async () => {
            await page.reload();
            await expect(page.getByText('Pago', { exact: true }).first()).toBeVisible({ timeout: 1_000 });
        }).toPass({ timeout: 30_000 });
        await page.getByRole('button', { name: 'Sair' }).click();
        return number;
    };
    const open = async (number: string): Promise<void> => {
        await page.goto('/admin/pedidos?situacao=paid');
        await page.getByLabel('Buscar pedidos').fill(number);
        await expect(page.locator('.cart-table tbody tr')).toHaveCount(1);
        await page.getByRole('link', { name: number }).click();
        await expect(page.getByRole('heading', { name: `Pedido ${number}` })).toBeVisible();
    };

    const shipped = await paidOrder(2);
    const refunded = await paidOrder();

    await signIn(page, DEV_LOGIN.username, DEV_LOGIN.password);
    await page.getByRole('link', { name: 'Gerenciar pedidos' }).click();
    await expect(page.getByRole('heading', { name: 'Pedidos', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: shipped })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '11b-admin-orders');

    await open(shipped);
    await shot(page, info, '11c-admin-order-paid');
    await page.getByLabel('Código de rastreio').fill('AA12345678');
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Marcar como enviado' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Pedido marcado como enviado.' })).toBeFocused();
    // Fixing the code does not ask anything: an unexpected dialog is dismissed and would block it.
    await page.getByLabel('Código de rastreio').fill('AA123456785BR');
    await page.getByRole('button', { name: 'Salvar código' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Código de rastreio atualizado.' })).toBeFocused();
    await shot(page, info, '11c2-admin-order-shipped');
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Marcar como entregue' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Entrega registrada.' })).toBeFocused();
    await expect(page.getByText('AA123456785BR')).toBeVisible();
    await shot(page, info, '11d-admin-order-delivered');
    // Without a reason the form is refused before any confirmation is asked.
    const asked: string[] = [];
    const unexpected = (dialog: Dialog) => {
        asked.push(dialog.message());
        void dialog.dismiss();
    };
    page.on('dialog', unexpected);
    const reason = page.getByLabel('Motivo da devolução');
    await page.getByRole('button', { name: 'Registrar devolução' }).click();
    await expect(reason).toHaveAttribute('aria-invalid', 'true');
    await expect(reason).toHaveAccessibleDescription('O campo motivo da devolução é obrigatório.');
    page.off('dialog', unexpected);
    expect(asked).toEqual([]);
    // One of the two units comes back first: the order is returned in part and stays open.
    await reason.fill('Cliente devolveu uma unidade');
    const units = page.locator('.return-line input[type="number"]');
    await expect(units).toHaveValue('2');
    await units.fill('1');
    const partialConfirmation = page.waitForEvent('dialog');
    await page.getByRole('button', { name: 'Registrar devolução' }).click();
    await (await partialConfirmation).accept();
    await expect(page.getByRole('status').filter({ hasText: 'Devolução registrada.' })).toBeFocused();
    await expect(page.getByText('Devolvido em parte', { exact: true })).toBeVisible();
    await expect(page.getByText(/^1 × .+ — voltou ao estoque$/)).toBeVisible();
    await expect(units).toHaveValue('1');
    await expect(page.getByText('de 1 que resta')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Registrar reembolso feito' })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '11d1-admin-order-partially-returned');

    await reason.fill('Cliente desistiu da compra');
    const confirmation = page.waitForEvent('dialog');
    await page.getByRole('button', { name: 'Registrar devolução' }).click();
    const dialog = await confirmation;
    expect(dialog.message()).toContain(`Registrar a devolução do pedido ${shipped}?`);
    await dialog.accept();
    await expect(page.getByRole('status').filter({ hasText: 'Devolução registrada.' })).toBeFocused();
    await expect(reason).toHaveCount(0);
    await expect(page.getByText(/Devolvido em \d/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Registrar reembolso feito' })).toBeVisible();
    await shot(page, info, '11d2-admin-order-returned');

    await open(refunded);
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Cancelar pedido' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Pedido cancelado.' })).toBeFocused();
    await shot(page, info, '11e-admin-order-refund');
    // Asked with the amount, and only after it is valid: an empty amount shows the error and asks nothing.
    const amount = page.getByLabel('Valor devolvido');
    const received = await amount.inputValue();
    await amount.fill('');
    page.on('dialog', unexpected);
    await page.getByRole('button', { name: 'Registrar reembolso feito' }).click();
    await expect(amount).toHaveAttribute('aria-invalid', 'true');
    page.off('dialog', unexpected);
    expect(asked).toEqual([]);
    await amount.fill(received);
    const refundConfirmation = page.waitForEvent('dialog');
    await page.getByRole('button', { name: 'Registrar reembolso feito' }).click();
    const refundDialog = await refundConfirmation;
    expect(refundDialog.message()).toBe(`Confirmar que R$ ${received} já foi devolvido ao cliente? Não dá para desfazer.`);
    await refundDialog.accept();
    await expect(page.getByRole('status').filter({ hasText: 'Reembolso registrado.' })).toBeFocused();
    await expect(page.getByText(/Reembolsado em \d/)).toBeVisible();

    // The customer is told by e-mail and sees the return on the order page.
    await shotOfMail(page, info, await waitForMail(request, `subject:"Devolução do pedido ${shipped} registrada"`), '11d3-mail-order-returned');
    await page.getByRole('button', { name: 'Sair' }).click();
    await signIn(page, 'cliente@example.com', 'password');
    await page.goto(`/pedidos/${shipped}`);
    await expect(page.getByText('Devolvido', { exact: true }).first()).toBeVisible();
    await expect(page.getByText(/Devolvido em \d{2}\/\d{2}\/\d{4}/)).toBeVisible();
    await expect(page.getByText(/O valor dos itens devolvidos \(R\$ [\d.]+,\d{2}\) será devolvido/)).toBeVisible();
    await expect(page.getByText('2 (2 devolvidas)')).toBeVisible();
    // Returned in two parts: each return is listed to the customer, nothing is left with them.
    await expect(page.getByRole('heading', { name: 'Devoluções' })).toBeVisible();
    await expect(page.locator('.order-returns > ol > li')).toHaveCount(2);
    await expect(page.locator('.order-returns').getByText(/^1 × /)).toHaveCount(2);
    await expect(page.getByText(/Ainda com você/)).toHaveCount(0);
    await expect(page.getByText('Recebido — será reembolsado')).toBeVisible();
    await expect(page.getByText('Aprovado', { exact: true })).toHaveCount(0);
    await expectNoServerError(page);
    await shot(page, info, '11d4-customer-order-returned');
});

test('an admin handles categories and coupons and writes the newsletter', video('categorias-cupons-e-newsletter'), async ({ page, request }, info) => {
    const suffix = uniqueSuffix().toUpperCase();
    const done = (text: string) => page.getByRole('status').filter({ hasText: text });
    const accept = () => page.once('dialog', (dialog) => void dialog.accept());

    await signIn(page, DEV_LOGIN.username, DEV_LOGIN.password);
    await page.getByRole('link', { name: 'Categorias' }).click();
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expectFocusedError(page.getByLabel('Nome', { exact: true }), 'O campo nome é obrigatório.');
    await page.getByLabel('Nome', { exact: true }).fill(`Categoria ${suffix}`);
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expect(done('criada.')).toBeFocused();
    await expectLayoutIntact(page);
    await shot(page, info, '11f-admin-categories');

    await page.goto('/admin/produtos/novo');
    await expect(page.getByLabel('Categoria').locator('option', { hasText: suffix })).toHaveCount(1);

    await page.goto('/admin/categorias');
    accept();
    await page.getByRole('button', { name: `Remover Categoria ${suffix}` }).click();
    await expect(done('removida.')).toBeFocused();

    await page.goto('/admin/cupons');
    await page.getByLabel('Código').fill(`e2e-${suffix}`);
    await page.getByLabel('Desconto (%)').fill('120');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expectFocusedError(page.getByLabel('Desconto (%)'), 'Informe um percentual inteiro de 1 a 100.');
    await shot(page, info, '11g-admin-coupon-error');
    await page.getByLabel('Tipo').selectOption('fixed');
    await expect(page.getByLabel('Desconto (R$)')).toBeVisible();
    await page.getByLabel('Desconto (R$)').fill('50,00');
    await page.getByLabel('Último dia').fill('2030-12-31');
    await page.getByRole('button', { name: 'Salvar' }).click();
    await expect(done(`Cupom E2E-${suffix} criado.`)).toBeFocused();
    await expect(page.getByRole('row').filter({ hasText: `E2E-${suffix}` })).toContainText('até 31/12/2030');
    await expectLayoutIntact(page);
    await shot(page, info, '11h-admin-coupons');
    accept();
    await page.getByRole('button', { name: `Remover E2E-${suffix}` }).click();
    await expect(done('removido.')).toBeFocused();

    // The newsletter only as far as the test copy: the real one goes out at most once a week.
    await page.goto('/admin');
    await page.getByRole('main').getByRole('link', { name: 'Newsletter' }).click();
    await page.getByRole('button', { name: 'Enviar teste para mim' }).click();
    await expectFocusedError(page.getByLabel('Assunto'), 'O campo assunto é obrigatório.');
    await page.getByLabel('Assunto').fill(`Ofertas ${suffix}`);
    await page.getByLabel('Texto').fill('Chegaram **sofás novos**, com frete por nossa conta nesta semana.');
    await page.getByRole('button', { name: 'Enviar teste para mim' }).click();
    await expect(done('Teste enviado para')).toBeFocused();
    // The same answer again takes the focus again.
    await page.getByRole('button', { name: 'Enviar teste para mim' }).click();
    await expect(done('Teste enviado para')).toBeFocused();
    await expectLayoutIntact(page);
    await shot(page, info, '11i-admin-newsletter');
    await shotOfMail(page, info, await waitForMail(request, `subject:"Ofertas ${suffix}"`), '11j-mail-newsletter');

    // What was written survives a reload (or an expired session).
    await page.reload();
    await expect(page.getByLabel('Assunto')).toHaveValue(`Ofertas ${suffix}`);
    await expect(page.getByLabel('Texto')).toHaveValue(/sofás novos/);

    // Enter in the subject sends nothing: the newsletter goes only by the button, with the confirmation.
    let dialogs = 0;
    page.on('dialog', (dialog) => {
        dialogs += 1;
        void dialog.dismiss();
    });
    await page.getByLabel('Assunto').press('Enter');
    await page.waitForTimeout(500);
    expect(dialogs, 'Enter in the subject asked to send the newsletter').toBe(0);

    // A 419 (session gone, or the page older than the deploy): Portuguese, not Livewire's English dialog.
    // Laravel 13 lets a same-origin request without a session through, so the answer is simulated.
    await page.route(/\/livewire[^/]*\/update/, (route) => route.fulfill({ status: 419, body: '' }));
    await page.getByRole('button', { name: 'Enviar teste para mim' }).click();
    const expired = page.getByRole('alert').filter({ hasText: 'Esta página expirou.' });
    await expect(expired).toBeVisible();
    await expect(expired.getByRole('button', { name: 'Recarregar' })).toBeFocused();
    expect(dialogs, 'Livewire showed its own dialog for the 419').toBe(0);
    await shot(page, info, '11k-session-expired');
    await page.unroute(/\/livewire[^/]*\/update/);
    await expired.getByRole('button', { name: 'Recarregar' }).click();
    await expect(expired).toBeHidden();
});

test('wrong password is refused with a message next to the field', video('login-recusado'), async ({ page }, info) => {
    await signIn(page, DEV_LOGIN.username, 'errada');
    await expect(page).toHaveURL(/\/entrar$/);
    await expectFocusedError(page.getByLabel('Usuário ou e-mail'), 'Usuário, e-mail ou senha incorretos.');
    await shot(page, info, '12-login-error');
});

test('API answers the catalog and refuses orders without a token', async ({ request }) => {
    const products = await request.get('/api/v1/products');
    expect(products.ok()).toBeTruthy();
    expect((await products.json()).data.length).toBeGreaterThan(0);

    const orders = await request.get('/api/v1/orders', { headers: { Accept: 'application/json' } });
    expect(orders.status()).toBe(401);

    const token = await request.post('/api/v1/auth/tokens', {
        data: { email: 'cliente@example.com', password: 'password', device_name: 'e2e' },
    });
    expect(token.ok()).toBeTruthy();
    const { token: bearer } = await token.json();

    const mine = await request.get('/api/v1/orders', { headers: { Authorization: `Bearer ${bearer}`, Accept: 'application/json' } });
    expect(mine.ok()).toBeTruthy();
});

test('storefront, cart and back office on a phone @mobile', video('loja-e-painel-no-celular'), async ({ page }, info) => {
    await page.goto('/');
    await expectLayoutIntact(page);
    // Category blocks are clipped (not scrolled) when wider than the screen, so check each one fits.
    const offscreen = await page.locator('.section-img-bloco').evaluateAll((blocks) =>
        blocks.filter((b) => b.getBoundingClientRect().left < 0 || b.getBoundingClientRect().right > document.documentElement.clientWidth).length,
    );
    expect(offscreen).toBe(0);
    await shot(page, info, '12b-home');

    await page.goto('/shop');
    await expect(page.locator('a[href*="/produto/"]').first()).toBeVisible();
    await shot(page, info, '13-shop');

    await page.locator('a[href*="/produto/smartphone-lite"]').first().click(); // the newest one is sold out
    await expectLayoutIntact(page);
    await page.getByRole('button', { name: 'Adicionar ao carrinho' }).click();
    await expect(page.getByRole('status')).toContainText(/carrinho/i);
    await shot(page, info, '14-product');

    await page.goto('/cart');
    await expectLayoutIntact(page);
    const badge = page.locator('.cart-counter-badge');
    await expect(badge).toHaveText(/\d+/);
    await expect(badge).toHaveCSS('background-color', 'rgb(134, 100, 26)');
    await shot(page, info, '14b-cart');

    await signIn(page, DEV_LOGIN.username, DEV_LOGIN.password);
    await expect(page).toHaveURL(/\/admin$/);
    await page.goto('/admin/produtos');
    await expectLayoutIntact(page);
    await shot(page, info, '15-admin-products');

    await page.goto('/admin/pedidos');
    await expectLayoutIntact(page);
    await shot(page, info, '16-admin-orders');
    await page.locator('.cart-table tbody a').first().click();
    await expect(page.getByRole('heading', { name: 'Próximo passo' })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '17-admin-order');
    // One still waiting to be shipped, with its form.
    await page.goto('/admin/pedidos?situacao=paid');
    await page.locator('.cart-table tbody a').first().click();
    await expect(page.getByRole('button', { name: 'Marcar como enviado' })).toBeVisible();
    await expectLayoutIntact(page);
    await shot(page, info, '17b-admin-order-to-ship');

    await page.goto('/admin/newsletter');
    await expectLayoutIntact(page);
    const sendTest = page.getByRole('button', { name: 'Enviar teste para mim' });
    expect((await sendTest.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    await shot(page, info, '17c-admin-newsletter');

    await page.goto('/admin/cupons');
    await expectLayoutIntact(page);
    await shot(page, info, '18-admin-coupons');

    await page.goto('/admin/categorias');
    await expectLayoutIntact(page);
    await shot(page, info, '19-admin-categories');
});
