# QuantoCustaMinhaVida

Aplicação web de **controle financeiro pessoal e planejamento orçamentário**, construída com **Laravel 12 (PHP 8.3+)**, **Blade + Tailwind CSS 3 + Alpine.js**, **PostgreSQL** e **Docker Compose**.

Projetada sob a premissa de **Custo Zero** e arquitetura limpa (**MVC + Service Layer + Repository Pattern + SOLID/GoF**), a plataforma substitui planilhas manuais por um fluxo automatizado, multiusuário (com isolamento estrito de dados por perfil) e responsivo para celular e desktop, com suporte nativo a **Modo Claro e Modo Escuro (Dark Mode)**.

---

## Sumário

1. [Visão Geral & Diferenciais](#-visão-geral--diferenciais)
2. [Funcionalidades Principais](#-funcionalidades-principais)
3. [Arquitetura & Padrões de Projeto](#-arquitetura--padrões-de-projeto)
4. [Stack Tecnológica](#-stack-tecnológica)
5. [Estrutura do Projeto](#-estrutura-do-projeto)
6. [Modelagem do Banco de Dados](#-modelagem-do-banco-de-dados)
7. [Como Executar o Projeto](#-como-executar-o-projeto)
8. [Importação de Planilha Excel](#importação-de-planilha-excel)
9. [Produção no Render + Supabase](#produção-no-render--supabase)
10. [Contas e senhas sem e-mail](#contas-e-senhas-sem-e-mail)
11. [Backups e recuperação](#backups-e-recuperação)
12. [Modo de manutenção](#modo-de-manutenção)
13. [Mapa de Rotas](#-mapa-de-rotas)
14. [Testes Automatizados](#-testes-automatizados)

---

## Visão Geral & Diferenciais

- **Foco em custo baixo:** O código e as bibliotecas são open-source. Hospedagem, e-mail e APIs externas têm limites e condições próprios nos planos gratuitos; confirme-os com cada provedor e não presuma disponibilidade ou custo zero permanente.
- **Precisão Financeira em Centavos (`bigint`):** Nenhum valor monetário utiliza ponto flutuante (`float`) no banco de dados. Todos os valores são convertidos, armazenados e calculados como inteiros em centavos (`amount_cents`) através do utilitário [`App\Support\Money`](app/Support/Money.php), eliminando erros de arredondamento.
- **Isolamento Estrito Multiusuário:** Cada usuário possui suas próprias categorias, tipos, molde mensal, metas orçamentárias e transações. Qualquer alteração de categoria, tipo ou lançamento afeta única e exclusivamente o perfil autenticado (`user_id`).
- **Piloto fechado:** Não existe cadastro público. Contas e redefinições de senha são administradas pelo painel, sem dependência de e-mail.
- **Interface Moderna (Emerald & Slate + Dark Mode):** Paleta visual financeira em Verde-Esmeralda (`emerald`), Azul-Petróleo (`teal`) e Ardósia (`slate`), com alternância instantânea entre tema claro e escuro persistida via `localStorage`.

---

## Funcionalidades Principais

### 1. Controle Mensal (`/dashboard` e `/financas/{year?}/{month?}`)
- **5 Indicadores de Resumo no Topo:**
  - `Receita Total` (100% da base mensal)
  - `(-) Despesas Fixas` (com percentual sobre a renda)
  - `(-) Despesas Variáveis` (com percentual sobre a renda)
  - `(-) Investimentos` (com percentual sobre a renda)
  - `(=) Saldo do Mês` com badge automático de status (`Sobrando`, `No vermelho` ou `Zero a zero`) e indicador de **Saldo Acumulado Geral** até o mês selecionado.
- **Blocos Dinâmicos por Categoria Principal:**
  - Exibe cada Categoria Principal (as 4 padrão + qualquer categoria personalizada criada pelo usuário) com subtotal consolidado, lista de tipos, resumo de observações e expansão rápida (`▼`) para visualizar, adicionar (`+`), editar inline ou excluir lançamentos individuais.

### 2. Automação do Molde Mensal (`/modelo-fixo`)
- Cadastro único de receitas e despesas recorrentes (ex: *Salário, Aluguel, Internet, Transporte Público*).
- **Injeção 100% Automática e Idempotente:** Ao abrir qualquer mês no Controle Mensal, o serviço [`MonthlyBudgetService::ensureMonthInitialized()`](app/Services/MonthlyBudgetService.php) verifica todos os itens ativos do Molde Mensal e cria automaticamente os lançamentos que ainda não existirem naquele mês — sem necessidade de botão manual e sem duplicar itens já lançados.
- A proteção contra concorrência combina bloqueio transacional por usuário e uma restrição única no banco. A migration interrompe a aplicação se já houver lançamentos recorrentes duplicados; não remove dados automaticamente. Em uma base já usada, valide e faça backup restaurável antes de aplicá-la.
- Alterar o valor de um lançamento gerado em um mês específico **não altera** o histórico dos meses anteriores.

### 3. Gestão Dinâmica de Categorias Principais e Tipos (`/categorias`)
Estrutura flexível em **2 níveis** (exclusiva por perfil de usuário):
1. **Adicionar Novo Tipo em Categoria Existente:** Permite incluir rapidamente um novo tipo dentro de qualquer categoria já existente (ex: adicionar **Gasolina** dentro de **Despesas Fixas**, ou **Academia** dentro de **Despesas Variáveis**).
2. **Criar Nova Categoria Principal:** Permite criar categorias principais além das 4 padrão (ex: **Moradia**, **Veículo**, **Educação**, **Projetos**), definindo sua cor, sua natureza no cálculo do saldo (`Entrada`, `Saída Fixa`, `Saída Variável` ou `Investimento`) e seus tipos iniciais.
3. **Renomear, Editar Cor/Natureza e Remover/Arquivar:** Tipos sem lançamentos vinculados são excluídos; tipos que já possuem histórico financeiro são arquivados automaticamente para preservar a integridade dos relatórios passados.

### 4. Regra Orçamentária 50-30-20 Personalizável
- Comparativo em tempo real no Controle Mensal entre o **Valor Ideal** e o **Valor Realizado** em:
  - **Necessidades / Custos Fixos** (padrão: `50%`)
  - **Desejos / Custos Variáveis** (padrão: `30%`)
  - **Investimentos & Futuro** (padrão: `20%`)
- Os percentuais podem ser customizados a qualquer momento pelo usuário na tela `/categorias` (validando soma igual a `100%`).

### 5. Carteira de Investimentos Independente (`/investimentos/{year?}`)
- Tela exclusiva para acompanhamento de patrimônio aportado no ano:
  - **KPIs:** Total Investido no Ano, Média por Mês Aportado, Taxa de Investimento sobre a Receita Anual e Constância (`X / 12 meses`).
  - **Tabela mês a mês (Jan–Dez):** Total aportado e ativos registrados em cada mês. A tela atual não mostra um saldo acumulado por mês.
  - **Listagem Detalhada de Aportes:** Todos os lançamentos de investimento do ano com data, tipo e valor.

#### Por que existem duas representações de investimento?

São registros com finalidades diferentes:

- `transactions` alimenta o **Controle Mensal** e o **Resumo Anual**. É o fluxo de caixa: quanto entrou ou saiu naquele mês.
- `investments` alimenta a **Carteira de Investimentos**. É o detalhamento do aporte por ativo, classe e instituição.

Ao cadastrar um aporte na carteira, a opção **Refletir saída no Controle Mensal de Caixa** também cria a transação mensal correspondente. Sem essa opção, o aporte aparece só na carteira. No sentido inverso, uma transação criada diretamente no Controle Mensal não cria automaticamente um item na carteira.

Isso significa que editar um dos registros não atualiza o outro. Excluir um lançamento mensal desvincula a transação da carteira, mas mantém o aporte; excluir pela carteira remove também a transação mensal vinculada. Para não contar o mesmo aporte duas vezes, use a opção de sincronização ou registre-o manualmente no Controle Mensal — não faça os dois.

**Sugestão de explicação na interface:** manter um aviso junto ao formulário da carteira, por exemplo: “A carteira detalha seus aportes por ativo. Para que o valor também desconte do saldo mensal e entre no resumo anual, marque ‘Refletir saída no Controle Mensal’. Se registrar o aporte manualmente no Controle Mensal, não o cadastre novamente aqui.”

### 6. Resumo Anual Independente (`/ano/{year?}`)
- Tela exclusiva de balanço anual consolidado:
  - **Cards Consolidados:** Receita Acumulada no Ano, Soma de Despesas Fixas + Variáveis, Total Investido e Saldo Livre do Ano.
  - **Balanço Mês a Mês (Jan–Dez):** Visão matricial completa de Receitas, Despesas Fixas, Despesas Variáveis, Investimentos e Saldo Líquido de cada mês, com link direto para o respectivo Controle Mensal.

### 7. Painel Admin & Gestão de Usuários (`/admin/users`)
- Protegido pelo middleware [`AdminMiddleware`](app/Http/Middleware/AdminMiddleware.php) (`role = 'admin'` / `is_admin = true`).
- Permite ao administrador:
  - Visualizar todos os usuários cadastrados.
  - Criar contas com nome, e-mail e perfil sem cadastro público nem envio de e-mail.
  - Gerar uma senha temporária na criação ou redefinição, exibida uma única vez ao admin. O usuário recebe um aviso persistente para trocá-la no perfil, mas não é bloqueado.
- Com `ADMIN_DEFAULT_USER_PASSWORD` vazio, cada operação usa uma senha aleatória; se configurado, a mesma senha será usada para todas as contas criadas e redefinidas. Uma senha compartilhada é menos segura e deve ser forte, mantida em segredo no painel do Render e comunicada por canal privado.

### 8. Assistente de IA
- Usa Gemini para conversas, resumos financeiros, criação de categorias principais/subcategorias e gestão confirmada de lançamentos, metas, itens do Molde Mensal e aportes da carteira. Não consulta cotações nem acessa corretoras.
- A IA não grava alterações financeiras imediatamente: apresenta descrição, valor, categoria e data para o usuário confirmar ou cancelar. A confirmação é validada novamente no servidor e uma confirmação repetida não duplica a ação.
- **Fotos de comprovantes e listas:** o usuário pode anexar uma imagem JPEG, PNG ou WebP de até 5 MB. O envio ao Gemini exige uma autorização específica para cada imagem. A aplicação não armazena o arquivo; a IA propõe até dez lançamentos em um formulário editável, e só os dados revisados são registrados após confirmação. Dados ilegíveis precisam ser preenchidos pelo usuário; o estabelecimento não é salvo automaticamente como observação.
- **Privacidade e consentimento:** o assistente exige autorização explícita na primeira utilização, persistida por conta e revogável em **Meu Perfil**. O sistema envia a mensagem atual e até quatro mensagens anteriores, categorias e percentuais orçamentários; pedidos de resumo também enviam totais mensais e valores por categoria. Nome e e-mail não são enviados automaticamente. O histórico fica armazenado até o usuário limpá-lo no assistente; revogar o consentimento bloqueia novos envios, mas não apaga o histórico existente. Evite incluir identificadores pessoais nas mensagens e revise os termos do Google e as obrigações aplicáveis da LGPD antes de comercializar o serviço.

### Privacidade e LGPD: estado atual e próximos passos

As medidas existentes (consentimento explícito para a IA, aviso sobre os dados enviados, possibilidade de revogar e exclusão do histórico pela interface) são boas proteções iniciais, mas **não comprovam conformidade com a LGPD**. Antes de ampliar o piloto ou comercializar o sistema, recomendo:

1. **Mapear os dados e finalidades:** documentar o que é coletado, onde fica, por quanto tempo, quem acessa, quais fornecedores recebem dados e para quais finalidades. Definir a base legal adequada para cada finalidade com orientação jurídica; não tratar o consentimento da IA como autorização genérica para todo o tratamento.
2. **Publicar um aviso de privacidade claro:** explicar controlador e canal de contato, dados e finalidades, compartilhamento com o Google/Gemini, transferências internacionais aplicáveis, retenção, segurança e como exercer os direitos do titular.
3. **Reduzir e controlar o contexto da IA:** enviar somente o necessário para cada pedido; não incluir identidade ou dados de terceiros; guardar a versão do aviso aceita junto ao registro de consentimento e solicitar nova autorização se o uso mudar de forma relevante. Revogar deve bloquear novos envios e ser fácil de encontrar.
4. **Definir retenção e direitos:** estabelecer prazos justificados para mensagens e dados financeiros; oferecer exportação dos dados da própria conta e um fluxo claro para acesso, correção e exclusão. Decidir como pedidos de exclusão afetam backups e definir sua expiração.
5. **Fortalecer controles operacionais:** manter a Data API do Supabase desativada enquanto não houver necessidade; se ela for reativada, criar e testar RLS e privilégios mínimos. Restringir acesso administrativo, guardar segredos fora do repositório, manter backups criptografados e testar restauração e resposta a incidentes.

Esses itens são recomendações de produto e segurança, não um parecer jurídico. A seleção de bases legais, prazos e textos de consentimento deve ser revisada com profissional qualificado antes do uso comercial.

---

## Arquitetura & Padrões de Projeto

O projeto segue rigorosamente a separação de responsabilidades em camadas (**MVC + Service + Repository Pattern**), respeitando os princípios **SOLID** e padrões **GoF**:

```text
Requisição HTTP
   │
   ▼
Middleware (Auth / AdminMiddleware) & FormRequests (Validação de Entrada)
   │
   ▼
Thin Controllers (Apenas orquestram Request -> Service -> View/Redirect)
   │
   ▼
Service Layer (100% das Regras de Negócio, Cálculos, Isolamento e Transações)
   ├── MonthlyDashboardService
   ├── MonthlyBudgetService
   ├── CategoryService
   ├── TransactionService
   ├── RecurringTemplateService
   ├── AnnualInvestmentService
   └── AdminUserService
   │
   ▼
Repository Layer (Abstração de Persistência via Interfaces injetadas no IoC Container)
   ├── CategoryRepositoryInterface          ──► EloquentCategoryRepository
   ├── TransactionRepositoryInterface       ──► EloquentTransactionRepository
   └── RecurringTemplateRepositoryInterface ──► EloquentRecurringTemplateRepository
   │
   ▼
Models Eloquent & Banco de Dados (PostgreSQL 16 / SQLite)
```

### Padrões de Projeto Aplicados
- **Repository Pattern + Dependency Injection:** Repositórios são injetados nas Services através de contratos (`app/Repositories/Contracts/*`) registrados no [`AppServiceProvider`](app/Providers/AppServiceProvider.php).
- **Strategy Pattern:** Cálculo da regra orçamentária abstraído pela interface [`BudgetRuleCalculatorInterface`](app/Strategies/Contracts/BudgetRuleCalculatorInterface.php) e implementado por [`CustomPercentageBudgetStrategy`](app/Strategies/CustomPercentageBudgetStrategy.php).
- **Factory Pattern:** Construção padronizada de transações reais a partir de moldes recorrentes via [`RecurringTransactionFactory`](app/Factories/RecurringTransactionFactory.php).
- **Money Pattern (Inteiros em Centavos):** Conversão segura de entradas no formato brasileiro (`1.011,25` -> `101125`) e formatação (`101125` -> `R$ 1.011,25`) centralizadas em [`App\Support\Money`](app/Support/Money.php).

---

## Stack Tecnológica

| Camada | Tecnologia |
| :--- | :--- |
| **Linguagem & Runtime** | PHP 8.2+ (`declare(strict_types=1)`); imagem Render em PHP 8.3 |
| **Framework Backend** | Laravel 12.x |
| **Autenticação & Perfil** | Laravel Breeze; cadastro público desativado por padrão |
| **Frontend & UI** | Blade Templates + Tailwind CSS 3 + Alpine.js v3 |
| **Banco de Dados Principal** | PostgreSQL (Supabase/Render ou Docker) / compatível com SQLite |
| **Servidor Web / Container** | Docker & Docker Compose (`php:8.3-fpm-alpine` + `nginx:alpine` + `postgres:16-alpine`) |
| **Testes Automatizados** | PHPUnit 11.5 (Testes Unitários e de Integração/Feature) |

---

## Estrutura do Projeto

```text
QuantoCustaMinhaVida/
├── app/
│   ├── Console/Commands/
│   │   ├── ImportFinanceSpreadsheetCommand.php   # CLI: php artisan finance:import
│   │   └── PromoteUserToAdminCommand.php         # Promoção explícita, sem senha padrão
│   ├── Enums/
│   │   └── CategoryType.php                      # Enum: Income, FixedExpense, VariableExpense, Investment
│   ├── Factories/
│   │   └── RecurringTransactionFactory.php       # Factory de criação de transações do Molde Mensal
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/UserController.php          # Gestão de usuários e reset de senha (Admin)
│   │   │   ├── AnnualInvestmentController.php    # Tela independente de Investimentos (/investimentos)
│   │   │   ├── AnnualSummaryController.php       # Tela independente de Resumo Anual (/ano)
│   │   │   ├── CategoryController.php            # Gestão de Categorias, Tipos e Regra 50-30-20
│   │   │   ├── MonthlyDashboardController.php    # Controle Mensal (/dashboard, /financas/{year}/{month})
│   │   │   ├── RecurringTemplateController.php   # Gestão do Molde Mensal (/modelo-fixo)
│   │   │   └── TransactionController.php         # CRUD de lançamentos financeiros
│   │   ├── Middleware/
│   │   │   └── AdminMiddleware.php               # Proteção de rotas exclusivas de Administrador
│   │   └── Requests/                             # FormRequests de validação
│   ├── Models/
│   │   ├── Category.php
│   │   ├── ExpenseType.php
│   │   ├── Investment.php
│   │   ├── RecurringTemplate.php
│   │   ├── Transaction.php
│   │   └── User.php
│   ├── Providers/
│   │   └── AppServiceProvider.php                # Bindings de Interfaces -> Repositories e Strategies
│   ├── Repositories/
│   │   ├── Contracts/                            # Interfaces da camada de Repositório
│   │   └── Eloquent/                             # Implementações Eloquent
│   ├── Services/                                 # Camada de Negócio (Services)
│   ├── Strategies/                               # Strategy da Regra 50-30-20
│   └── Support/
│       ├── Money.php                              # Conversão e formatação em centavos
│       └── Spreadsheet/SimpleXlsxReader.php      # Leitor nativo de .xlsx sem pacotes externos
├── database/
│   ├── migrations/                               # Migrations do banco de dados
│   └── seeders/
│       └── DatabaseSeeder.php                    # Não cria usuários nem importa dados pessoais
├── docker/
│   ├── nginx/default.conf                        # Configuração do Nginx
│   └── php/php.ini                               # Configuração customizada do PHP 8.3
├── resources/views/
│   ├── admin/users/index.blade.php               # Painel Admin
│   ├── annual/index.blade.php                    # Resumo Anual (/ano)
│   ├── auth/login.blade.php                      # Tela de Login customizada
│   ├── categories/index.blade.php                # Categorias Principais, Tipos e Regra 50-30-20
│   ├── dashboard/monthly.blade.php               # Controle Mensal
│   ├── investments/annual.blade.php              # Carteira de Investimentos (/investimentos)
│   ├── profile/                                  # Meu Perfil (Dark Mode)
│   └── recurring/index.blade.php                 # Molde Mensal (/modelo-fixo)
├── routes/
│   ├── auth.php                                  # Rotas de autenticação
│   └── web.php                                   # Rotas principais e administrativas
├── tests/
│   ├── Feature/
│   │   ├── AiActionConfirmationTest.php          # Confirmação/cancelamento de ações da IA
│   │   └── FinancialWorkflowAndIsolationTest.php # Fluxos financeiros, isolamento e Admin
│   └── Unit/
│       └── MoneyAndBudgetStrategyTest.php        # Testes unitários de centavos e regra 50-30-20
├── Dockerfile
├── Dockerfile.render
├── .dockerignore
└── docker-compose.yml
```

---

## Modelagem do Banco de Dados

| Tabela | Descrição Principal | Colunas Chave |
| :--- | :--- | :--- |
| **`users`** | Usuários, permissões, metas 50-30-20 e autorização para IA | `id`, `name`, `email`, `password`, `role`, `is_admin`, `ai_data_consent_at`, metas 50-30-20 |
| **`categories`** | Categorias Principais (`group_name`) e Tipos (`name`) exclusivos de cada usuário | `id`, `user_id`, `group_name`, `name`, `type`, `color`, `icon`, `sort_order`, `is_active` |
| **`expense_types`** | Subtipos adicionais vinculados a uma categoria | `id`, `user_id`, `category_id`, `name`, `is_active` |
| **`recurring_templates`** | Itens do **Molde Mensal** injetados automaticamente a cada mês | `id`, `user_id`, `category_id`, `description`, `amount_cents`, `day_of_month`, `notes`, `is_active` |
| **`transactions`** | Lançamentos financeiros reais de cada mês/ano | `id`, `user_id`, `category_id`, `expense_type_id`, `recurring_template_id`, `year`, `month`, `occurred_on`, `description`, `amount_cents`, `notes` |
| **`investments`** | Aportes detalhados exibidos na carteira anual; podem apontar para uma transação mensal sincronizada | `id`, `user_id`, `transaction_id`, `name`, `asset_type`, `amount_cents`, `date` |
| **`chat_messages`** | Histórico do assistente, propostas de alteração pendentes e ações executadas | `id`, `user_id`, `role`, `content`, `action_type`, `action_payload`, `is_undone` |

---

## Como Executar o Projeto

### Opção 1: Execução Completa via Docker Compose (Recomendado)

1. **Clone o repositório e configure o `.env`:**
   ```bash
   cp .env.example .env
   ```

2. **Suba os containers (`app`, `web` e `db`):**
   ```bash
   docker compose up -d --build
   ```

3. **Instale as dependências, gere a chave e execute as migrations:**
   ```bash
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate
   docker compose exec app npm install
   docker compose exec app npm run build
   ```

4. **Acesse no navegador:**
   - URL: [http://localhost:8000](http://localhost:8000)

---

### Opção 2: Execução Híbrida (Banco PostgreSQL no Docker + PHP/Vite Local ou Cloud Shell)

Caso prefira rodar o servidor PHP diretamente na máquina local / Cloud Shell usando apenas o container do PostgreSQL:

1. **Suba apenas o banco PostgreSQL (porta `5433` no host):**
   ```bash
   docker compose up -d db
   ```

2. **Certifique-se de que a extensão `pdo_pgsql` está ativa no PHP local e configure no `.env`:**
   ```env
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5433
   DB_DATABASE=qcmv
   DB_USERNAME=qcmv
   DB_PASSWORD=secret
   ```

3. **Rode as migrations, compile os assets e inicie o servidor:**
   ```bash
   php artisan migrate
   npm run build
   php artisan serve --host=0.0.0.0 --port=8000
   ```

---

## Importação de Planilha Excel

O comando importa uma planilha para uma conta já existente. Ele não cria usuários nem usa nomes, e-mails, senhas ou caminhos pessoais como padrão:

```bash
php artisan finance:import "caminho/Financas.xlsx" --email="email-da-conta@example.com"
```

Por padrão, os dados existentes são preservados. Use `--fresh` somente quando quiser substituir transações e moldes recorrentes da conta; o comando pede confirmação. `--force` ignora a confirmação interativa, portanto use com cuidado. Antes de limpar dados em produção, confirme que há um backup restaurável.

---

## Produção no Render + Supabase

O serviço web usa `Dockerfile.render`, conecta ao PostgreSQL por variáveis de ambiente do Render e inicia por `docker/render/start.sh`. Configure os segredos no painel do Render, nunca no repositório:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://seu-servico.onrender.com
DB_CONNECTION=pgsql
RUN_MIGRATIONS=true
ADMIN_DEFAULT_USER_PASSWORD=
```

Configure também `APP_KEY` e as credenciais PostgreSQL do Supabase. O health check pode usar `/health/db`.

`RUN_MIGRATIONS` permite separar migrations do processo web. Em planos Render pagos, configure o **Pre-Deploy Command** como `sh docker/render/migrate.sh` e defina `RUN_MIGRATIONS=false`; assim a migration executa uma vez antes da nova versão receber tráfego, em vez de ser executada por cada réplica. O Pre-Deploy Command não está disponível para serviços Free. No piloto Free, mantenha uma única instância e o valor padrão `RUN_MIGRATIONS=true`; o Laravel aplica somente migrations ainda pendentes.

**Deploy durante uso:** serviços Free não oferecem escala horizontal nem deploy sem interrupção; uma requisição em andamento pode falhar enquanto o serviço reinicia. Faça deploy em horário de pouco uso, avise os usuários e use migrations compatíveis com a versão anterior (adicionar coluna primeiro; remover/renomear em deploy posterior). No plano pago, habilite Pre-Deploy e configure deploy somente após os testes de CI passarem. Réplicas do app melhoram disponibilidade do site, mas não duplicam nem protegem o banco Supabase.

Render Free também não fornece shell SSH para o serviço e usa filesystem efêmero. O comando de bootstrap do administrador deve ser executado por uma CLI confiável conectada ao banco de produção, com segredos fornecidos pelo ambiente e nunca gravados no repositório. Consulte [Deploys do Render](https://render.com/docs/deploys), [limitações do plano Free](https://render.com/docs/free) e [limites de conexões de saída](https://render.com/docs/outbound-connections).

Não rode `php artisan db:seed` em produção: o seeder está vazio intencionalmente e não cria usuário administrador nem importa planilhas. Em uma instalação sem administrador, execute o comando abaixo uma única vez por uma CLI confiável conectada ao banco de produção. Ele só funciona enquanto não houver um admin e pede uma senha inicial sem exibi-la no terminal:

```bash
php artisan users:create-admin "Nome do Administrador" "admin@example.com"
```

Depois de entrar, crie as demais contas pelo painel admin. Para promover uma conta existente sem criar outra, use:

```bash
php artisan users:promote-admin "email-da-conta@example.com"
```

O comando de promoção pede confirmação, não muda a senha nem remove permissões de outros administradores. Use `--force` somente em execução não interativa após conferir o endereço.

---

## Contas e senhas sem e-mail

O piloto é fechado: somente um administrador autenticado cria contas. Não há cadastro público, verificação de e-mail nem recuperação por e-mail. O painel gera uma senha temporária e a mostra uma única vez após criar a conta ou redefinir a senha. Informe-a ao usuário por um canal privado; ele pode alterá-la em **Meu Perfil**. Até a alteração, o sistema mantém um aviso com atalho para essa tela, sem bloquear o uso.

Por padrão, cada senha temporária é aleatória e única. Para usar uma senha fixa compartilhada, configure `ADMIN_DEFAULT_USER_PASSWORD` como segredo no Render; nunca coloque o valor no repositório. Uma senha compartilhada facilita o onboarding, mas qualquer pessoa que a conheça e saiba o e-mail de outra conta pode tentar acessá-la. O campo `email_verified_at` e a tabela `password_reset_tokens` permanecem no banco apenas por compatibilidade com o histórico das migrations; o fluxo da aplicação não os utiliza.

### Backups e recuperação

O plano Free do Supabase não oferece backups diários automáticos. Ainda não há exportação automática neste repositório. As opções para o piloto são:

1. **Manual antes de cada deploy/migration:** exportar com Supabase CLI/`pg_dump`, criptografar e guardar uma cópia fora do Supabase. É o paliativo mais simples, mas depende de disciplina.
2. **Agendamento em um computador confiável:** Windows Task Scheduler ou cron executa a exportação diária/semanal. O computador precisa estar ligado e a cópia deve ser enviada para armazenamento privado fora do banco.
3. **CI agendado:** um workflow privado pode executar a exportação usando credenciais em secrets e enviar o dump criptografado para armazenamento externo. Não grave dados financeiros em Git, logs ou artefatos sem criptografia.
4. **Plano pago do Supabase:** backups diários gerenciados; Point-in-Time Recovery pode ser contratado quando a necessidade de recuperação mais precisa justificar o custo.

Defina retenção, por exemplo, sete cópias diárias e quatro semanais, e teste restauração em outro banco. Uma réplica sincronizada não substitui backup: exclusões e corrupção também podem ser replicadas. Exportações CSV da aplicação ajudam a recuperar registros, mas não substituem um dump restaurável do banco. Backups do banco não incluem objetos da Supabase Storage. Consulte [Backups do Supabase](https://supabase.com/docs/guides/platform/backups).

### Modo de manutenção

O projeto ainda não tem um botão de manutenção no painel. `php artisan down` não é uma solução prática no Render Free: o plano não fornece shell remoto e o filesystem da aplicação é efêmero. Um modo de manutenção controlado pelo admin e persistido no Supabase pode mostrar uma tela clara e bloquear gravações antes do deploy, mas não elimina a interrupção enquanto o serviço Free reinicia.

---

## Mapa de Rotas

| Método | URI | Nome da Rota | Descrição |
| :--- | :--- | :--- | :--- |
| `GET` | `/dashboard` | `dashboard` | Abre o Controle Mensal do mês/ano atual |
| `GET` | `/financas/{year?}/{month?}` | `dashboard.monthly` | Controle Mensal de um mês/ano específico (injeta o Molde Mensal automaticamente) |
| `POST` | `/lancamentos` | `transactions.store` | Cria um novo lançamento financeiro no mês |
| `PUT` | `/lancamentos/{transaction}` | `transactions.update` | Atualiza um lançamento existente |
| `DELETE` | `/lancamentos/{transaction}` | `transactions.destroy` | Remove um lançamento |
| `GET` | `/investimentos/{year?}` | `investments.annual` | **Tela Independente:** Carteira e evolução anual de Investimentos |
| `GET` | `/ano/{year?}` | `annual.summary` | **Tela Independente:** Resumo Anual consolidado (Jan–Dez) |
| `GET` | `/modelo-fixo` | `recurring-templates.index` | Gerenciamento do Molde Mensal recorrente |
| `POST` | `/modelo-fixo` | `recurring-templates.store` | Adiciona item ao Molde Mensal |
| `PUT` | `/modelo-fixo/{id}` | `recurring-templates.update` | Edita item do Molde Mensal |
| `DELETE` | `/modelo-fixo/{id}` | `recurring-templates.destroy` | Remove item do Molde Mensal |
| `GET` | `/categorias` | `categories.index` | Gestão de Categorias Principais, Tipos e Regra 50-30-20 |
| `POST` | `/categorias` | `categories.store` | Adiciona novo Tipo em categoria existente ou cria nova Categoria Principal |
| `PUT` | `/categorias/bloco` | `categories.groups.update` | Renomeia ou altera cor/natureza de uma Categoria Principal |
| `PUT` | `/categorias/{category}` | `categories.update` | Renomeia ou altera cor de um Tipo específico |
| `DELETE` | `/categorias/{category}` | `categories.destroy` | Remove ou arquiva um Tipo |
| `PATCH` | `/categorias/regra-orcamento` | `categories.budget-rule.update` | Atualiza os percentuais da Regra 50-30-20 do usuário |
| `GET` | `/admin/users` | `admin.users.index` | **Painel Admin:** Listagem e criação de usuários |
| `POST` | `/admin/users` | `admin.users.store` | **Painel Admin:** Cadastra um novo usuário |
| `POST` | `/admin/users/{user}/reset-password` | `admin.users.reset-password` | **Painel Admin:** Gera senha temporária e a exibe uma única vez ao administrador |
| `GET` | `/chat-ai/history` | `chat-ai.history` | Histórico do assistente do usuário autenticado |
| `POST` | `/chat-ai/send` | `chat-ai.send` | Envia uma mensagem ao Gemini |
| `POST` | `/chat-ai/consent` | `chat-ai.consent.update` | Registra ou revoga a autorização de envio de dados ao Gemini |
| `POST` | `/chat-ai/confirm/{messageId}` | `chat-ai.confirm` | Confirma uma alteração proposta pelo assistente |
| `POST` | `/chat-ai/cancel/{messageId}` | `chat-ai.cancel` | Cancela uma alteração proposta pelo assistente |
| `POST` | `/chat-ai/undo/{messageId}` | `chat-ai.undo` | Desfaz uma ação confirmada |
| `POST` | `/chat-ai/clear` | `chat-ai.clear` | Apaga o histórico do assistente do usuário autenticado |
| `GET` | `/profile` | `profile.edit` | Configurações da conta e alteração da própria senha |

---

## Testes Automatizados

A suíte de testes automatizados valida tanto as regras matemáticas unitárias quanto os fluxos completos de ponta a ponta (incluindo isolamento entre usuários e segurança do Painel Admin):

```bash
php artisan test
```

### Cobertura da Suíte
- **[`Tests\Unit\MoneyAndBudgetStrategyTest`](tests/Unit/MoneyAndBudgetStrategyTest.php):**
  - Conversão exata de formatos monetários (`R$ 1.011,25`, `150,50`, `333`) para centavos (`int`) e formatação inversa.
  - Cálculo preciso da Regra 50-30-20 em centavos sem perda de arredondamento.
- **[`Tests\Feature\FinancialWorkflowAndIsolationTest`](tests/Feature/FinancialWorkflowAndIsolationTest.php):**
  - Criação automática das categorias padrão ao registrar um novo usuário.
  - Injeção automática do Molde Mensal ao abrir um mês (inclusive adicionando novos itens do molde em meses já iniciados sem duplicar lançamentos).
  - Adição de novos Tipos dentro de Categorias existentes (ex: `Gasolina Aditivada` em `Despesas Fixas`) e criação de novas Categorias Principais personalizadas.
  - Isolamento multiusuário estrito (`403 Forbidden` ao tentar manipular dados de outro usuário e invisibilidade total de categorias/transações alheias).
  - Controle de acesso ao Painel Admin, criação de contas e redefinição de senha temporária sem envio de e-mail.
- **[`Tests\Feature\AiActionConfirmationTest`](tests/Feature/AiActionConfirmationTest.php):**
  - Propostas da IA não alteram dados financeiros antes da confirmação; criação de grupo de categorias, upload consentido de comprovante sem persistir a imagem, revisão de vários campos, sincronização da carteira e confirmação repetida.
- **`Tests\Feature\Auth\*` & `Tests\Feature\ProfileTest`:**
  - Autenticação, cadastro público desativado, atualização de perfil, troca de senha e exclusão de conta.
