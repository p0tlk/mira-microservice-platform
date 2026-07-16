import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { from, switchMap } from 'rxjs';

import { RUNTIME_CONFIG } from '../config/runtime-config';
import { AuthStore } from './auth.store';

export const bearerTokenInterceptor: HttpInterceptorFn = (request, next) => {
  const config = inject(RUNTIME_CONFIG);

  if (!isConfiguredApiRequest(request.url, config.apiBaseUrl)) {
    return next(request);
  }

  const authStore = inject(AuthStore);

  return from(authStore.getValidToken()).pipe(
    switchMap((token) =>
      next(
        token
          ? request.clone({
              setHeaders: { Authorization: `Bearer ${token}` },
            })
          : request,
      ),
    ),
  );
};

export function isConfiguredApiRequest(requestUrl: string, apiBaseUrl: string): boolean {
  const origin = globalThis.location?.origin ?? 'http://localhost';
  const request = new URL(requestUrl, origin);
  const api = new URL(apiBaseUrl, origin);
  const apiPath = api.pathname.replace(/\/+$/, '');

  return (
    request.origin === api.origin &&
    (request.pathname === apiPath || request.pathname.startsWith(`${apiPath}/`))
  );
}
