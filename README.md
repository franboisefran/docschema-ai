![CI](https://github.com/franboisefran/docschema-ai/actions/workflows/ci.yml/badge.svg)

# DocSchema AI

Plataforma full-stack para extração estruturada de dados a partir de documentos PDF com schemas dinâmicos versionados, validação determinística, auto-reparo automático, processamento em lote, telemetria, webhooks assinados e API autenticada

## Funcionalidades

- **Templates/Schemas dinâmicos e versionados:** criação, edição, histórico e restauração de versões em `/api/templates`, com suporte a até 50 campos, 14 tipos (`string`, `number`, `integer`, `boolean`, `date`, `enum`, `cpf_cnpj`, `currency`, `percentage`, `email`, `phone`, `url`, `string_list` e `table` com colunas configuráveis), agrupamento por seções e 9 modelos prontos (*Fatura*, *Currículo*, *Notificação*, *Artigo científico*, *Contrato*, *Edital*, *Ficha Técnica*, *Certificação* e *Detecção automática*);
- **Validação determinística e auto-reparo:** conferência automática pós-IA de CPF/CNPJ, formatos semânticos, limite de confiança e regras cruzadas (`date_gte`, `number_lte`, `table_sum_matches`); inconsistências disparam passagens de auto-reparo no worker antes de sinalizar revisão humana (`needs_review`);
- **Extração assíncrona, lotes e cache SHA-256:** envio unitário (`/api/extractions`) ou em lote de até 20 PDFs (`/api/batches` via `Bus::batch` no Redis), deduplicação idempotente por hash SHA-256 (reaproveitamento instantâneo com 0 tokens) e PDFs de amostra gerados dinamicamente para teste em 1 clique;
- **Revisão humana, Diff e exportação:** edição campo a campo (incluindo listas e tabelas) lado a lado com o PDF original, cálculo automático de diff (*IA × Humano*), reprocessamento e exportação em JSON e CSV (individual ou por lote);
- **Telemetria de qualidade e custo:** dashboard em `/api/metrics` com taxa de acerto direto, taxa de recuperação do auto-reparo, tempo médio, consumo de tokens, custo estimado em USD, alertas mais frequentes e campos mais corrigidos manualmente;
- **Integrações (Webhooks + API Keys):** disparo assíncrono de webhooks assinados com HMAC-SHA256 (`X-DocSchema-Signature` e `X-DocSchema-Timestamp`), logs de entrega com reenvio manual e emissão/revogação de Bearer Tokens via Laravel Sanctum para a API `/api/v1/*`;
- **Documentação OpenAPI e temas editoriais:** especificação interativa via `dedoc/scramble` em `/docs/api` e alternância entre os modos **Arquivo Retrô** e **Editorial Noturno**

## Segurança & Hardening

- **Guardrails de IA e custo:** teto de caracteres na entrada (`AI_MAX_INPUT_CHARS`), limite de saída no modelo (`maxOutputTokens`), *circuit breaker* de orçamento e tokens diários (`AiBudgetGuard`) e rate limiting via Redis nas rotas de extração, lote, amostra e retry;
- **Proteção anti-SSRF nos webhooks:** validação de URL e DNS bloqueando IPs privados/reservados, `localhost`, hosts internos de rede/Docker e redirecionamentos HTTP, além de `secret` criptografado em repouso no PostgreSQL;
- **Defesa contra injeção e vazamentos:** isolamento do texto do PDF em delimitadores contra *Prompt Injection*, neutralização de *CSV Formula Injection* nas exportações (backend e frontend), headers seguros no streaming de PDF (`nosniff`, `no-referrer`, CSP sem scripts) e sanitização de mensagens de erro internas quando `APP_DEBUG=false`

## Arquitetura e fluxo

```mermaid
flowchart LR
    U[Usuário / Navegador] -->|Upload 1 PDF, Lote ou Revisão| FE[Frontend<br/>React 19 + Vite :5173]
    EXT[Sistemas Externos] -->|Bearer Token Sanctum<br/>/api/v1/*| API
    FE -->|REST API :8000<br/>202 Accepted + Polling| API[Laravel 13 API<br/>Rate Limit + SHA-256 Cache]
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

## Stack tecnológica

- **Backend:** PHP 8.3, Laravel 13, Laravel Sanctum, `smalot/pdfparser` — API REST (`/api` e `/api/v1`), arquitetura por domínio (`AiExtractorDriver`, validadores determinísticos, DTOs `readonly`, Enums), filas e lotes assíncronos;
- **Documentação:** `dedoc/scramble` — especificação OpenAPI 3.1 e UI interativa em `/docs/api`;
- **IA/Extração:** Google Gemini API — extração estruturada com `responseSchema` dinâmico, score de confiança, auto-reparo e telemetria de tokens/custo;
- **Frontend:** React 19, TypeScript, Vite 8, Lucide — editor de campos ricos (listas/tabelas), visualização lado a lado do PDF, abas de Lotes, Telemetria e Integrações, exportação JSON/CSV e temas (*Arquivo Retrô* e *Editorial Noturno*);
- **Banco e fila:** PostgreSQL 16 (`jsonb`), Redis 7 (`phpredis`) — schemas versionados, snapshots imutáveis, rate limiting, processamento em lote e entrega de webhooks com retries;
- **Qualidade e infra:** Docker, Docker Compose, PHPUnit 12 (42 testes Unit + Feature), Laravel Pint, ESLint e GitHub Actions

## Como executar com Docker Compose

1. Crie o arquivo de ambiente do backend a partir do exemplo:

   ```bash
   cp backend/.env.example backend/.env
   ```

2. Preencha `GEMINI_API_KEY` (e ajuste os limites de orçamento/rate limit, se desejar) dentro de `backend/.env`

3. Na raiz do projeto, suba todos os serviços (PostgreSQL, Redis, API, Worker e Frontend):

   ```bash
   docker compose up --build -d
   ```

4. Acesse os serviços:
   - **Aplicação web:** `http://localhost:5173`
   - **API REST:** `http://localhost:8000/api`
   - **API autenticada (Sanctum):** `http://localhost:8000/api/v1`
   - **Documentação da API (Scramble):** `http://localhost:8000/docs/api`

## Testes e qualidade

```bash
# Backend (42 testes Unit + Feature) e formatação
docker compose exec api php artisan test
docker compose exec api ./vendor/bin/pint --test

# Frontend (ESLint + TypeScript + Build de produção)
docker compose exec frontend npm run lint
docker compose exec frontend npm run build
```

## Capturas de tela

### Extração e revisão humana (Modo Arquivo Retrô)
![Tela de extração e revisão de campos do DocSchema AI no tema claro Arquivo Retrô](assets/extracao.png)

### Processamento em lote
![Tela de processamento em lote com barra de progresso, alertas e exportação CSV/JSON](assets/lotes.png)

### Telemetria e qualidade
![Painel de telemetria com taxa de acerto direto, tokens consumidos e custo estimado](assets/telemetria.png)

### Integrações (Webhooks e Chaves de API)
![Tela de configuração de webhooks assinados com HMAC-SHA256 e geração de chaves de API Sanctum](assets/integracao.png)

### Modo Editorial Noturno
![Interface do DocSchema AI no tema escuro Editorial Noturno](assets/screenshot-dark.png)
## Autoria

Desenvolvido por **Fran** — [@franboisefran](https://github.com/franboisefran)