export interface ApiEnvelope<T> {
  readonly status: 'success';
  readonly message: string;
  readonly data: T;
}

export interface PaginatedEnvelope<T> extends ApiEnvelope<readonly T[]> {
  readonly page: number;
  readonly totalPages: number;
}

export interface ProblemDetails {
  readonly type?: string;
  readonly title?: string;
  readonly status?: number;
  readonly detail?: string;
  readonly instance?: string;
  readonly violations?: readonly ProblemViolation[];
}

export interface ProblemViolation {
  readonly property: string;
  readonly message: string;
}

export type ReportStatus = 'created' | 'in_progress' | 'finished' | 'failed';

export interface Report {
  readonly uuid: string;
  readonly status: ReportStatus;
  readonly created_at: string | null;
  readonly dispatched_at: string | null;
  readonly progress: number;
  readonly website: string | null;
  readonly data: Record<string, unknown>;
}

export interface Website {
  readonly uuid: string;
  readonly reportCount: number;
}

export interface AdminStatus {
  readonly status: string;
}
