import { HttpErrorResponse } from '@angular/common/http';
import { InjectionToken } from '@angular/core';

import { Report, ReportStatus } from '../api/api-models';

export interface ReportPollingPolicy {
  readonly initialDelayMs: number;
  readonly maximumDelayMs: number;
  readonly retryDelaysMs: readonly number[];
  readonly jitterRatio: number;
  readonly random: () => number;
}

export const REPORT_POLLING_POLICY = new InjectionToken<ReportPollingPolicy>(
  'REPORT_POLLING_POLICY',
  {
    factory: () => ({
      initialDelayMs: 1000,
      maximumDelayMs: 15_000,
      retryDelaysMs: [1000, 2000, 4000, 8000],
      jitterRatio: 0.1,
      random: Math.random,
    }),
  },
);

const TERMINAL_STATUSES = new Set<ReportStatus>(['finished', 'failed']);
const TRANSIENT_HTTP_STATUSES = new Set([408, 425, 429, 500, 502, 503, 504]);

export function isTerminalReport(report: Report): boolean {
  return TERMINAL_STATUSES.has(report.status);
}

export function hasSamePollingState(previous: Report, current: Report): boolean {
  return previous.status === current.status && previous.progress === current.progress;
}

export function adaptivePollDelayMs(
  unchangedStates: number,
  policy: ReportPollingPolicy,
): number {
  const exponent = Math.max(0, unchangedStates);
  const baseDelay = Math.min(
    policy.maximumDelayMs,
    policy.initialDelayMs * 2 ** exponent,
  );

  return jitteredDelayMs(baseDelay, policy, policy.maximumDelayMs);
}

export function transientRetryDelayMs(
  error: unknown,
  retryAttempt: number,
  policy: ReportPollingPolicy,
): number | null {
  if (!isTransientPollingError(error)) {
    return null;
  }

  const baseDelay = policy.retryDelaysMs[retryAttempt - 1];

  return baseDelay === undefined
    ? null
    : jitteredDelayMs(baseDelay, policy, policy.maximumDelayMs);
}

export function isTransientPollingError(error: unknown): boolean {
  return (
    error instanceof HttpErrorResponse &&
    (error.status === 0 || TRANSIENT_HTTP_STATUSES.has(error.status))
  );
}

function jitteredDelayMs(
  baseDelayMs: number,
  policy: ReportPollingPolicy,
  maximumDelayMs: number,
): number {
  const boundedRandom = Math.min(1, Math.max(0, policy.random()));
  const jitterFactor = 1 + (boundedRandom * 2 - 1) * policy.jitterRatio;

  return Math.min(maximumDelayMs, Math.max(0, Math.round(baseDelayMs * jitterFactor)));
}
