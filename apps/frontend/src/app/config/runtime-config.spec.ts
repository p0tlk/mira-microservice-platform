import { parseRuntimeConfig } from './runtime-config';

describe('parseRuntimeConfig', () => {
  it('validates and normalizes the mounted runtime configuration', () => {
    expect(
      parseRuntimeConfig({
        apiBaseUrl: '/api/',
        keycloak: {
          url: 'http://localhost:8081/',
          realm: 'mira',
          clientId: 'mira-frontend',
        },
      }),
    ).toEqual({
      apiBaseUrl: '/api',
      keycloak: {
        url: 'http://localhost:8081',
        realm: 'mira',
        clientId: 'mira-frontend',
      },
    });
  });

  it('rejects incomplete Keycloak settings', () => {
    expect(() => parseRuntimeConfig({ apiBaseUrl: '/api', keycloak: {} })).toThrow(
      'Runtime configuration field "url"',
    );
  });
});
