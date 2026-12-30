<div align="center">

<img src="assets/social-preview.png" alt="DocSchema AI Banner" width="100%" />

# 📄 DocSchema AI

*Plataforma full-stack para extração estruturada de dados a partir de PDFs com schemas dinâmicos versionados, validação determinística, auto-reparo, processamento em lote, telemetria e webhooks assinados*

<p>
  <a href="#sobre">sobre</a> •
  <a href="#capturas">capturas</a> •
  <a href="#arquitetura">arquitetura</a> •
  <a href="#funcionalidades">funcionalidades</a> •
  <a href="#seguranca">segurança</a> •
  <a href="#stack">stack</a> •
  <a href="#rodar">rodar localmente</a> •
  <a href="#producao">produção</a> •
  <a href="#testes">testes</a>
</p>

<p>
  <a href="https://github.com/franboisefran/docschema-ai/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/franboisefran/docschema-ai/ci.yml?branch=main&style=for-the-badge&label=CI&labelColor=18181B" alt="CI" /></a>
  <img src="https://img.shields.io/badge/OPENAPI-3.1-85EA2D?style=for-the-badge&labelColor=18181B" alt="OpenAPI 3.1" />
  <img src="https://img.shields.io/badge/LICENSE-MIT-FACC15?style=for-the-badge&labelColor=18181B" alt="MIT License" />
</p>

<p>
  <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&labelColor=18181B" alt="PHP 8.3" />
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&labelColor=18181B" alt="Laravel 13" />
  <img src="https://img.shields.io/badge/React-19-61DAFB?style=for-the-badge&labelColor=18181B" alt="React 19" />
  <img src="https://img.shields.io/badge/TypeScript-6.0-3178C6?style=for-the-badge&labelColor=18181B" alt="TypeScript" />
  <img src="https://img.shields.io/badge/PostgreSQL-16-4169E1?style=for-the-badge&labelColor=18181B" alt="PostgreSQL 16" />
  <img src="https://img.shields.io/badge/Redis-7-DC382D?style=for-the-badge&labelColor=18181B" alt="Redis 7" />
  <img src="https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&labelColor=18181B" alt="Docker Compose" />
  <img src="https://img.shields.io/badge/Playwright-E2E-2EAD33?style=for-the-badge&labelColor=18181B" alt="Playwright E2E" />
</p>

</div>

---

<a id="sobre"></a>
## 💻 Sobre o projeto

O **DocSchema AI** transforma documentos PDF não estruturados em dados tipados e auditáveis — permitindo criar schemas versionados com campos ricos (listas e tabelas), executar extrações assíncronas unitárias ou em lote, validar resultados de forma determinística com auto-reparo automático, revisar lado a lado com o PDF original e integrar tudo via API autenticada (Sanctum) e webhooks assinados com HMAC-SHA256

A interface oferece alternância entre dois temas editoriais (**Arquivo Retrô** e **Editorial Noturno**) pensados para leitura prolongada, revisão campo a campo e acompanhamento de métricas de qualidade e custo

---

<a id="capturas"></a>
## 📸 Capturas de tela

| Extração e revisão humana (Arquivo Retrô) | Processamento em lote |
| :---: | :---: |
| ![Extração e revisão humana](assets/extracao.png) | ![Processamento em lote](assets/lotes.png) |

| Telemetria e qualidade | Integrações (Webhooks e API Keys) |
| :---: | :---: |
| ![Telemetria e qualidade](assets/telemetria.png) | ![Integrações](assets/integracao.png) |

| Modo Editorial Noturno |
| :---: |
| ![Modo Editorial Noturno](assets/screenshot-dark.png) |

---

<a id="arquitetura"></a>
## 🧭 Arquitetura e fluxo

```mermaid
flowchart LR
    U[Usuário / Navegador] -->|Upload 1 PDF, Lote ou Revisão| FE[Frontend<br/>React 19 + Vite / Nginx]
    EXT[Sistemas Externos] -->|Bearer Token Sanctum<br/>/api/v1/*| API
    FE -->|REST API<br/>202 Accepted + Polling| API[Laravel 13 API<br/>Rate Limit + SHA-256 Cache]
    API -->|Salva PDF| ST[(Local Storage)]
    API -->|Persiste job, lote e<br/>schema_snapshot| PG[(PostgreSQL 16)]
    API -->|Enfileira Job / Batch| R[(Redis 7)]

    R -->|Consome fila| W[Laravel Queue Worker<br/>Budget Guard + Validador]
    ST -.->|Lê PDF| W
    W -->|Texto isolado + JSON Schema<br/>+ Loop de Auto-reparo| G[Gemini AI]
    G -->|Campos + confiança + tokens| W
    W -->|Atualiza status, métricas e alertas| PG
    W -->|Dispara eventos assinados| WH[Webhooks HMAC-SHA256<br/>Anti-SSRF Guard]
```

---

<a id="funcionalidades"></a>
## 🗂️ Funcionalidades

- **Templates/Schemas dinâmicos e versionados:** criação, edição, histórico e restauração de versões em `/api/templates`, com suporte a até 50 campos, 14 tipos (`string`, `number`, `integer`, `boolean`, `date`, `enum`, `cpf_cnpj`, `currency`, `percentage`, `email`, `phone`, `url`, `string_list` e `table` com colunas configuráveis), agrupamento por seções e 11 modelos prontos (*Fatura*, *Currículo*, *Notificação*, *Artigo científico*, *Contrato*, *Edital*, *Ficha Técnica*, *Certificação*, *Boleto/Comprovante bancário*, *Laudo/Relatório técnico* e *Detecção automática*);
- **Validação determinística e auto-reparo:** conferência automática pós-IA de CPF/CNPJ, formatos semânticos, limite de confiança e regras cruzadas (`date_gte`, `number_lte`, `table_sum_matches`); inconsistências disparam passagens de auto-reparo no worker antes de sinalizar revisão humana (`needs_review`);
- **Extração assíncrona, lotes e cache SHA-256:** envio unitário (`/api/extractions`) ou em lote de até 20 PDFs (`/api/batches` via `Bus::batch` no Redis), deduplicação idempotente por hash SHA-256 (reaproveitamento instantâneo com 0 tokens) e PDFs de amostra gerados dinamicamente para teste em 1 clique;
- **Revisão humana, Diff e exportação:** edição campo a campo (incluindo listas e tabelas) lado a lado com o PDF original, cálculo automático de diff (*IA × Humano*), reprocessamento e exportação em JSON e CSV (individual ou por lote);
- **Telemetria de qualidade e custo:** dashboard em `/api/metrics` com taxa de acerto direto, taxa de recuperação do auto-reparo, tempo médio, consumo de tokens, custo estimado em USD, alertas mais frequentes e campos mais corrigidos manualmente;
- **Integrações (Webhooks + API Keys):** disparo assíncrono de webhooks assinados com HMAC-SHA256 (`X-DocSchema-Signature` e `X-DocSchema-Timestamp`), logs de entrega com reenvio manual e emissão/revogação de Bearer Tokens via Laravel Sanctum para a API `/api/v1/*`;
- **Documentação OpenAPI interativa:** especificação OpenAPI 3.1 gerada via `dedoc/scramble` disponível em `/docs/api`

---

<a id="seguranca"></a>
## 🛡️ Segurança e hardening

- **Guardrails de IA e custo:** teto de caracteres na entrada (`AI_MAX_INPUT_CHARS`), limite de saída no modelo (`maxOutputTokens`), *circuit breaker* de orçamento e tokens diários (`AiBudgetGuard`) e rate limiting via Redis nas rotas de extração, lote, amostra, retry e integrações (`/webhooks` e `/api-keys`);
- **Proteção anti-SSRF nos webhooks:** validação de URL e DNS bloqueando IPs privados/reservados, `localhost`, hosts internos de rede/Docker e redirecionamentos HTTP, além de `secret` criptografado em repouso no PostgreSQL;
- **Hardening de borda e cabeçalhos:** middleware global `SecurityHeaders` (`X-Content-Type-Options: nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`), suporte a `TRUSTED_PROXIES` e `CORS_ALLOWED_ORIGINS` configuráveis por ambiente, respostas `401 JSON` consistentes na `/api/v1/*` e sanitização de mensagens internas quando `APP_DEBUG=false`;
- **Defesa contra injeção:** isolamento do texto do PDF em delimitadores contra *Prompt Injection*, neutralização de *CSV Formula Injection* nas exportações (backend e frontend) e headers restritivos no streaming de PDF (`nosniff`, `no-referrer`, CSP sem scripts);
- **Produção e auditoria contínua:** stack multi-stage dedicada (**PHP 8.3-FPM** com OPcache e workers não-root + **Nginx `stable-alpine`**) validada com Trivy (0 CVEs corrigíveis `HIGH`/`CRITICAL`), além de `composer audit`, `npm audit --omit=dev`, **45 testes PHPUnit rodando contra PostgreSQL 16** e testes **E2E em Playwright** no GitHub Actions

---

<a id="stack"></a>
## 🔧 Stack

| Camada | Tecnologias |
| :--- | :--- |
| **Back-end** | PHP 8.3, Laravel 13, Laravel Sanctum, `smalot/pdfparser`, `poppler-utils`, Queues & Batches (`redis`) |
| **IA & Documentação** | Google Gemini API (`responseSchema` dinâmico + telemetria), `dedoc/scramble` (OpenAPI 3.1) |
| **Front-end** | React 19, TypeScript 6, Vite 8, Lucide Icons |
| **Banco & Filas** | PostgreSQL 16 (`jsonb`), Redis 7 (`phpredis`) |
| **Infra & Qualidade** | Docker Compose (dev & produção com PHP-FPM + Nginx), PHPUnit 12, Playwright (E2E), Laravel Pint, ESLint 10, GitHub Actions |

---

<a id="rodar"></a>
## 🚀 Rodando localmente com Docker

### Pré-requisitos
- Docker e Docker Compose

### Passo a passo

1. **Clone o repositório e configure o ambiente do back-end:**
   ```bash
   git clone https://github.com/franboisefran/docschema-ai.git
   cd docschema-ai
   cp backend/.env.example backend/.env
   ```

2. **Preencha `GEMINI_API_KEY`** (e ajuste os limites de orçamento/rate limit, se desejar) dentro de `backend/.env`.

3. **Suba todos os serviços (`postgres`, `redis`, `api`, `worker` e `frontend`):**
   ```bash
   docker compose up --build -d
   ```

4. **Acesse os serviços:**
   - **Aplicação web:** `http://localhost:5173`
   - **API REST:** `http://localhost:8000/api`
   - **API autenticada (Sanctum):** `http://localhost:8000/api/v1`
   - **Healthcheck:** `http://localhost:8000/up`
   - **Documentação da API (Scramble):** `http://localhost:8000/docs/api`

---

<a id="producao"></a>
## 📦 Build e stack de produção

O projeto inclui um `Dockerfile.prod` multi-stage (`api` com PHP 8.3-FPM + OPcache + `poppler-utils` e `web` com Nginx `stable-alpine` servindo o SPA React e roteando `/api`, `/docs`, `/sanctum` e `/up` na mesma origem) e um `docker-compose.prod.yml` com healthchecks e volumes persistentes:

```bash
cp .env.production.example .env.production
# Preencha APP_KEY, APP_URL, DB_PASSWORD, GEMINI_API_KEY, TRUSTED_PROXIES e CORS_ALLOWED_ORIGINS

docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec api php artisan migrate --seed --force
```

---

<a id="testes"></a>
## 📊 Testes e qualidade de código

```bash
# Back-end: 45 testes contra PostgreSQL 16 (mesmo perfil do CI) + formatação
docker compose exec api ./vendor/bin/phpunit -c phpunit.pgsql.xml
docker compose exec api ./vendor/bin/pint --test

# Front-end: ESLint, TypeScript, build de produção e testes E2E (Playwright)
cd frontend && npm run lint && npm run build && npm run test:e2e

# Auditoria de vulnerabilidades em dependências
docker compose exec api composer audit --no-interaction
docker compose exec frontend npm audit --omit=dev
```

---

<p align="center">
  Feito com ☕ e carimbos retrô por <a href="https://franboisefran.github.io/thats_that_me_fran/">Fran</a> • <a href="https://github.com/franboisefran">GitHub</a> • <a href="https://www.linkedin.com/in/francielleferrari/">LinkedIn</a>
</p>
