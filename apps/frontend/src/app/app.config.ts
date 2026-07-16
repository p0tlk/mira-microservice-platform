import { provideHttpClient, withFetch, withInterceptors } from '@angular/common/http';
import {
  ApplicationConfig,
  inject,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
} from '@angular/core';
import { provideAnimationsAsync } from '@angular/platform-browser/animations/async';
import { provideRouter, withComponentInputBinding } from '@angular/router';

import { routes } from './app.routes';
import { bearerTokenInterceptor } from './auth/auth.interceptor';
import { AuthStore } from './auth/auth.store';
import { RUNTIME_CONFIG, RuntimeConfig } from './config/runtime-config';

export function createAppConfig(runtimeConfig: RuntimeConfig): ApplicationConfig {
  return {
    providers: [
      { provide: RUNTIME_CONFIG, useValue: runtimeConfig },
      provideBrowserGlobalErrorListeners(),
      provideAnimationsAsync(),
      provideHttpClient(withFetch(), withInterceptors([bearerTokenInterceptor])),
      provideRouter(routes, withComponentInputBinding()),
      provideAppInitializer(() => inject(AuthStore).initialize()),
    ],
  };
}
