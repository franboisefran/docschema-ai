![CI](https://github.com/franboisefran/docschema-ai/actions/workflows/ci.yml/badge.svg)

# DocSchema AI

Aplicação full-stack para extração estruturada de dados de documentos PDF com schemas dinâmicos, processamento assíncrono em fila, revisão humana, exportação e documentação interativa da API

## Funcionalidades

* **Templates/Schemas dinâmicos:** criação, edição, listagem e remoção de schemas em `/api/templates`, já iniciando com 9 modelos prontos (*Fatura*, *Currículo*, *Notificação*, *Artigo científico*, *Contrato*, *Edital*, *Ficha Técnica*, *Certificação* e *Detecção automática* para PDFs genéricos);
* **Extração assíncrona com fila:** envio de PDFs via `/api/extractions` enfileirado no Redis e processado em background pelo worker do Laravel com integração ao Gemini AI;
* **Revisão humana e reprocessamento:** conferência e edição campo a campo dos dados extraídos, visualização do PDF original (`/api/extractions/{id}/file`), reexecução de jobs (`/api/extractions/{id}/retry`) e remoção (`/api/extractions/{id}`);
* **Exportação de resultados:** visualização estruturada ou em JSON, cópia rápida e exportação em CSV;
* **Documentação OpenAPI:** especificações e interface interativa geradas automaticamente via `dedoc/scramble` em `/docs/api` e `/docs/api.json`;
* **Temas editoriais:** alternância entre os modos **Arquivo Retrô** (com textura pontilhada e paleta em vinho, ocre, sálvia e marrom) e **Editorial Noturno** (escuro, com bordas em cacau e destaques em vinho/âmbar), além de rodapé com autoria

## Arquitetura e fluxo

```mermaid
flowchart LR
    U[Usuário / Navegador] -->|Upload PDF e revisão| FE[Frontend<br/>React 19 + Vite :5173]
    FE -->|REST API :8000<br/>202 Accepted + Polling| API[Laravel 13 API]
    API -->|Salva PDF| ST[(Local Storage)]
    API -->|Persiste job +<br/>schema_snapshot| PG[(PostgreSQL 16)]
    API -->|Enfileira Job| R[(Redis 7)]

    R -->|Consome fila| W[Laravel Queue Worker]
    ST -.->|Lê PDF| W
    W -->|Texto + JSON Schema| G[Gemini AI]
    G -->|Campos + confiança + avisos| W
    W -->|Atualiza status e dados| PG

## Stack tecnológica

* **Backend:** PHP 8.3, Laravel 13, `smalot/pdfparser` — API REST, arquitetura por domínio (`AiExtractorDriver`, DTOs `readonly`, Enums), parsing de PDF e fila assíncrona
* **Documentação:** `dedoc/scramble` — especificação OpenAPI 3.1 e UI interativa em `/docs/api`
* **IA / Extração:** Google Gemini API — extração estruturada com `responseSchema` (JSON Schema dinâmico), score de confiança e avisos por campo
* **Frontend:** React 19, TypeScript, Vite 8, Lucide — revisão lado a lado do PDF, exportação JSON/CSV e temas (*Arquivo retrô* e *Editorial noturno*)
* **Banco e Fila:** PostgreSQL 16 (`jsonb`), Redis 7 (`phpredis`) — templates, snapshots imutáveis de schema e processamento assíncrono com retries
* **Qualidade e Infra:** Docker, Docker Compose, PHPUnit 12, GitHub Actions — ambiente containerizado com healthchecks e pipeline de CI
```[cite: 2]

## Como executar com Docker Compose

1. Crie o arquivo de ambiente do backend a partir do exemplo:

   ```bash
   cp backend/.env.example backend/.env
   ```

2. Preencha `GEMINI_API_KEY` (e ajuste variáveis opcionais, se necessário) dentro de `backend/.env`

3. Na raiz do projeto, suba todos os serviços (PostgreSQL, Redis, API, Worker e Frontend):

   ```bash
   docker compose up --build -d
   ```

4. Acesse os serviços:
   * **Aplicação web:** `http://localhost:5173`
   * **API REST:** `http://localhost:8000/api`
   * **Documentação da API (Scramble):** `http://localhost:8000/docs/api`

## Capturas de tela

### Modo Arquivo Retrô
![Interface do DocSchema AI no tema claro Arquivo Retrô](docs/screenshot-light.png)

### Modo Editorial Noturno
![Interface do DocSchema AI no tema escuro Editorial Noturno](docs/screenshot-dark.png)

## Autoria

Desenvolvido por **Fran** — [@franboisefran](https://github.com/franboisefran)
