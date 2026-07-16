import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { MicroApiClient } from './micro-api.client';
import { RUNTIME_CONFIG, RuntimeConfig } from '../config/runtime-config';

const runtimeConfig: RuntimeConfig = {
  apiBaseUrl: '/configured-api',
  keycloak: {
    url: 'http://localhost:8081',
    realm: 'mira',
    clientId: 'mira-frontend',
  },
};

describe('MicroApiClient', () => {
  let client: MicroApiClient;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: RUNTIME_CONFIG, useValue: runtimeConfig },
      ],
    });

    client = TestBed.inject(MicroApiClient);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  it('posts a report with an idempotency key', () => {
    client.createReport('https://example.test', '123e4567-e89b-12d3-a456-426614174000').subscribe();

    const request = http.expectOne('/configured-api/report');

    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({ url: 'https://example.test' });
    expect(request.request.headers.get('Idempotency-Key')).toBe('123e4567-e89b-12d3-a456-426614174000');

    request.flush({ status: 'success', message: 'ok', data: reportFixture('created') });
  });

  it('normalizes raw single report responses from the API', () => {
    const report = reportFixture('finished');
    let response: unknown;

    client
      .getReport('018f01c7-7b2f-7000-8000-000000000001')
      .subscribe((value) => (response = value));

    const request = http.expectOne('/configured-api/report/018f01c7-7b2f-7000-8000-000000000001');

    expect(request.request.method).toBe('GET');
    request.flush(report);

    expect(response).toEqual({
      status: 'success',
      message: 'Request completed successfully.',
      data: report,
    });
  });

  it('loads the backend admin authorization status from the runtime API base', () => {
    let response: unknown;

    client.getAdminStatus().subscribe((value) => (response = value));

    const request = http.expectOne('/configured-api/admin/status');
    expect(request.request.method).toBe('GET');
    request.flush({ status: 'ok' });

    expect(response).toEqual({ status: 'ok' });
  });
});

function reportFixture(status: 'created' | 'finished') {
  return {
    uuid: '018f01c7-7b2f-7000-8000-000000000001',
    status,
    created_at: '10-07-2026 10:00',
    dispatched_at: null,
    progress: status === 'finished' ? 100 : 0,
    website: 'https://example.test',
    data: {},
  };
}
