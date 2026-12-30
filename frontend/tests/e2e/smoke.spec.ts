import { expect, test } from '@playwright/test';

const apiBase = (process.env.PLAYWRIGHT_API_URL ?? 'http://localhost:8000/api').replace(/\/+$/, '');
const apiRoot = apiBase.replace(/\/api$/, '');

test.describe('DocSchema AI E2E Smoke', () => {
  test('responde nos healthchecks com headers de segurança', async ({ request }) => {
    const up = await request.get(`${apiRoot}/up`);
    expect(up.status()).toBe(200);

    const health = await request.get(`${apiBase}/health`);
    expect(health.status()).toBe(200);
    expect(health.headers()['x-content-type-options']).toBe('nosniff');
    expect(health.headers()['x-frame-options']).toBe('DENY');
    expect(health.headers()['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(health.headers()['permissions-policy']).toContain('camera=()');

    const body = await health.json();
    expect(body.status).toBe('ok');
    expect(body.service).toBe('docschema-ai-api');
  });

  test('carrega SPA, templates do PostgreSQL e navega entre as abas sem erros', async ({
    page,
    request,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    const templatesRes = await request.get(`${apiBase}/templates`);
    expect(templatesRes.status()).toBe(200);
    const templatesBody = await templatesRes.json();
    expect(Array.isArray(templatesBody.data)).toBe(true);
    expect(templatesBody.data.length).toBeGreaterThanOrEqual(9);

    const samplesRes = await request.get(`${apiBase}/samples`);
    expect(samplesRes.status()).toBe(200);

    await page.goto('/');

    await expect(page.getByRole('heading', { name: 'DocSchema AI' })).toBeVisible();

    await page.getByRole('button', { name: /Lotes/ }).click();
    await page.getByRole('button', { name: /Telemetria/ }).click();
    await page.getByRole('button', { name: /Integrações/ }).click();
    await page.getByRole('button', { name: /Extração/ }).click();

    await page.getByRole('button', { name: /Novo template/ }).click();
    await expect(page.getByRole('button', { name: /Cancelar|Fechar/i }).first()).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('protege /api/v1 com Sanctum, aplica rate limit e bloqueia SSRF em webhooks', async ({
    request,
  }) => {
    const unauthorized = await request.get(`${apiBase}/v1/templates`);
    expect(unauthorized.status()).toBe(401);

    const createdKey = await request.post(`${apiBase}/api-keys`, {
      data: { name: 'Playwright E2E Key', expires_in_days: 7 },
    });
    expect(createdKey.status()).toBe(201);
    expect(createdKey.headers()['x-ratelimit-limit']).toBe('30');

    const keyBody = await createdKey.json();
    const tokenId: number = keyBody.data.id;
    const plainToken: string = keyBody.meta.plain_text_token;
    expect(plainToken).toBeTruthy();

    try {
      const authorized = await request.get(`${apiBase}/v1/templates`, {
        headers: { Authorization: `Bearer ${plainToken}` },
      });
      expect(authorized.status()).toBe(200);
      const v1Body = await authorized.json();
      expect(v1Body.data.length).toBeGreaterThan(0);
    } finally {
      const deleted = await request.delete(`${apiBase}/api-keys/${tokenId}`);
      expect(deleted.status()).toBe(204);
    }

    const revoked = await request.get(`${apiBase}/v1/templates`, {
      headers: { Authorization: `Bearer ${plainToken}` },
    });
    expect(revoked.status()).toBe(401);

    const ssrf = await request.post(`${apiBase}/webhooks`, {
      data: {
        name: 'SSRF Test',
        url: 'http://169.254.169.254/latest/meta-data/',
        events: ['extraction.completed'],
      },
    });
    expect(ssrf.status()).toBe(422);
  });
});