import { CheckCircle2, Clock, Loader2, XCircle } from 'lucide-react';
import type { ExtractionStatus } from '../types/extraction';

interface StatusStampProps {
  status: ExtractionStatus;
}

const STATUS_CONFIG: Record<
  ExtractionStatus,
  { label: string; className: string; icon: typeof Clock }
> = {
  pending: { label: 'Pendente', className: 'stamp-pending', icon: Clock },
  processing: { label: 'Processando', className: 'stamp-processing', icon: Loader2 },
  completed: { label: 'Concluído', className: 'stamp-completed', icon: CheckCircle2 },
  failed: { label: 'Falhou', className: 'stamp-failed', icon: XCircle },
};

export function StatusStamp({ status }: StatusStampProps) {
  const { label, className, icon: Icon } = STATUS_CONFIG[status];

  return (
    <span className={`stamp ${className}`}>
      <Icon size={13} className={status === 'processing' ? 'spin' : undefined} />
      {label}
    </span>
  );
}