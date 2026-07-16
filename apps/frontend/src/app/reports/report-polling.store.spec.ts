import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { Observable, Subject, of, throwError } from 'rxjs';
import { afterEach, beforeEach, vi } from 'vitest';

import { ApiEnvelope, Report, ReportStatus } from '../api/api-models';
import { MicroApiClient } from '../api/micro-api.client';
import { REPORT_POLLING_POLICY, ReportPollingPolicy } from './report-polling.policy';
import { ReportPollingStore } from './report-polling.store';

const TEST_POLICY: ReportPollingPolicy = {
  initialDelayMs: 10,
  maximumDelayMs: 40,
  retryDelaysMs: [5, 10],
  jitterRatio: 0,
  random: () => 0.5,
};

describe('ReportPollingStore', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    TestBed.resetTestingModule();
    vi.useRealTimers();
  });

  it('backs off unchanged states, resets on progress, and stops when finished', () => {
    const apiClient = new ScriptedReportClient([
      response('created', 0),
      response('created', 0),
      response('in_progress', 50),
      response('in_progress', 50),
      response('finished', 100),
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    expect(apiClient.calls).toEqual(['report-1']);
    expect(store.report()?.status).toBe('created');
    expect(store.isPolling()).toBe(true);

    vi.advanceTimersByTime(10);
    expect(apiClient.calls).toHaveLength(2);

    vi.advanceTimersByTime(19);
    expect(apiClient.calls).toHaveLength(2);
    vi.advanceTimersByTime(1);
    expect(apiClient.calls).toHaveLength(3);
    expect(store.report()?.progress).toBe(50);

    vi.advanceTimersByTime(10);
    expect(apiClient.calls).toHaveLength(4);
    vi.advanceTimersByTime(20);

    expect(apiClient.calls).toHaveLength(5);
    expect(store.report()?.status).toBe('finished');
    expect(store.isPolling()).toBe(false);
  });

  it.each(['finished', 'failed'] satisfies ReportStatus[])(
    'does not poll after the terminal %s state',
    (status) => {
      const apiClient = new ScriptedReportClient([response(status, 100)]);
      const store = createStore(apiClient);

      store.load('report-1');
      vi.advanceTimersByTime(100);

      expect(apiClient.calls).toHaveLength(1);
      expect(store.report()?.status).toBe(status);
      expect(store.isPolling()).toBe(false);
    },
  );

  it('waits for an in-flight request before scheduling the next one', () => {
    const firstResponse = new Subject<ApiEnvelope<Report>>();
    const apiClient = new ScriptedReportClient([
      () => firstResponse,
      response('finished', 100),
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    vi.advanceTimersByTime(100);
    expect(apiClient.calls).toHaveLength(1);

    firstResponse.next(reportEnvelope('created', 0));
    firstResponse.complete();
    vi.advanceTimersByTime(9);
    expect(apiClient.calls).toHaveLength(1);
    vi.advanceTimersByTime(1);

    expect(apiClient.calls).toHaveLength(2);
    expect(store.report()?.status).toBe('finished');
  });

  it('retries bounded transient failures and resumes normal polling', () => {
    const apiClient = new ScriptedReportClient([
      failure(503),
      failure(0),
      response('created', 0),
      response('finished', 100),
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    expect(store.loading()).toBe(true);
    expect(apiClient.calls).toHaveLength(1);

    vi.advanceTimersByTime(5);
    expect(apiClient.calls).toHaveLength(2);
    vi.advanceTimersByTime(10);

    expect(apiClient.calls).toHaveLength(3);
    expect(store.report()?.status).toBe('created');
    expect(store.error()).toBeNull();
    vi.advanceTimersByTime(10);

    expect(apiClient.calls).toHaveLength(4);
    expect(store.report()?.status).toBe('finished');
    expect(store.isPolling()).toBe(false);
  });

  it('does not retry a permanent HTTP failure', () => {
    const apiClient = new ScriptedReportClient([failure(404)]);
    const store = createStore(apiClient);

    store.load('report-1');
    vi.advanceTimersByTime(100);

    expect(apiClient.calls).toHaveLength(1);
    expect(store.error()).toBe('Request failed with status 404.');
    expect(store.isPolling()).toBe(false);
  });

  it('stops after retry exhaustion and retains the last successful report', () => {
    const apiClient = new ScriptedReportClient([
      response('created', 0),
      failure(503),
      failure(503),
      failure(503),
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    vi.advanceTimersByTime(10);
    vi.advanceTimersByTime(5);
    vi.advanceTimersByTime(10);

    expect(apiClient.calls).toHaveLength(4);
    expect(store.report()?.status).toBe('created');
    expect(store.error()).toBe('Request failed with status 503.');
    expect(store.isPolling()).toBe(false);
  });

  it('cancels an old UUID request so its stale result cannot be applied', () => {
    const oldRequest = new Subject<ApiEnvelope<Report>>();
    const currentRequest = new Subject<ApiEnvelope<Report>>();
    const apiClient = new ScriptedReportClient([
      () => oldRequest,
      () => currentRequest,
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    store.load('report-2');
    oldRequest.next(reportEnvelope('finished', 100, 'report-1'));
    currentRequest.next(reportEnvelope('finished', 100, 'report-2'));
    currentRequest.complete();

    expect(apiClient.calls).toEqual(['report-1', 'report-2']);
    expect(store.report()?.uuid).toBe('report-2');
    expect(store.isPolling()).toBe(false);
  });

  it('refreshes immediately and cancels the previous timer', () => {
    const refreshRequest = new Subject<ApiEnvelope<Report>>();
    const apiClient = new ScriptedReportClient([
      response('created', 0),
      () => refreshRequest,
      response('finished', 100),
    ]);
    const store = createStore(apiClient);

    store.load('report-1');
    store.refresh();
    vi.advanceTimersByTime(100);

    expect(apiClient.calls).toHaveLength(2);
    expect(store.report()?.status).toBe('created');

    refreshRequest.next(reportEnvelope('in_progress', 50));
    refreshRequest.complete();
    vi.advanceTimersByTime(10);

    expect(apiClient.calls).toHaveLength(3);
    expect(store.report()?.status).toBe('finished');
  });

  it('cancels in-flight work when stopped or destroyed', () => {
    const request = new Subject<ApiEnvelope<Report>>();
    const apiClient = new ScriptedReportClient([() => request]);
    const store = createStore(apiClient);

    store.load('report-1');
    store.stopPolling();
    request.next(reportEnvelope('finished', 100));

    expect(store.report()).toBeNull();
    expect(store.loading()).toBe(false);
    expect(store.isPolling()).toBe(false);

    store.load('report-2');
    TestBed.resetTestingModule();
    vi.advanceTimersByTime(100);

    expect(apiClient.calls).toHaveLength(2);
  });
});

type ResponseFactory = (uuid: string) => Observable<ApiEnvelope<Report>>;

class ScriptedReportClient {
  readonly calls: string[] = [];

  constructor(private readonly responses: readonly ResponseFactory[]) {}

  getReport(uuid: string): Observable<ApiEnvelope<Report>> {
    const response = this.responses[Math.min(this.calls.length, this.responses.length - 1)];
    this.calls.push(uuid);

    if (!response) {
      throw new Error('No scripted report response is available.');
    }

    return response(uuid);
  }
}

function createStore(apiClient: ScriptedReportClient): ReportPollingStore {
  TestBed.configureTestingModule({
    providers: [
      ReportPollingStore,
      { provide: MicroApiClient, useValue: apiClient },
      { provide: REPORT_POLLING_POLICY, useValue: TEST_POLICY },
    ],
  });

  return TestBed.inject(ReportPollingStore);
}

function response(status: ReportStatus, progress: number): ResponseFactory {
  return (uuid) => of(reportEnvelope(status, progress, uuid));
}

function failure(status: number): ResponseFactory {
  return () => throwError(() => new HttpErrorResponse({ status }));
}

function reportEnvelope(
  status: ReportStatus,
  progress: number,
  uuid = 'report-1',
): ApiEnvelope<Report> {
  return {
    status: 'success',
    message: 'ok',
    data: {
      uuid,
      status,
      created_at: '10-07-2026 10:00',
      dispatched_at: null,
      progress,
      website: 'https://example.test',
      data: {},
    },
  };
}
