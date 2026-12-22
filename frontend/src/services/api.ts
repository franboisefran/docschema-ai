import type {
  ApiKeyItem,
  ExtractionBatch,
  ExtractionJob,
  ExtractionTemplate,
  FieldValue,
  MetricsData,
  SampleDocument,
  SchemaField,
  TemplateVersion,
  ValidationRule,
  WebhookDelivery,
  WebhookEndpoint,
} from '../types/extraction';

export const API_BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api';

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(`${API_BASE}${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      ...(init?.headers ?? {}),
    },
  });

  if (response.status === 204) {
    return undefined as T;
  }

  const payload = await response.json().catch(() => null);

  if (!response.ok) {
    const firstError =
      payload?.errors && typeof payload.errors === 'object'
        ? Object.values(payload.errors).flat()[0]
        : null;
    const message =
      (typeof firstError === 'string' ? firstError : null) ??
      payload?.message ??
      `Erro HTTP ${response.status}`;
    throw new Error(message);
  }

  return payload as T;
}

export interface TemplatePayload {
  name: string;
  description?: string;
  change_note?: string;
  confidence_threshold?: number;
  validation_rules?: ValidationRule[];
  fields: SchemaField[];
}

export interface WebhookPayload {
  name: string;
  url: string;
  secret?: string;
  events: string[];
  extraction_template_id?: string | null;
  is_active?: boolean;
}

export async function listTemplates(): Promise<ExtractionTemplate[]> {
  const res = await request<{ data: ExtractionTemplate[] }>('/templates');
  return res.data;
}

export async function listTemplateVersions(id: string): Promise<TemplateVersion[]> {
  const res = await request<{ data: TemplateVersion[] }>(`/templates/${id}/versions`);
  return res.data;
}

export async function createTemplate(input: TemplatePayload): Promise<ExtractionTemplate> {
  const res = await request<{ data: ExtractionTemplate }>('/templates', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });
  return res.data;
}

export async function updateTemplate(
  id: string,
  input: TemplatePayload,
): Promise<ExtractionTemplate> {
  const res = await request<{ data: ExtractionTemplate }>(`/templates/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });
  return res.data;
}

export async function deleteTemplate(id: string): Promise<void> {
  await request<void>(`/templates/${id}`, {
    method: 'DELETE',
  });
}

export async function listExtractions(filters?: {
  status?: string;
  templateId?: string;
  batchId?: string;
  search?: string;
}): Promise<ExtractionJob[]> {
  const params = new URLSearchParams();
  if (filters?.status) params.set('status', filters.status);
  if (filters?.templateId) params.set('template_id', filters.templateId);
  if (filters?.batchId) params.set('batch_id', filters.batchId);
  if (filters?.search) params.set('search', filters.search);

  const qs = params.toString();
  const res = await request<{ data: ExtractionJob[] }>(
    qs ? `/extractions?${qs}` : '/extractions',
  );
  return res.data;
}

export async function getExtraction(id: string): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}`);
  return res.data;
}

export function getExtractionFileUrl(id: string): string {
  return `${API_BASE}/extractions/${id}/file`;
}

export async function createExtraction(
  templateId: string,
  file: File,
  forceReprocess = false,
): Promise<{ job: ExtractionJob; deduplicated: boolean }> {
  const formData = new FormData();
  formData.append('extraction_template_id', templateId);
  formData.append('file', file);
  if (forceReprocess) {
    formData.append('force_reprocess', '1');
  }

  const res = await request<{ data: ExtractionJob; meta?: { deduplicated?: boolean } }>(
    '/extractions',
    {
      method: 'POST',
      body: formData,
    },
  );

  return {
    job: res.data,
    deduplicated: Boolean(res.meta?.deduplicated ?? res.data.is_deduplicated),
  };
}

export async function reviewExtraction(
  id: string,
  reviewedData: Record<string, FieldValue>,
  approve = true,
): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}/review`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ reviewed_data: reviewedData, approve }),
  });
  return res.data;
}

export async function retryExtraction(id: string): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}/retry`, {
    method: 'POST',
  });
  return res.data;
}

export async function deleteExtraction(id: string): Promise<void> {
  await request<void>(`/extractions/${id}`, {
    method: 'DELETE',
  });
}

export async function listBatches(): Promise<ExtractionBatch[]> {
  const res = await request<{ data: ExtractionBatch[] }>('/batches');
  return res.data;
}

export async function getBatch(id: string): Promise<ExtractionBatch> {
  const res = await request<{ data: ExtractionBatch }>(`/batches/${id}`);
  return res.data;
}

export async function createBatch(
  templateId: string,
  files: File[],
  options?: { name?: string; forceReprocess?: boolean },
): Promise<ExtractionBatch> {
  const formData = new FormData();
  formData.append('extraction_template_id', templateId);
  if (options?.name?.trim()) {
    formData.append('name', options.name.trim());
  }
  if (options?.forceReprocess) {
    formData.append('force_reprocess', '1');
  }
  for (const file of files) {
    formData.append('files[]', file);
  }

  const res = await request<{ data: ExtractionBatch }>('/batches', {
    method: 'POST',
    body: formData,
  });
  return res.data;
}

export function getBatchExportUrl(batchId: string, format: 'csv' | 'json'): string {
  return `${API_BASE}/batches/${batchId}/export?format=${format}`;
}

export async function listSamples(): Promise<SampleDocument[]> {
  const res = await request<{ data: SampleDocument[] }>('/samples');
  return res.data;
}

export async function extractSample(
  slug: string,
  forceReprocess = false,
): Promise<{ job: ExtractionJob; deduplicated: boolean }> {
  const res = await request<{ data: ExtractionJob; meta?: { deduplicated?: boolean } }>(
    `/samples/${slug}/extract`,
    {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force_reprocess: forceReprocess }),
    },
  );

  return {
    job: res.data,
    deduplicated: Boolean(res.meta?.deduplicated ?? res.data.is_deduplicated),
  };
}

export async function getMetrics(): Promise<MetricsData> {
  const res = await request<{ data: MetricsData }>('/metrics');
  return res.data;
}

export async function listWebhooks(): Promise<WebhookEndpoint[]> {
  const res = await request<{ data: WebhookEndpoint[] }>('/webhooks');
  return res.data;
}

export async function createWebhook(
  input: WebhookPayload,
): Promise<{ webhook: WebhookEndpoint; signingSecret: string }> {
  const res = await request<{
    data: WebhookEndpoint;
    meta?: { signing_secret?: string };
  }>('/webhooks', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });

  return {
    webhook: res.data,
    signingSecret: res.meta?.signing_secret ?? '',
  };
}

export async function updateWebhook(
  id: string,
  input: WebhookPayload,
): Promise<WebhookEndpoint> {
  const res = await request<{ data: WebhookEndpoint }>(`/webhooks/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });
  return res.data;
}

export async function deleteWebhook(id: string): Promise<void> {
  await request<void>(`/webhooks/${id}`, { method: 'DELETE' });
}

export async function testWebhook(id: string): Promise<WebhookDelivery> {
  const res = await request<{ data: WebhookDelivery }>(`/webhooks/${id}/test`, {
    method: 'POST',
  });
  return res.data;
}

export async function listWebhookDeliveries(id: string): Promise<WebhookDelivery[]> {
  const res = await request<{ data: WebhookDelivery[] }>(`/webhooks/${id}/deliveries`);
  return res.data;
}

export async function retryWebhookDelivery(deliveryId: string): Promise<WebhookDelivery> {
  const res = await request<{ data: WebhookDelivery }>(
    `/webhook-deliveries/${deliveryId}/retry`,
    { method: 'POST' },
  );
  return res.data;
}

export async function listApiKeys(): Promise<ApiKeyItem[]> {
  const res = await request<{ data: ApiKeyItem[] }>('/api-keys');
  return res.data;
}

export async function createApiKey(input: {
  name: string;
  abilities?: string[];
  expires_in_days?: number | null;
}): Promise<{ apiKey: ApiKeyItem; plainTextToken: string }> {
  const res = await request<{
    data: ApiKeyItem;
    meta?: { plain_text_token?: string };
  }>('/api-keys', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });

  return {
    apiKey: res.data,
    plainTextToken: res.meta?.plain_text_token ?? '',
  };
}

export async function deleteApiKey(id: number): Promise<void> {
  await request<void>(`/api-keys/${id}`, { method: 'DELETE' });
}