import { Injectable, computed, inject, signal } from '@angular/core';
import { KeycloakTokenParsed } from 'keycloak-js';

import { RUNTIME_CONFIG } from '../config/runtime-config';
import { KEYCLOAK_CLIENT } from './keycloak-client';

export interface AuthSession {
  readonly subject: string;
  readonly username: string;
  readonly displayName: string;
  readonly email: string;
  readonly roles: readonly string[];
}

const TOKEN_MIN_VALIDITY_SECONDS = 30;

@Injectable({ providedIn: 'root' })
export class AuthStore {
  private readonly keycloak = inject(KEYCLOAK_CLIENT);
  private readonly runtimeConfig = inject(RUNTIME_CONFIG);
  private readonly sessionState = signal<AuthSession | null>(null);
  private readonly initializedState = signal(false);
  private readonly initializationErrorState = signal<string | null>(null);
  private refreshPromise: Promise<string | null> | null = null;

  readonly session = this.sessionState.asReadonly();
  readonly initialized = this.initializedState.asReadonly();
  readonly initializationError = this.initializationErrorState.asReadonly();
  readonly roles = computed(() => this.sessionState()?.roles ?? []);
  readonly isLoggedIn = computed(() => this.sessionState() !== null);
  readonly isAdmin = computed(() => this.roles().includes('admin'));
  readonly isUser = computed(() => this.roles().includes('user') || this.isAdmin());

  async initialize(): Promise<void> {
    this.bindAdapterEvents();

    try {
      const authenticated = await this.keycloak.init({
        onLoad: 'check-sso',
        flow: 'standard',
        responseMode: 'query',
        pkceMethod: 'S256',
        checkLoginIframe: true,
        silentCheckSsoRedirectUri: new URL('/silent-check-sso.html', appOrigin()).href,
        scope: 'openid profile email',
      });

      this.synchronizeSession(authenticated);
    } catch {
      this.clearSession();
      this.initializationErrorState.set('The identity provider is currently unavailable.');
    } finally {
      this.initializedState.set(true);
    }
  }

  hasRole(role: string): boolean {
    return this.roles().includes(role);
  }

  login(returnUrl = '/scan'): Promise<void> {
    this.initializationErrorState.set(null);

    return this.keycloak.login({
      redirectUri: localRedirectUri(returnUrl),
    });
  }

  async logout(): Promise<void> {
    this.clearSession();

    await this.keycloak.logout({
      redirectUri: new URL('/login', appOrigin()).href,
    });
  }

  getValidToken(): Promise<string | null> {
    if (!this.keycloak.authenticated) {
      this.clearSession();
      return Promise.resolve(null);
    }

    if (this.refreshPromise) {
      return this.refreshPromise;
    }

    const refresh = this.refreshAccessToken();
    this.refreshPromise = refresh;

    return refresh;
  }

  private async refreshAccessToken(): Promise<string | null> {
    try {
      await this.keycloak.updateToken(TOKEN_MIN_VALIDITY_SECONDS);
      this.synchronizeSession(this.keycloak.authenticated);

      return this.keycloak.token ?? null;
    } catch (error: unknown) {
      this.keycloak.clearToken();
      this.clearSession();
      throw error;
    } finally {
      this.refreshPromise = null;
    }
  }

  private bindAdapterEvents(): void {
    this.keycloak.onAuthSuccess = () => this.synchronizeSession(true);
    this.keycloak.onAuthRefreshSuccess = () => this.synchronizeSession(true);
    this.keycloak.onAuthLogout = () => this.clearSession();
    this.keycloak.onAuthRefreshError = () => this.clearSession();
    this.keycloak.onTokenExpired = () => {
      void this.getValidToken().catch(() => undefined);
    };
  }

  private synchronizeSession(authenticated: boolean): void {
    if (!authenticated) {
      this.clearSession();
      return;
    }

    const token = this.keycloak.tokenParsed;
    const roles = new Set<string>([
      ...(this.keycloak.realmAccess?.roles ?? []),
      ...(this.keycloak.resourceAccess?.[this.runtimeConfig.keycloak.clientId]?.roles ?? []),
    ]);
    const subject = this.keycloak.subject ?? token?.sub ?? '';
    const email = tokenClaim(token, 'email');
    const username = tokenClaim(token, 'preferred_username') || email || subject;

    this.sessionState.set({
      subject,
      username,
      displayName: tokenClaim(token, 'name') || username,
      email: email || username,
      roles: [...roles].sort(),
    });
    this.initializationErrorState.set(null);
  }

  private clearSession(): void {
    this.sessionState.set(null);
  }
}

function tokenClaim(token: KeycloakTokenParsed | undefined, claim: string): string {
  const value = token?.[claim];
  return typeof value === 'string' ? value : '';
}

function appOrigin(): string {
  return globalThis.location?.origin ?? 'http://localhost';
}

function localRedirectUri(returnUrl: string): string {
  const origin = appOrigin();
  const fallback = new URL('/scan', origin);

  try {
    const target = new URL(returnUrl, origin);
    return target.origin === fallback.origin ? target.href : fallback.href;
  } catch {
    return fallback.href;
  }
}
