import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';

import { AdminStatus, ApiEnvelope, PaginatedEnvelope, Report, Website } from './api-models';
import { RUNTIME_CONFIG } from '../config/runtime-config';

type MaybeApiEnvelope<T> = ApiEnvelope<T> | T;

@Injectable({ providedIn: 'root' })
export class MicroApiClient {
  private readonly http = inject(HttpClient);
  private readonly baseUrl = inject(RUNTIME_CONFIG).apiBaseUrl;

  createReport(url: string, idempotencyKey: string): Observable<ApiEnvelope<Report>> {
    const headers = new HttpHeaders({
      'Idempotency-Key': idempotencyKey,
    });

    return this.http
      .post<MaybeApiEnvelope<Report>>(`${this.baseUrl}/report`, { url }, { headers })
      .pipe(map(toApiEnvelope));
  }

  getReport(uuid: string): Observable<ApiEnvelope<Report>> {
    return this.http.get<MaybeApiEnvelope<Report>>(`${this.baseUrl}/report/${uuid}`).pipe(map(toApiEnvelope));
  }

  getReportsForWebsite(
    websiteUuid: string,
    page: number,
    limit: number,
  ): Observable<PaginatedEnvelope<Report>> {
    return this.http.get<PaginatedEnvelope<Report>>(
      `${this.baseUrl}/report/paginate/${websiteUuid}/${page}/${limit}`,
    );
  }

  getWebsite(uuid: string): Observable<ApiEnvelope<Website>> {
    return this.http.get<MaybeApiEnvelope<Website>>(`${this.baseUrl}/web/${uuid}`).pipe(map(toApiEnvelope));
  }

  getWebsites(page: number, limit: number): Observable<PaginatedEnvelope<Website>> {
    return this.http.get<PaginatedEnvelope<Website>>(`${this.baseUrl}/web/paginate/${page}/${limit}`);
  }

  getAdminStatus(): Observable<AdminStatus> {
    return this.http.get<AdminStatus>(`${this.baseUrl}/admin/status`);
  }
}

function toApiEnvelope<T>(response: MaybeApiEnvelope<T>): ApiEnvelope<T> {
  if (isApiEnvelope(response)) {
    return response;
  }

  return {
    status: 'success',
    message: 'Request completed successfully.',
    data: response,
  };
}

function isApiEnvelope<T>(response: MaybeApiEnvelope<T>): response is ApiEnvelope<T> {
  if (typeof response !== 'object' || response === null) {
    return false;
  }

  const candidate = response as { readonly status?: unknown; readonly message?: unknown };

  return candidate.status === 'success' && typeof candidate.message === 'string';
}
