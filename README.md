![CI](https://github.com/franboisefran/docschema-ai/actions/workflows/ci.yml/badge.svg)

# DocSchema AI

Aplicação full-stack para extração estruturada de dados de documentos PDF com schemas dinâmicos, processamento assíncrono em fila, revisão humana, exportação e documentação interativa da API

## Funcionalidades

* **Templates/Schemas dinâmicos:** criação, edição, listagem e remoção de schemas em `/api/templates`, já iniciando com 9 modelos prontos (*Fatura*, *Currículo*, *Notificação*, *Artigo científico*, *Contrato*, *Edital*, *Ficha Técnica*, *Certificação* e *Detecção automática* para PDFs genéricos);
* **Extração assíncrona com fila:** envio de PDFs via `/api/extractions` enfileirado no Redis e processado em background pelo worker do Laravel com integração ao Gemini AI;
* **Revisão humana e reprocessamento:** conferência e edição campo a campo dos dados extraídos, visualização do PDF original (`/api/extractions/{id}/file`), reexecução de jobs (`/api/extractions/{id}/retry`) e remoção (`/api/extractions/{id}`);
* **Exportação de resultados:** visualização estruturada ou em JSON, cópia rápida e exportação em CSV;
* **Documentação OpenAPI:** especificações e interface interativa geradas automaticamente via `dedoc/scramble` em `/docs/api` e `/docs/api.json`;
* **Temas editoriais:** alternância entre os modos **Arquivo retrô** (com textura pontilhada e paleta em vinho, ocre, sálvia e marrom) e **Editorial noturno** (escuro, com bordas em cacau e destaques em vinho/âmbar), além de rodapé com autoria

## Arquitetura e fluxo

```mermaid
flowchart LR
    U[Usuário / Navegador] -->|React + Vite :5173| FE[Frontend]
    FE -->|REST API :8000| API[Laravel 11 API]
    API -->|Enfileira Job| R[(Redis)]
    R -->|Consome fila| W[Laravel Queue Worker]
    W -->|Extração estruturada| G[Gemini AI]
    API <-->|Persiste templates e extrações| PG[(PostgreSQL)]
    W <-->|Atualiza status e campos| PG
```

## Stack tecnológica

* **Backend:** Laravel 11, PHP 8.3, `dedoc/scramble`
* **Frontend:** React, Vite, CSS custom properties (temas *Arquivo retrô* e *Editorial noturno*)
* **Banco e fila:** PostgreSQL 16, Redis 7
* **Infraestrutura local:** Docker e Docker Compose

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
