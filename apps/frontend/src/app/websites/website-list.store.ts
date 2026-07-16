import { Injectable, inject, signal } from '@angular/core';
import { finalize } from 'rxjs';

import { PaginatedEnvelope, Website } from '../api/api-models';
import { problemMessage } from '../api/api-error';
import { MicroApiClient } from '../api/micro-api.client';

@Injectable()
export class WebsiteListStore {
  private readonly apiClient = inject(MicroApiClient);

  readonly websites = signal<readonly Website[]>([]);
  readonly page = signal(1);
  readonly pageSize = signal(10);
  readonly totalPages = signal(0);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  load(page = this.page(), pageSize = this.pageSize()): void {
    this.loading.set(true);
    this.error.set(null);

    this.apiClient
      .getWebsites(page, pageSize)
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: (response) => this.applyResponse(response, pageSize),
        error: (error: unknown) => this.error.set(problemMessage(error)),
      });
  }

  setPage(pageIndex: number, pageSize: number): void {
    this.load(pageIndex + 1, pageSize);
  }

  private applyResponse(response: PaginatedEnvelope<Website>, pageSize: number): void {
    this.websites.set(response.data);
    this.page.set(response.page);
    this.pageSize.set(pageSize);
    this.totalPages.set(response.totalPages);
  }
}
