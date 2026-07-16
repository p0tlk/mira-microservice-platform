import { DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import {
  EMPTY,
  Observable,
  Subject,
  catchError,
  concatMap,
  defer,
  expand,
  finalize,
  retry,
  switchMap,
  tap,
  throwError,
  timer,
} from 'rxjs';

import { ApiEnvelope, Report } from '../api/api-models';
import { problemMessage } from '../api/api-error';
import { MicroApiClient } from '../api/micro-api.client';
import {
  REPORT_POLLING_POLICY,
  adaptivePollDelayMs,
  hasSamePollingState,
  isTerminalReport,
  transientRetryDelayMs,
} from './report-polling.policy';

interface PollingCommand {
  readonly uuid: string;
  readonly clearReport: boolean;
}

@Injectable()
export class ReportPollingStore {
  private readonly apiClient = inject(MicroApiClient);
  private readonly destroyRef = inject(DestroyRef);
  private readonly policy = inject(REPORT_POLLING_POLICY);
  private readonly uuid = signal<string | null>(null);
  private readonly polling = signal(false);
  private readonly commands = new Subject<PollingCommand | null>();

  readonly report = signal<Report | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly isPolling = this.polling.asReadonly();
  readonly dataJson = computed(() => JSON.stringify(this.report()?.data ?? {}, null, 2));

  constructor() {
    this.commands
      .pipe(
        switchMap((command) => (command ? this.pollReport(command) : EMPTY)),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe();
  }

  load(uuid: string): void {
    if (this.uuid() === uuid && this.report()) {
      return;
    }

    const clearReport = this.uuid() !== uuid;
    this.uuid.set(uuid);
    this.commands.next({ uuid, clearReport });
  }

  refresh(): void {
    const uuid = this.uuid();

    if (!uuid) {
      return;
    }

    this.commands.next({ uuid, clearReport: false });
  }

  stopPolling(): void {
    this.commands.next(null);
  }

  private pollReport(command: PollingCommand): Observable<ApiEnvelope<Report>> {
    return defer(() => {
      let previousReport: Report | null = null;
      let unchangedStates = 0;

      if (command.clearReport) {
        this.report.set(null);
      }

      this.loading.set(true);
      this.error.set(null);
      this.polling.set(true);

      return this.getReportWithRetry(command.uuid).pipe(
        expand((response) => {
          const currentReport = response.data;

          if (isTerminalReport(currentReport)) {
            return EMPTY;
          }

          unchangedStates =
            previousReport && hasSamePollingState(previousReport, currentReport)
              ? unchangedStates + 1
              : 0;
          previousReport = currentReport;

          return timer(adaptivePollDelayMs(unchangedStates, this.policy)).pipe(
            concatMap(() => this.getReportWithRetry(command.uuid)),
          );
        }, 1),
        tap((response) => {
          this.report.set(response.data);
          this.error.set(null);
          this.loading.set(false);
        }),
        catchError((error: unknown) => {
          this.error.set(problemMessage(error));

          return EMPTY;
        }),
        finalize(() => {
          this.loading.set(false);
          this.polling.set(false);
        }),
      );
    });
  }

  private getReportWithRetry(uuid: string): Observable<ApiEnvelope<Report>> {
    return defer(() => this.apiClient.getReport(uuid)).pipe(
      retry({
        count: this.policy.retryDelaysMs.length,
        delay: (error: unknown, retryAttempt: number) => {
          const delayMs = transientRetryDelayMs(error, retryAttempt, this.policy);

          return delayMs === null ? throwError(() => error) : timer(delayMs);
        },
      }),
    );
  }
}
