import { Injectable, inject, signal } from '@angular/core';
import { finalize } from 'rxjs';

import { PaginatedEnvelope, Report, Website } from '../api/api-models';
import { problemMessage } from '../api/api-error';
import { MicroApiClient } from '../api/micro-api.client';

@Injectable()
export class WebsiteDetailStore {
  private readonly apiClient = inject(MicroApiClient);
  private readonly uuid = signal<string | null>(null);

  readonly website = signal<Website | null>(null);
  readonly reports = signal<readonly Report[]>([]);
  readonly page = signal(1);
  readonly pageSize = signal(10);
  readonly totalPages = signal(0);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  load(uuid: string): void {
    this.uuid.set(uuid);
    this.loadWebsite(uuid);
    this.loadReports(uuid, 1, this.pageSize());
  }

  setReportsPage(pageIndex: number, pageSize: number): void {
    const uuid = this.uuid();

    if (!uuid) {
      return;
    }

    this.loadReports(uuid, pageIndex + 1, pageSize);
  }

  private loadWebsite(uuid: string): void {
    this.loading.set(true);
    this.error.set(null);

    this.apiClient
      .getWebsite(uuid)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: (response) => this.website.set(response.data),
        error: (error: unknown) => this.error.set(problemMessage(error)),
      });
  }

  private loadReports(uuid: string, page: number, pageSize: number): void {
    this.apiClient.getReportsForWebsite(uuid, page, pageSize).subscribe({
      next: (response) => this.applyReports(response, pageSize),
      error: (error: unknown) => this.error.set(problemMessage(error)),
    });
  }

  private applyReports(response: PaginatedEnvelope<Report>, pageSize: number): void {
    this.reports.set(response.data);
    this.page.set(response.page);
    this.pageSize.set(pageSize);
    this.totalPages.set(response.totalPages);
  }
}
