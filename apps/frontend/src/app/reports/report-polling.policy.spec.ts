import { HttpErrorResponse } from '@angular/common/http';

import { Report } from '../api/api-models';
import {
  ReportPollingPolicy,
  adaptivePollDelayMs,
  hasSamePollingState,
  isTerminalReport,
  isTransientPollingError,
  transientRetryDelayMs,
} from './report-polling.policy';

const POLICY: ReportPollingPolicy = {
  initialDelayMs: 1000,
  maximumDelayMs: 15_000,
  retryDelaysMs: [1000, 2000, 4000, 8000],
  jitterRatio: 0.1,
  random: () => 0.5,
};

describe('report polling policy', () => {
  it('doubles unchanged delays up to the configured cap', () => {
    expect(adaptivePollDelayMs(0, POLICY)).toBe(1000);
    expect(adaptivePollDelayMs(1, POLICY)).toBe(2000);
    expect(adaptivePollDelayMs(2, POLICY)).toBe(4000);
    expect(adaptivePollDelayMs(4, POLICY)).toBe(15_000);
    expect(adaptivePollDelayMs(20, POLICY)).toBe(15_000);
  });

  it('applies bounded ten-percent jitter from the injected random source', () => {
    expect(adaptivePollDelayMs(0, { ...POLICY, random: () => 0 })).toBe(900);
    expect(adaptivePollDelayMs(0, { ...POLICY, random: () => 1 })).toBe(1100);
    expect(adaptivePollDelayMs(20, { ...POLICY, random: () => 1 })).toBe(15_000);
  });

  it('compares only status and progress when deciding whether to back off', () => {
    const previous = report('created', 0);

    expect(hasSamePollingState(previous, { ...previous, dispatched_at: 'now' })).toBe(true);
    expect(hasSamePollingState(previous, report('in_progress', 0))).toBe(false);
    expect(hasSamePollingState(previous, report('created', 1))).toBe(false);
  });

  it('recognizes both terminal report states', () => {
    expect(isTerminalReport(report('finished', 100))).toBe(true);
    expect(isTerminalReport(report('failed', 50))).toBe(true);
    expect(isTerminalReport(report('in_progress', 50))).toBe(false);
  });

  it('retries only bounded transient HTTP failures', () => {
    for (const status of [0, 408, 425, 429, 500, 502, 503, 504]) {
      expect(isTransientPollingError(httpError(status))).toBe(true);
    }

    for (const status of [400, 401, 403, 404, 409, 501]) {
      expect(isTransientPollingError(httpError(status))).toBe(false);
    }

    expect(isTransientPollingError(new Error('not an HTTP error'))).toBe(false);
    expect(transientRetryDelayMs(httpError(503), 1, POLICY)).toBe(1000);
    expect(transientRetryDelayMs(httpError(503), 4, POLICY)).toBe(8000);
    expect(transientRetryDelayMs(httpError(503), 5, POLICY)).toBeNull();
    expect(transientRetryDelayMs(httpError(404), 1, POLICY)).toBeNull();
  });
});

function httpError(status: number): HttpErrorResponse {
  return new HttpErrorResponse({ status });
}

function report(status: Report['status'], progress: number): Report {
  return {
    uuid: 'report-1',
    status,
    created_at: null,
    dispatched_at: null,
    progress,
    website: null,
    data: {},
  };
}
