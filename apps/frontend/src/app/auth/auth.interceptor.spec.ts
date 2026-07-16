import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { firstValueFrom } from 'rxjs';

import { RUNTIME_CONFIG, RuntimeConfig } from '../config/runtime-config';
import { bearerTokenInterceptor } from './auth.interceptor';
import { AuthStore } from './auth.store';

const runtimeConfig: RuntimeConfig = {
  apiBaseUrl: '/api',
  keycloak: {
    url: 'http://localhost:8081',
    realm: 'mira',
    clientId: 'mira-frontend',
  },
};

describe('bearerTokenInterceptor', () => {
  const authStore = {
    getValidToken: vi.fn(() => Promise.resolve('access-token')),
  };
  let http: HttpClient;
  let testing: HttpTestingController;

  beforeEach(() => {
    authStore.getValidToken.mockClear();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([bearerTokenInterceptor])),
        provideHttpClientTesting(),
        { provide: RUNTIME_CONFIG, useValue: runtimeConfig },
        { provide: AuthStore, useValue: authStore },
      ],
    });
    http = TestBed.inject(HttpClient);
    testing = TestBed.inject(HttpTestingController);
  });

  afterEach(() => testing.verify());

  it('refreshes and attaches a bearer token for the configured API base', async () => {
    const response = firstValueFrom(http.get('/api/report'));
    let requests = testing.match('/api/report');

    await vi.waitFor(() => {
      if (requests.length === 0) {
        requests = testing.match('/api/report');
      }

      expect(requests).toHaveLength(1);
    });
    const request = requests[0];

    if (!request) {
      throw new Error('Expected an intercepted API request.');
    }

    expect(request.request.headers.get('Authorization')).toBe('Bearer access-token');
    expect(authStore.getValidToken).toHaveBeenCalledOnce();
    request.flush({});
    await response;
  });

  it('does not attach tokens outside the configured API path boundary', async () => {
    const response = firstValueFrom(http.get('/apiary/report'));
    const request = testing.expectOne('/apiary/report');

    expect(request.request.headers.has('Authorization')).toBe(false);
    expect(authStore.getValidToken).not.toHaveBeenCalled();
    request.flush({});
    await response;
  });
});
