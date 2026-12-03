import type { ExtractionJob, ExtractionTemplate, SchemaField } from '../types/extraction';

const API_BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api';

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
    const message = payload?.message ?? `Erro HTTP ${response.status}`;
    throw new Error(message);
  }

  return payload as T;
}

export async function listTemplates(): Promise<ExtractionTemplate[]> {
  const res = await request<{ data: ExtractionTemplate[] }>('/templates');
  return res.data;
}

export async function createTemplate(input: {
  name: string;
  description?: string;
  fields: SchemaField[];
}): Promise<ExtractionTemplate> {
  const res = await request<{ data: ExtractionTemplate }>('/templates', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(input),
  });
  return res.data;
}

export async function listExtractions(): Promise<ExtractionJob[]> {
  const res = await request<{ data: ExtractionJob[] }>('/extractions');
  return res.data;
}

export async function getExtraction(id: string): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}`);
  return res.data;
}

export async function createExtraction(
  templateId: string,
  file: File,
): Promise<ExtractionJob> {
  const formData = new FormData();
  formData.append('extraction_template_id', templateId);
  formData.append('file', file);

  const res = await request<{ data: ExtractionJob }>('/extractions', {
    method: 'POST',
    body: formData,
  });
  return res.data;
}

export async function reviewExtraction(
  id: string,
  reviewedData: Record<string, string | number | boolean | null>,
): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}/review`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ reviewed_data: reviewedData }),
  });
  return res.data;
}

export async function retryExtraction(id: string): Promise<ExtractionJob> {
  const res = await request<{ data: ExtractionJob }>(`/extractions/${id}/retry`, {
    method: 'POST',
  });
  return res.data;
}