import { TestBed } from '@angular/core/testing';
import Keycloak, { KeycloakInitOptions } from 'keycloak-js';

import { RUNTIME_CONFIG, RuntimeConfig } from '../config/runtime-config';
import { AuthStore } from './auth.store';
import { KEYCLOAK_CLIENT } from './keycloak-client';

const runtimeConfig: RuntimeConfig = {
  apiBaseUrl: '/api',
  keycloak: {
    url: 'http://localhost:8081',
    realm: 'mira',
    clientId: 'mira-frontend',
  },
};

describe('AuthStore', () => {
  let keycloak: FakeKeycloak;
  let store: AuthStore;

  beforeEach(() => {
    sessionStorage.clear();
    localStorage.clear();
    keycloak = new FakeKeycloak();

    TestBed.configureTestingModule({
      providers: [
        { provide: RUNTIME_CONFIG, useValue: runtimeConfig },
        { provide: KEYCLOAK_CLIENT, useValue: keycloak as unknown as Keycloak },
      ],
    });

    store = TestBed.inject(AuthStore);
  });

  it('initializes check-sso with the standard flow and PKCE S256', async () => {
    keycloak.authenticated = true;
    keycloak.token = 'access-token';
    keycloak.subject = 'user-1';
    keycloak.tokenParsed = {
      sub: 'user-1',
      email: 'admin@example.test',
      name: 'Example Admin',
      preferred_username: 'admin',
    };
    keycloak.realmAccess = { roles: ['user'] };
    keycloak.resourceAccess = { 'mira-frontend': { roles: ['admin'] } };

    await store.initialize();

    expect(keycloak.init).toHaveBeenCalledWith(
      expect.objectContaining({
        onLoad: 'check-sso',
        flow: 'standard',
        responseMode: 'query',
        pkceMethod: 'S256',
      }),
    );
    expect(store.isLoggedIn()).toBe(true);
    expect(store.isUser()).toBe(true);
    expect(store.isAdmin()).toBe(true);
    expect(store.session()?.displayName).toBe('Example Admin');
    expect(store.roles()).toEqual(['admin', 'user']);
    expect(sessionStorage.length).toBe(0);
    expect(localStorage.length).toBe(0);
  });

  it('refreshes the in-memory token before returning it to API calls', async () => {
    keycloak.authenticated = true;
    keycloak.token = 'refreshed-token';
    keycloak.tokenParsed = { sub: 'user-1', preferred_username: 'user' };
    keycloak.realmAccess = { roles: ['user'] };

    await store.initialize();
    const token = await store.getValidToken();

    expect(keycloak.updateToken).toHaveBeenCalledWith(30);
    expect(token).toBe('refreshed-token');
  });

  it('clears the local identity state when token refresh fails', async () => {
    keycloak.authenticated = true;
    keycloak.token = 'expired-token';
    keycloak.tokenParsed = { sub: 'user-1', preferred_username: 'user' };
    keycloak.realmAccess = { roles: ['user'] };

    await store.initialize();
    keycloak.updateToken.mockRejectedValueOnce(new Error('refresh failed'));

    await expect(store.getValidToken()).rejects.toThrow('refresh failed');
    expect(keycloak.clearToken).toHaveBeenCalledOnce();
    expect(store.isLoggedIn()).toBe(false);
  });
});

class FakeKeycloak {
  authenticated = false;
  subject?: string;
  token?: string;
  tokenParsed?: Record<string, unknown>;
  realmAccess?: { roles: string[] };
  resourceAccess?: Record<string, { roles: string[] }>;
  onAuthSuccess?: () => void;
  onAuthRefreshSuccess?: () => void;
  onAuthLogout?: () => void;
  onAuthRefreshError?: () => void;
  onTokenExpired?: () => void;

  readonly init = vi.fn(async (_options: KeycloakInitOptions) => this.authenticated);
  readonly login = vi.fn(async () => undefined);
  readonly logout = vi.fn(async () => undefined);
  readonly updateToken = vi.fn(async () => false);
  readonly clearToken = vi.fn(() => {
    this.authenticated = false;
  });
}
