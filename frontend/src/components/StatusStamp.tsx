import { AlertTriangle, CheckCircle2, Clock, Loader2, XCircle } from 'lucide-react';
import type { BatchStatus, ExtractionStatus } from '../types/extraction';

interface StatusStampProps {
  status: ExtractionStatus | BatchStatus;
}

const STATUS_CONFIG: Record<
  ExtractionStatus | BatchStatus,
  { label: string; className: string; icon: typeof Clock }
> = {
  pending: { label: 'Pendente', className: 'stamp-pending', icon: Clock },
  processing: { label: 'Processando', className: 'stamp-processing', icon: Loader2 },
  completed: { label: 'Concluído', className: 'stamp-completed', icon: CheckCircle2 },
  needs_review: { label: 'Revisar', className: 'stamp-review', icon: AlertTriangle },
  completed_with_warnings: {
    label: 'Com alertas',
    className: 'stamp-review',
    icon: AlertTriangle,
  },
  failed: { label: 'Falhou', className: 'stamp-failed', icon: XCircle },
};

export function StatusStamp({ status }: StatusStampProps) {
  const config = STATUS_CONFIG[status] ?? STATUS_CONFIG.pending;
  const Icon = config.icon;

  return (
    <span className={`stamp ${config.className}`}>
      <Icon size={13} className={status === 'processing' ? 'spin' : undefined} />
      {config.label}
    </span>
  );
}