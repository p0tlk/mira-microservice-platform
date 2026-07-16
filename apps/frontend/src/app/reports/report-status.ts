import { ReportStatus } from '../api/api-models';

export function reportStatusLabel(status: ReportStatus): string {
  switch (status) {
    case 'created':
      return 'Created';
    case 'in_progress':
      return 'In progress';
    case 'finished':
      return 'Finished';
    case 'failed':
      return 'Failed';
  }
}

export function reportStatusClass(status: ReportStatus): string {
  return `status-${status.replace('_', '-')}`;
}
