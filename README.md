# Ecommerce Laravel

[![CI](https://github.com/Matheus-Henrique-Santos/ecommerceLaravel/actions/workflows/ci.yml/badge.svg)](https://github.com/Matheus-Henrique-Santos/ecommerceLaravel/actions/workflows/ci.yml)

Loja virtual construída com Laravel e Livewire, pensada como um projeto de referência:
domínio de e-commerce completo (catálogo, carrinho, checkout, pagamento, cupons e API),
com arquitetura simples de manter, testes automatizados e pipeline de CI.

Todas as 12 entregas planejadas estão concluídas, cada uma com testes e CI verde.

**Destaques:** checkout transacional com lock pessimista de estoque e de cupom, webhooks de pagamento
autenticados por HMAC e idempotentes, eventos de domínio entregues só após o commit, API REST versionada
com contrato OpenAPI verificado por teste, ~370 testes Pest rodando contra PostgreSQL, Larastan nível 6
e ambiente Docker Compose validado no CI.

<p align="center">
  <img src="docs/images/vitrine.webp" alt="Página inicial da loja com destaque da coleção e categorias" width="49%">
  <img src="docs/images/catalogo.webp" alt="Catálogo com busca, filtro por categoria, ordenação e produto esgotado" width="49%">
</p>
<p align="center">
  <img src="docs/images/painel-pedido.webp" alt="Pedido pago no painel administrativo, com próximo passo de envio, entrega e pagamento" width="66%">
  <img src="docs/images/carrinho-celular.webp" alt="Carrinho no celular com quantidade, subtotal e finalizar compra" width="25%">
</p>
<p align="center"><sub>Telas reais do teste de ponta a ponta do CI, com dados fictícios.</sub></p>

## Arquitetura

```mermaid
flowchart LR
    subgraph Entrada
        W[Livewire / Blade<br>vitrine, carrinho, checkout, admin]
        A[API REST v1<br>Sanctum + API Resources]
        H[Webhook de pagamento<br>HMAC]
    end
    subgraph Domínio
        C[CartService]
        P[PlaceOrder / CancelOrder]
        G[PaymentGateway<br>drivers fake e boleto-api]
        N[HandlePaymentNotification]
    end
    subgraph Assíncrono
        Q[(fila database)]
        J[ProcessPaymentWebhook]
        E[Eventos OrderPlaced/Paid/Cancelled<br>→ e-mails em fila]
    end
    DB[(PostgreSQL)]

    W --> C --> P
    A --> P
    P --> G
    H --> Q --> J --> N --> P
    P -. after commit .-> E --> Q
    P --> DB
    N --> DB
```

- **Controllers e componentes finos:** HTTP, Livewire e API só validam entrada e chamam casos de uso
  (`PlaceOrder`, `CancelOrder`, `StartPayment`, `HandlePaymentNotification`, `CartService`), que
  concentram regras e transações. A mesma regra vale para a tela, a API e o webhook.
- **Fronteiras explícitas:** gateway de pagamento atrás de um contrato, stores de carrinho
  intercambiáveis, e-mails disparados por eventos de domínio (os casos de uso não conhecem e-mail).
- **Consistência primeiro:** dinheiro em centavos com value object imutável, locks em ordem fixa
  para evitar deadlock, snapshots no pedido, idempotência por índice único e efeitos colaterais só
  depois do commit.

## Stack

| Camada        | Tecnologia                         |
|---------------|------------------------------------|
| Linguagem     | PHP 8.3+                           |
| Framework     | Laravel 13                         |
| UI reativa    | Livewire + Blade                   |
| Banco         | PostgreSQL 16 (SQLite em memória nos testes locais) |
| API           | REST v1 com Laravel Sanctum (tokens Bearer) e OpenAPI 3.1 |
| Testes        | Pest (feature, unit e arquitetura) |
| Estilo        | Laravel Pint (preset `laravel`)    |
| Análise estática | Larastan (PHPStan) nível 6      |
| Ambiente      | Docker Compose (app, fila, PostgreSQL, Mailpit) |
| CI            | GitHub Actions                     |

## Rodar localmente (Windows ou WSL, um comando)

Pré-requisito: Docker Desktop (no Windows, com o backend WSL2) ou Docker Engine com o plugin Compose v2.

**WSL / Linux / macOS**

```bash
git clone https://github.com/Matheus-Henrique-Santos/ecommerceLaravel.git ~/projetos/ecommerceLaravel
cd ~/projetos/ecommerceLaravel
./dev.sh
```

**Windows (PowerShell)**

```powershell
git clone https://github.com/Matheus-Henrique-Santos/ecommerceLaravel.git
cd ecommerceLaravel
powershell -ExecutionPolicy Bypass -File .\dev.ps1
```

Funciona no Windows PowerShell 5.1 (o que vem no Windows 10/11) e no PowerShell 7.x — o CI roda o script e os testes dele nas duas versões num Windows de verdade (workflow `dev.ps1 no Windows`). `.\dev.ps1 Help` lista os comandos; sem o Docker Desktop instalado ou aberto, o script para com uma mensagem dizendo o que fazer. Nos exemplos com `curl`, use `curl.exe` no PowerShell: lá `curl` é apelido do `Invoke-WebRequest` e aceita outros parâmetros.

O script confere o Docker, cria o `.env`, recusa portas ocupadas com uma mensagem clara, sobe a stack,
migra, semeia e espera o healthcheck. No WSL, clone dentro do Linux (`~/...`), não em `/mnt/c`: fica bem mais rápido.

| O quê          | Endereço                    | Login                                                      |
|----------------|-----------------------------|------------------------------------------------------------|
| Loja e `/admin` | `http://localhost:8050`    | `Matheus` / `123` (admin, só em ambiente local)            |
| Contas demo    | `http://localhost:8050/entrar` | `admin@example.com` e `cliente@example.com` / `password` |
| E-mails        | `http://localhost:8075`     | Mailpit (confirmação, pagamento, newsletter, contato…)     |

| Comando (WSL)          | Windows                      | Faz                                                   |
|------------------------|------------------------------|-------------------------------------------------------|
| `./dev.sh`             | `.\dev.ps1`                  | sobe a stack (padrão)                                 |
| `./dev.sh validate`    | `.\dev.ps1 Validate`         | confere a loja num navegador de verdade ([detalhes](#validar-no-seu-pc)) |
| `./dev.sh status`      | `.\dev.ps1 -Acao Status`     | containers e se o app responde                        |
| `./dev.sh logs queue`  | `.\dev.ps1 -Acao Logs`       | acompanha os logs                                     |
| `./dev.sh down`        | `.\dev.ps1 -Acao Down`       | para a stack (o banco fica)                           |
| `./dev.sh reset`       | `.\dev.ps1 -Acao Reset`      | apaga o banco e recria os dados de exemplo (pede confirmação) |

| Serviço    | Função                                                                   |
|------------|--------------------------------------------------------------------------|
| `app`      | loja; roda migrations e seed na subida (o seed só cria o que falta: preço, estoque e exclusões feitos no admin sobrevivem ao restart) |
| `queue`    | `queue:work --queue=default,newsletter` processando webhooks e e-mails; só sobe com o app saudável  |
| `scheduler`| `schedule:work`: a cada 5 min cancela pedidos não pagos há mais de `PENDING_ORDER_TTL_MINUTES` (30) e devolve o estoque |
| `postgres` | PostgreSQL 16 com volume persistente (`127.0.0.1:5450`)                  |
| `mailpit`  | caixa de e-mails                                                         |

```bash
docker compose exec app php artisan payments:simulate <numero-do-pedido>   # aprova o pagamento
```

As portas (`APP_PORT`, `MAILPIT_PORT`, `DB_FORWARD_PORT` no `.env`) ficam só em `127.0.0.1` e não colidem
com os outros projetos do portfólio. O login `Matheus` / `123` é criado pelo `DevUserSeeder` apenas com
`APP_ENV=local` (ou `DEV_SEED_USER=true`) e nunca em produção; a regra de senha do cadastro continua valendo
para todos os outros usuários. A stack local usa uma `APP_KEY` fixa de desenvolvimento
definida no `compose.yaml` (assim `docker compose exec app php artisan ...` também funciona); fora dela,
defina `APP_KEY` no ambiente.

### Validar no seu PC

Um comando sobe a stack (se ainda não estiver no ar) e percorre, num Chromium de verdade, os mesmos fluxos do e2e do CI com o login **Matheus / 123**: painel administrativo com produto criado e removido, vitrine, produto, carrinho, cadastro de cliente, cupom, checkout, pagamento aprovado pelo webhook assinado do gateway fake, pedido enviado, entregue, devolvido, cancelado e reembolsado pelo painel, categoria e cupom criados e removidos, meus pedidos, newsletter (inscrição e cancelamento pelo e-mail), senha esquecida e trocada (com o outro navegador desconectado), contato, página 404, API com e sem token e as telas no celular.

Cada tela capturada (inclusive com os erros de formulário à mostra) também passa pelo **axe-core**: qualquer violação das regras WCAG 2.1 A/AA que ele detecta (contraste, rótulos, ARIA) derruba o fluxo e aparece no relatório com o elemento e o motivo.

```bash
./dev.sh validate          # WSL / Linux
./dev.sh validate video    # grava um vídeo por fluxo, para assistir depois
```

```powershell
.\dev.ps1 Validate         # Windows (PowerShell 5.1 ou 7)
.\dev.ps1 Validate Video
```

O modo `video` roda os mesmos fluxos mais devagar, com uma pausa em cada tela importante, sem abrir janela nem usar o mouse, e deixa em `validacao/<data>/videos/index.html` os vídeos em ordem (`01-painel-e-produto.webm`…). Ele não tira prints nem confere acessibilidade; isso fica para a validação normal.

Precisa, além do Docker, do **Node.js 20+** (Windows: `winget install OpenJS.NodeJS.LTS`; WSL: `nvm install --lts`). Na primeira vez o script instala as dependências de `e2e/` e baixa o Chromium do Playwright (~150 MB, alguns minutos); depois a validação leva cerca de um minuto. No WSL, se o Chromium reclamar de biblioteca do sistema: `cd e2e && sudo npx playwright install-deps chromium`, uma vez.

Ao final aparece o resumo e onde está o resultado, numa pasta nova por execução (fora do Git):

```text
Validação: 14/14 fluxos ok
Relatório: validacao/2026-12-17_2110/relatorio/index.html
Prints:    validacao/2026-12-17_2110/screenshots
```

| Em `validacao/<data>/` | O que é |
|---|---|
| `relatorio/index.html` | relatório do Playwright: cada fluxo, passo a passo, com tempo e erro; abra no navegador |
| `screenshots/` | um print de cada tela importante, numerados na ordem do fluxo (`desktop-01-admin-dashboard.png`, `desktop-10-order-paid.png`, `mobile-14b-cart.png`, …) |
| `falhas/` | só quando algo falha: print da tela no momento do erro e o *trace* (`npx playwright show-trace <arquivo>.zip`, dentro de `e2e/`) |
| `resultado.json` | o mesmo resultado em JSON |

O código de saída é 0 quando tudo passou e diferente de 0 quando algum fluxo falhou (`FALHOU` com o nome do fluxo) ou não rodou por vir depois de uma falha. Cada execução cria um cliente e um pedido novos e repõe o estoque do produto comprado quando ele fica baixo, então pode rodar quantas vezes quiser no mesmo banco; para voltar ao zero, `./dev.sh reset -y`.

## Como rodar sem Docker

Pré-requisitos: PHP 8.3+ com `pdo_pgsql`, Composer, Node 20+ e um PostgreSQL acessível.

```bash
git clone https://github.com/Matheus-Henrique-Santos/ecommerceLaravel.git
cd ecommerceLaravel
composer install
cp .env.example .env          # ajuste DB_* para o seu Postgres
php artisan key:generate
php artisan migrate --seed   # cria o catálogo e as contas de demonstração
php artisan storage:link     # expõe as imagens enviadas pelo painel em /storage
php artisan serve --port=8050
php artisan queue:work --queue=default,newsletter   # em outro terminal: e-mails e pagamentos
php artisan schedule:work    # em outro terminal: expira pedidos não pagos
```

A aplicação fica disponível em `http://localhost:8050`. Se usar outra porta, mude também o `APP_URL`: os
endereços das imagens enviadas e os links dos e-mails saem dele.

Contas de demonstração (senha `password`): `admin@example.com` (acessa `/admin`, com os
pedidos, produtos, categorias, cupons e newsletter) e `cliente@example.com`. Para dar acesso administrativo a uma conta existente:

```bash
php artisan user:promote email@exemplo.com
php artisan user:demote email@exemplo.com    # tira o acesso na hora; o último admin não sai
```

Cupons de demonstração (aplicados na tela de checkout): `BEMVINDO10` (10%, um uso por cliente),
`FRETE50` (R$ 50,00 em compras a partir de R$ 300,00) e `BLACKFRIDAY` (25%, até 100 usos, válido por
um mês a partir do seed).

Pagamentos usam o gateway `fake` (sem chamadas externas). Depois de finalizar uma compra, simule a
resposta do gateway pelo endpoint real de webhook e processe a fila:

```bash
php artisan payments:simulate 20261129-A1B2C3            # aprova (use --refuse para recusar)
php artisan queue:work --queue=default,newsletter --stop-when-empty
```

### Pagamento por boleto (boleto-api)

Com `PAYMENT_GATEWAY=boleto-api` a loja emite boletos no serviço **boleto-api** (API de boletos com
CNAB 240 e webhooks assinados). O checkout passa a pedir o CPF ou CNPJ de quem paga (dígitos
conferidos; vale também o CNPJ com letras, emitido desde julho de 2026), a página do pedido mostra a
linha digitável com botão de copiar e o link do PDF (só para o dono do pedido), e o pedido fica
reservado até `BOLETO_API_GRACE_DAYS` dias úteis bancários (padrão 3) depois do último dia de
pagamento, tempo para o banco confirmar. O vencimento (dia do pedido + N) nunca cai em fim de semana
ou feriado: vai para o próximo dia útil bancário.

```dotenv
PAYMENT_GATEWAY=boleto-api
BOLETO_API_URL=http://localhost:8160
BOLETO_API_KEY=bo_...                 # chave com os escopos boletos:write e boletos:read (o PDF é leitura)
BOLETO_API_WEBHOOK_SECRET=whsec_...   # devolvido uma única vez no cadastro do webhook
BOLETO_API_DUE_DAYS=3                 # vencimento: dia do pedido (fuso de São Paulo) + N, no próximo dia útil
```

Na stack Docker estas variáveis (e as do calendario-api) vêm do `.env`; depois de mudar, rode `./dev.sh` de
novo. Ali `localhost` é o próprio container: para um serviço que roda na sua máquina, use
`http://host.docker.internal:8160`.

Os dias úteis seguem o calendário bancário (fins de semana, feriados nacionais, Sexta-feira Santa,
segunda e terça de Carnaval e Corpus Christi; 24/12 e 31/12 continuam úteis, como na ANBIMA). Por
padrão (`HOLIDAY_DRIVER=local`) a loja calcula tudo sozinha. Com o serviço **calendario-api** dá para
usar um calendário próprio (feriado estadual ou municipal, recesso):

```dotenv
HOLIDAY_DRIVER=calendario-api
CALENDARIO_API_URL=http://localhost:8150
CALENDARIO_API_KEY=ca_...             # escopo calendars:read
CALENDARIO_API_CALENDAR=banking       # ou o id de um calendário seu no serviço
```

As respostas ficam em cache por 24 h e depois são revalidadas por `ETag` (304 renova). Timeout de 2 s:
serviço fora do ar, chave recusada ou resposta inesperada → cálculo local, com aviso no log. Com um
calendário próprio, uma nova tentativa de emissão durante uma queda pode calcular outro vencimento; o
boleto-api recusa a chave (`idempotency_key_reused`) e a loja registra um alerta `critical` com o pedido.

Cadastre o webhook da loja no serviço só com os eventos que mudam o pagamento:

```bash
curl -X POST "$BOLETO_API_URL/v1/webhooks" -H "Authorization: Bearer $BOLETO_API_KEY" \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://sua-loja.exemplo/webhooks/pagamentos","events":["boleto.paid","boleto.canceled"]}'
```

- A emissão usa `Idempotency-Key: pedido-<número>` e um corpo que só depende do pedido: repetir (timeout,
  clique duplo, botão "Gerar cobrança") devolve o mesmo boleto, nunca um segundo.
- Serviço fora do ar no checkout não perde a venda: o pedido é criado, a página dele explica e oferece
  "Gerar cobrança". Erros 5xx e de conexão têm 3 tentativas; 4xx não. O log guarda só status, `code`,
  `title` e `X-Request-Id`, nunca o corpo (que pode trazer dados do pagador).
- Webhook `Boleto-Signature: t=<unix>,v1=<HMAC-SHA256 de "t.corpo">`, ±5 min, `hash_equals`:
  `boleto.paid` aprova pelo valor pago, `boleto.canceled` recusa e cancela o pedido pendente,
  `boleto.overdue` e tipos que a loja não usa são só confirmados (202, sem reenvio). Pago com juros/multa
  (valor maior) aprova o pedido; valor menor fica como `rejected: amount mismatch` no log de eventos para
  tratamento manual.
- A cobrança é aberta com o pedido travado (`lockForUpdate`): pedido que expirou entre a página e o clique
  não gera boleto, e dois cliques geram um só.
- Pedido cancelado ou expirado com boleto em aberto → o job `CancelBoletoCharge` cancela o boleto no
  serviço (5xx e queda → 5 tentativas com backoff; outro 4xx → falha e o log traz o pedido para cancelar
  à mão).
- Webhook perdido não cancela pedido pago: antes de expirar um pedido com boleto, e quando o serviço
  responde que o boleto não está mais aberto (409), a loja consulta o boleto (`boletos:read`). Pago → o
  pedido é aprovado, ou vai para reembolso se já estava cancelado. Sem resposta
  clara (fora do ar, chave sem o escopo) o pedido espera, com erro no log.
- Boleto pago **depois** do pedido cancelado (o banco liquidou antes de processar a baixa) → pagamento
  `paid_after_cancellation` e e-mail para os admins devolverem o valor; o pedido não é reaberto. O reembolso
  feito é registrado em `/admin/pedidos`.

Os e-mails do ciclo do pedido (confirmação, pagamento aprovado, cancelamento e alerta para os
admins) também saem pela fila. Com `MAIL_MAILER=log` (padrão do `.env.example`) eles ficam em
`storage/logs/laravel.log`; para vê-los renderizados, aponte o SMTP para um Mailpit local.

### Publicar

A imagem (`docker build .`) fala HTTP na porta 8000 e espera um proxy reverso com HTTPS na frente (nginx,
Caddy, Traefik, balanceador). Além do banco e do e-mail, defina:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...                    # php artisan key:generate --show
APP_URL=https://sua-loja.exemplo      # links dos e-mails e das imagens
TRUSTED_PROXIES=10.0.0.0/8            # endereço do proxy; * só se ninguém mais alcança a porta 8000
PAYMENT_GATEWAY=boleto-api            # o gateway fake é recusado em produção
```

Sem `TRUSTED_PROXIES` as páginas saem com links `http://` (que o navegador bloqueia numa página HTTPS) e os
limites por IP passam a valer para todos os visitantes juntos. O proxy precisa repassar o `Host` original e
enviar `X-Forwarded-For` e `X-Forwarded-Proto`.

São três processos com a mesma imagem e o mesmo ambiente: a loja, `php artisan queue:work --queue=default,newsletter --tries=3` e
`php artisan schedule:work`.

## API REST v1

A loja expõe uma API JSON em `/api/v1`, documentada em [`docs/openapi.json`](docs/openapi.json)
(OpenAPI 3.1; abra no [Swagger Editor](https://editor.swagger.io) ou importe no Insomnia/Postman).

| Método | Rota                          | Autenticação | Descrição                                   |
|--------|-------------------------------|--------------|---------------------------------------------|
| POST   | `/api/v1/auth/tokens`         | —            | troca e-mail e senha por um token (30 dias) |
| DELETE | `/api/v1/auth/tokens/current` | Bearer       | revoga o token usado na requisição          |
| GET    | `/api/v1/me`                  | Bearer       | dados do dono do token                      |
| GET    | `/api/v1/categories`          | —            | categorias ativas com contagem de produtos  |
| GET    | `/api/v1/products`            | —            | busca, filtro, ordenação e paginação        |
| GET    | `/api/v1/products/{slug}`     | —            | detalhe do produto                          |
| GET    | `/api/v1/orders`              | Bearer       | pedidos do cliente (paginados)              |
| GET    | `/api/v1/orders/{number}`     | Bearer       | pedido com itens, endereço e pagamento      |

```bash
TOKEN=$(curl -s -X POST localhost:8050/api/v1/auth/tokens \
  -H 'Content-Type: application/json' \
  -d '{"email":"cliente@example.com","password":"password","device_name":"terminal"}' | jq -r .token)

curl -s 'localhost:8050/api/v1/products?search=cadeira&sort=menor-preco&per_page=5' | jq '.data[].price'
curl -s localhost:8050/api/v1/orders -H "Authorization: Bearer $TOKEN" | jq '.data[].status'
```

## Testes e qualidade

```bash
php artisan test        # suíte Pest (usa SQLite em memória por padrão)
composer lint           # aplica o Pint
composer lint:check     # só verifica o estilo, como no CI
composer analyse        # Larastan nível 6
```

O CI roda em todo push e pull request para a `main`:

- **Pint** em modo `--test` (falha se houver arquivo fora do padrão);
- **Larastan** nível 6 em `app/`, `config/`, `database/` e `routes/`, sem baseline;
- **Pest** contra um PostgreSQL 16 real, em PHP 8.3 e 8.4, após rodar as migrations;
- **Docker Compose**: sobe a stack inteira, espera os healthchecks e faz smoke test da loja, da API,
  do Mailpit e da fila — o ambiente documentado acima não apodrece;
- **End-to-end**: o próprio `./dev.sh validate` (e depois o `.\dev.ps1 Validate`, no mesmo banco) contra a stack Docker,
  com prints e relatório no artefato `e2e-screenshots`.

## Estrutura

```
app/Http/Controllers   controllers finos (single action quando possível)
app/Enums              enums do domínio (ProductSort na query string, Role do usuário, OrderStatus com transições)
app/Http/Requests      validação e regras de entrada (login com rate limit, cadastro, emissão de token e filtros da API)
app/Http/Controllers/Api/V1  controllers da API REST v1 (tokens, perfil, catálogo e pedidos)
app/Http/Resources/Api/V1    API Resources: contrato JSON da API, separado dos models
app/Http/Middleware    ForceJsonResponse: a API responde JSON mesmo sem cabeçalho Accept
app/Policies           autorização (ProductPolicy no back office, OrderPolicy: cliente só vê os próprios pedidos)
app/Cart               CartService, stores do carrinho (sessão e banco), CartLine e CartException
app/Coupons            CouponException (motivos de recusa do cupom, exibidos ao cliente)
app/Orders             casos de uso de pedido (PlaceOrder, CancelOrder), ShippingAddress e exceções de domínio
app/Payments           contrato PaymentGateway, drivers FakePaymentGateway e BoletoApiGateway, StartPayment e HandlePaymentNotification
app/Jobs               ProcessPaymentWebhook: aplica webhooks de pagamento fora da requisição, com retry
app/ValueObjects       value objects imutáveis (Money: centavos, soma, subtração, percentual e formatação em BRL)
app/Events             eventos de domínio do pedido (OrderPlaced, OrderPaid, OrderCancelled, OrderReturned), entregues só após o commit
app/Listeners          MergeGuestCart (carrinho do visitante no login) e SendOrderNotifications (eventos → e-mails)
app/Notifications      e-mails em fila: do pedido (confirmação, pagamento, cancelamento, devolução, alerta para admins) e do site (boas-vindas da newsletter, mensagem de contato para os admins)
app/Livewire           componentes Livewire (Shop\ProductCatalog: vitrine; Cart: botão, contador e página do carrinho; Checkout\CheckoutPage: endereço e confirmação; Admin\Products: tabela e editor)
app/Livewire/Forms     Form Objects do Livewire (ProductForm: validação e persistência do produto)
app/Support            conversões de entrada sem dependência de framework (PriceInput)
app/Models             Category, Product, Cart, CartItem, Order, OrderItem, Coupon, Payment e PaymentWebhookEvent (+ concerns reutilizáveis em app/Models/Concerns)
database/seeders       CatalogSeeder e CouponSeeder idempotentes com dados de demonstração
resources/views/site   layout e páginas públicas da loja (shop, página de produto)
resources/views/auth   login e cadastro
resources/views/admin  painel administrativo e páginas de produtos
resources/views/livewire views dos componentes Livewire
resources/views/errors páginas 404/419/429/500/503 em PT-BR num layout próprio, sem banco, sessão nem Livewire
resources/views/mail   templates Markdown dos e-mails, com resumo do pedido compartilhado
routes/web.php         rotas públicas, de autenticação, webhook de pagamento e o grupo /admin
routes/api.php         API REST v1 (prefixo /api/v1)
Dockerfile, compose.yaml  imagem PHP 8.3 (alvo dev para a stack local; estágio final production com --no-dev) e stack local (app, fila, PostgreSQL, Mailpit)
docker/entrypoint.sh   chave da aplicação, migrations e seed na subida do container
phpstan.neon           configuração do Larastan (nível 6)
docs/openapi.json      especificação OpenAPI 3.1 da API, verificada por teste contra as rotas
tests/Feature          testes HTTP, de domínio e de componentes Livewire
tests/Unit             testes unitários e regras de arquitetura (Pest arch)
```

## Decisões técnicas

- **Esqueleto novo em vez de upgrade incremental (10 → 13):** o projeto tinha pouco código de domínio,
  então recriar sobre o esqueleto atual (bootstrap enxuto em `bootstrap/app.php`, sem `Kernel`s e
  providers legados) foi mais barato e deixou a base sem resíduos das versões antigas.
- **PostgreSQL no CI, SQLite nos testes locais:** a suíte roda rápido sem dependências na máquina do
  desenvolvedor, enquanto o CI garante compatibilidade com o banco de produção.
- **Páginas estáticas com `Route::view`:** controllers que só retornavam uma view foram removidos;
  controllers voltam a existir quando houver lógica real.
- **Dinheiro em centavos (`price_cents` inteiro):** evita erro de arredondamento de ponto flutuante;
  contas e formatação em BRL passam pelo value object imutável `App\ValueObjects\Money`, que rejeita
  valores negativos (`Product::unitPrice()` devolve o preço já como `Money`).
- **Slug estável e único:** gerado a partir do nome na criação (com sufixo `-2`, `-3`… em colisões,
  considerando registros na lixeira, já que o índice único também os cobre) e não muda quando o nome
  é editado, para não quebrar URLs públicas. O model resolve route binding pelo slug.
- **Catálogo com soft delete e FK `restrict`:** produtos saem da vitrine sem perder histórico, e o
  banco impede apagar uma categoria que ainda tem produtos.
- **Scopes do domínio:** `Product::active()` já exclui produtos de categorias inativas, então a
  vitrine não precisa repetir essa regra; `inCategory()` aceita model, id ou slug.
- **Estado da vitrine na URL:** busca, categoria e ordenação ficam em `?busca=&categoria=&ordem=`
  (`#[Url]` do Livewire), então qualquer filtro pode ser compartilhado por link e funciona no primeiro
  render sem JavaScript. Valores desconhecidos de `ordem` caem no padrão (`ProductSort::fromQuery`) em
  vez de gerar erro, e mudar qualquer filtro volta para a página 1.
- **Busca portátil e segura:** `Product::search()` compara `lower(coluna) LIKE ? ESCAPE '!'` em nome e
  SKU, com os curingas `%` e `_` digitados pelo usuário escapados; o mesmo SQL vale para PostgreSQL e
  SQLite, e a ordenação sempre desempata por `id` para a paginação ser determinística.
- **Página de produto só para itens visíveis:** `/produto/{slug}` resolve pelo scope `active()`, então
  produto inativo, de categoria inativa ou na lixeira responde 404 em vez de vazar pela URL.
- **Autenticação própria em vez de starter kit:** login, cadastro e logout cabem em dois controllers e
  dois Form Requests, sem trazer scaffolding de UI que o projeto não usaria. O login regenera a sessão
  (contra session fixation), o logout invalida sessão e token CSRF, e as tentativas são limitadas a 5
  por combinação e-mail + IP; o cadastro também passa por `throttle`.
- **Papéis como enum, fora do mass assignment:** `users.role` guarda o backed value de `App\Enums\Role`
  (`admin`/`customer`, padrão `customer`). A coluna não é `fillable`, então um campo `role` injetado no
  formulário de cadastro é ignorado; promover alguém exige `User::promoteToAdmin()` ou o comando
  `user:promote`.
- **Autorização em duas camadas:** o Gate `access-admin` protege o grupo `/admin` via middleware `can`
  (visitante vai para o login e volta para a página pedida; cliente recebe 403), e a `ProductPolicy`
  define as permissões finas do catálogo que o CRUD administrativo vai usar.
- **CRUD do back office com Livewire Form Object:** criação e edição usam o mesmo `ProductForm`, que
  guarda o texto digitado (preço como `1.299,90`, estoque como string) e só converte para valores do
  domínio depois de validar. O SKU é normalizado antes da regra `unique` (que também considera itens na
  lixeira, como o índice do banco), e `image_path` fica fora do mass assignment.
- **Pedido pago tem próximo passo no painel:** em `/admin/pedidos` o admin envia (com código de rastreio, que
  vai no e-mail do cliente), registra a entrega, cancela, registra a devolução do pedido entregue (motivo,
  itens de volta ao estoque ou não, se vieram avariados; fora dos 7 dias de desistência a confirmação avisa)
  e dá baixa no reembolso. Cada ação relê o pedido com
  `lockForUpdate` e passa pela mesma tabela de transições, então duas telas abertas não enviam um pedido que
  acabou de ser cancelado. A loja não movimenta dinheiro: o reembolso é feito fora e só registrado aqui.
- **Cupom que cobre o pedido inteiro:** nenhum provedor aceita cobrança de R$ 0,00, então o pedido já nasce
  pago e segue para o envio, sem pagamento associado.
- **Autorização em cada ação Livewire:** as rotas `/admin/produtos` usam `can` com a `ProductPolicy`, mas
  ações Livewire chegam em outra requisição; por isso `mount`, `save`, `toggleActive` e `delete`
  chamam `Gate::authorize` de novo (um admin rebaixado no meio da sessão recebe 403 na próxima ação).
- **Upload de imagem sem arquivos órfãos:** JPG, PNG ou WebP de até 2 MB, gravados no disco `public`
  em `products/`. Se salvar o produto falhar, o arquivo novo é apagado; a imagem anterior só é removida
  depois que a nova foi persistida. Produtos sem imagem usam um placeholder (`Product::image_url`).
- **Preço digitado em notação brasileira:** `App\Support\PriceInput` aceita `1299`, `1.299,90` e
  `1299.90`, rejeita formatos ambíguos (três casas decimais, separadores trocados) e limita o valor ao
  que cabe em `price_cents`.
- **Desativar ≠ remover:** "Desativar" tira o produto da vitrine e mantém o cadastro editável;
  "Remover" faz soft delete, preservando histórico para pedidos futuros.
- **Carrinho com storage por contexto:** `CartService` é o único ponto de entrada e escolhe o storage a
  cada chamada: visitante usa a sessão (`SessionCartStore`), cliente logado usa as tabelas `carts` e
  `cart_items` (`DatabaseCartStore`, um carrinho por usuário, item único por produto). Os stores guardam
  só `produto → quantidade`; preço, disponibilidade e estoque são sempre relidos do catálogo, então o
  carrinho nunca mostra preço desatualizado e itens desativados somem sozinhos. O preço só é congelado
  no pedido (checkout).
- **Regras de quantidade no domínio, não na tela:** adicionar ou alterar relê o produto do banco e
  lança `CartException` (mensagem pronta para o usuário) se ele não estiver à venda, se a quantidade
  passar do estoque ou do limite de 99 por item. Os componentes Livewire só exibem o erro.
- **Merge do carrinho no login:** o listener `MergeGuestCart` (evento `Login`, que também dispara no
  cadastro) soma as quantidades do visitante às já salvas para o cliente, limitando ao estoque e ao
  mesmo limite de 99 por item, e descartando itens indisponíveis; o carrinho da sessão é esvaziado antes, então o merge nunca roda
  duas vezes.
- **Contador no header por evento:** `AddToCart` e a página do carrinho disparam `cart-updated`, e o
  `CartCounter` do layout se atualiza sem recarregar a página.
- **Checkout transacional com lock de estoque:** `PlaceOrder` roda numa única transação: trava as
  linhas dos produtos com `SELECT ... FOR UPDATE` (sempre em ordem de id, para dois checkouts com os
  mesmos produtos esperarem um pelo outro em vez de entrar em deadlock), revalida disponibilidade e
  estoque nas linhas travadas, baixa o estoque e grava `Order`/`OrderItem`. Qualquer falha desfaz tudo
  (estoque, pedido e itens) e o carrinho continua intacto. A última unidade nunca é vendida duas vezes.
- **Sem pedido duplicado:** os checkouts de um mesmo cliente são serializados pela trava da linha do
  usuário, e o carrinho é lido e esvaziado dentro dela. Cada tela de checkout aberta recebe um token
  (`orders.checkout_token`, único): duplo clique ou reenvio devolve o pedido já criado, sem segundo
  pagamento nem nova baixa de estoque; uma segunda aba com o carrinho já finalizado é levada ao pedido.
- **Snapshot de preço no pedido:** cada `OrderItem` copia nome, SKU e preço unitário do momento da
  compra; editar, desativar ou excluir o produto depois não altera pedidos antigos.
- **Total confirmado pelo cliente:** a tela de checkout envia o total que o cliente viu; se o preço
  mudou nesse intervalo, o pedido é recusado com aviso e o resumo é atualizado para nova confirmação,
  em vez de cobrar um valor diferente em silêncio.
- **Status como enum com transições explícitas:** `OrderStatus` define o fluxo (aguardando pagamento →
  pago → enviado → entregue → devolvido; cancelamento só antes do envio) e `Order::transitionTo()` lança
  `InvalidOrderTransition` para qualquer salto inválido. `CancelOrder` trava o pedido antes de mudar o
  status, então dois cancelamentos simultâneos não devolvem o estoque duas vezes.
- **Número do pedido não sequencial:** URLs e telas usam `AAAAMMDD-XXXXXX` (route key `number`), sem
  expor o id nem o volume de vendas; pedidos de outro cliente retornam 403 pela `OrderPolicy`, e o
  usuário com pedidos não pode ser apagado (FK `restrict`), preservando o histórico.
- **Pagamento atrás de um contrato:** `App\Payments\PaymentGateway` tem só quatro operações (`name`,
  `requiresPayerDocument`, `createCharge`, `parseWebhook`) e é resolvido pelo container a partir de `config/payments.php`;
  trocar de provedor é escrever um driver novo, sem tocar em pedido, controller ou job. O driver
  `fake` cria cobranças localmente e segue o mesmo protocolo de um provedor real; com
  `APP_ENV=production` ele é recusado (`FakeGatewayInProduction`): a aplicação web não sobe e nenhum
  job ou comando consegue resolvê-lo, para que pagamento simulado nunca aprove pedido de verdade.
- **Webhook autenticado por HMAC:** o corpo bruto é assinado com HMAC-SHA256 (`X-Signature:
  sha256=...`) e comparado com `hash_equals` (tempo constante). Sem segredo configurado nenhum webhook
  é aceito (fail closed); assinatura inválida responde 401 e payload desconhecido, 400. A rota fica
  fora da verificação CSRF, já que a autenticação é a assinatura.
- **Idempotência em duas camadas:** o endpoint grava o evento em `payment_webhook_events` com índice
  único `(gateway, event_id)` via `createOrFirst`, então reentregas (inclusive simultâneas) respondem
  202 sem enfileirar de novo. O job `ProcessPaymentWebhook` trava evento, pagamento e pedido na mesma
  transação e marca `processed_at` no mesmo commit, então um retry da fila não aplica o evento duas
  vezes.
- **Resposta rápida, processamento na fila:** o provedor recebe 202 assim que o evento é gravado; a
  mudança de status roda no job (5 tentativas com backoff), isolando o provedor de lentidão ou falha
  temporária do banco.
- **Regras de negócio do pagamento:** aprovação muda o pedido para pago; recusa cancela o pedido e
  devolve o estoque (via `CancelOrder`). Valor aprovado diferente do cobrado é rejeitado; evento
  atrasado para pagamento já finalizado é ignorado; aprovação de pedido já cancelado fica registrada
  como "refund required". Cada decisão é salva em `outcome`, deixando trilha de auditoria.
- **Cupons validados duas vezes, contados uma:** ao aplicar o cupom no checkout o cliente recebe o
  motivo da recusa na hora (inválido, fora da validade, limite de usos, valor mínimo, já usado), mas
  a verificação que vale é a do `PlaceOrder`: o cupom é travado com `lockForUpdate` depois dos
  produtos (mesma ordem do `CancelOrder`, evitando deadlock), revalidado contra o subtotal travado e
  só então tem o uso contado, então `max_uses` não estoura com compras simultâneas. Se o cupom deixou
  de valer entre a aplicação e a confirmação, ele é retirado e o cliente revisa o novo total.
- **Desconto previsível:** percentual arredonda para baixo no centavo e valor fixo nunca passa do
  subtotal (`Money` não aceita negativo). O pedido guarda `coupon_code` e `discount_cents` como
  snapshot, e o cancelamento devolve o uso do cupom.
- **Eventos de domínio só depois do commit:** `PlaceOrder`, `CancelOrder` e o tratamento do webhook
  disparam `OrderPlaced`, `OrderPaid` e `OrderCancelled` de dentro da transação, mas os eventos
  implementam `ShouldDispatchAfterCommit`: se algo falhar e a transação voltar, nenhum e-mail sai
  sobre um pedido que não existe. Os casos de uso não conhecem e-mail; um único listener
  (`SendOrderNotifications`) traduz eventos em notificações, então novos canais ou integrações
  entram sem tocar no checkout.
- **E-mail nunca na requisição:** as notificações implementam `ShouldQueue`, usam `afterCommit()` e
  têm 3 tentativas com backoff, então checkout e webhook não esperam o SMTP. Como o webhook já é
  idempotente, um evento repetido do gateway não gera um segundo "pagamento confirmado"; o
  cancelamento por recusa explica ao cliente que o pagamento não foi aprovado.
- **API versionada na URL e contrato explícito:** tudo fica sob `/api/v1`, e o JSON é montado por
  API Resources, nunca por `toArray()` do model; assim colunas novas não vazam e o id interno do
  pedido não aparece (o identificador público é o `number`). Valores monetários vão como
  `{cents, formatted}`: centavos exatos para quem calcula e o texto em BRL para quem só exibe.
- **Tokens por dispositivo com Sanctum:** cada login na API gera um token próprio, com validade de 30
  dias, e o logout revoga só o token usado. A emissão tem o mesmo limite de tentativas do login web
  (5 por e-mail+IP), e o grupo `api` tem rate limit de 60 req/min por token ou IP.
- **Mesmas regras da vitrine, validação mais estrita:** o catálogo da API reaproveita os scopes
  `active()`, `search()` e `sortedBy()`, então produto escondido no site também some da API. Ao
  contrário da vitrine, que cai no padrão diante de uma URL adulterada, a API responde 422 para
  parâmetro inválido (`sort` fora do enum, `per_page` acima de 50), expondo bugs do cliente cedo.
- **404 em vez de 403 para pedido alheio:** a busca do pedido é sempre escopada ao dono do token,
  então a API não confirma a existência de pedidos de outros clientes (nem para admins, que usam o
  painel para isso).
- **Documentação que não envelhece:** um teste compara as rotas registradas em `api/v1` com os paths
  do `docs/openapi.json`, confere que toda rota protegida declara `security` e que todo `$ref`
  resolve. Rota nova sem documentação quebra o CI.
- **Larastan nível 6 sem baseline:** os achados foram corrigidos, não ignorados. Os models declaram
  em `@property` os atributos com cast (enums e datas), o que tornou visíveis comparações de enum que
  o analisador antes via como string; accessors têm genéricos (`Attribute<string, never>`). A análise
  também expôs a home com produtos fixos no código, que passou a listar as novidades reais do catálogo.
- **Docker para desenvolvimento, testado no CI:** uma única imagem serve app e worker; o worker
  depende do healthcheck do app (`/up`), que só fica verde depois das migrations, evitando a corrida
  em que a fila procura a tabela `jobs` antes de ela existir. Configuração vem de variáveis de
  ambiente, sem `.env` dentro da imagem.
- **Regras de arquitetura como teste:** o Pest `arch()` impede `dd()`/`dump()` esquecidos e mantém a
  convenção dos controllers.
- **Páginas de erro que sempre renderizam:** 404, 419, 429, 500 e 503 usam um layout próprio, sem
  banco, sessão de carrinho nem Livewire (um teste garante zero consultas), porque um 500 causado pelo
  banco ou um 503 de manutenção ainda precisam mostrar a página da loja. O 419 volta ao formulário só
  se o link for deste site.
- **Newsletter sem vazar quem assinou:** o formulário do rodapé responde igual para e-mail novo ou já
  inscrito, envia a confirmação só quando a inscrição fica ativa (repetir não lota a caixa de ninguém),
  tem rate limit e bag de erros própria (não marca o campo `email` da página onde está). Todo e-mail
  traz o cancelamento por token (cabeçalho `List-Unsubscribe` incluído). O envio sai do painel
  (`/admin/newsletter`), com teste para quem escreve, no máximo uma por semana; cada cópia é reservada
  com a fila na mesma transação, então um envio interrompido continua sem repetir ninguém. Para
  os e-mails que falharam, use "Continuar envio" no painel, não `queue:retry`.
- **Contato sem banco:** a mensagem vai por e-mail em fila para os administradores, com `Reply-To` do
  visitante e o texto escapado; no ambiente local cai no Mailpit.

## Licença

MIT
