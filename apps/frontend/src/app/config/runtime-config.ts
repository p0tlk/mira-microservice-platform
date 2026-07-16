import { InjectionToken } from '@angular/core';

export interface RuntimeConfig {
  readonly apiBaseUrl: string;
  readonly keycloak: {
    readonly url: string;
    readonly realm: string;
    readonly clientId: string;
  };
}

export const RUNTIME_CONFIG = new InjectionToken<RuntimeConfig>('RUNTIME_CONFIG');

export const RUNTIME_CONFIG_URL = '/config/runtime-config.json';

export async function loadRuntimeConfig(
  fetcher: typeof fetch = globalThis.fetch,
): Promise<RuntimeConfig> {
  const response = await fetcher(RUNTIME_CONFIG_URL, {
    cache: 'no-store',
    headers: { Accept: 'application/json' },
  });

  if (!response.ok) {
    throw new Error(`Unable to load runtime configuration (${response.status}).`);
  }

  return parseRuntimeConfig(await response.json());
}

export function parseRuntimeConfig(value: unknown): RuntimeConfig {
  if (!isRecord(value) || !isRecord(value['keycloak'])) {
    throw new Error('Runtime configuration must contain apiBaseUrl and keycloak settings.');
  }

  const apiBaseUrl = requiredString(value, 'apiBaseUrl');
  const keycloak = value['keycloak'];

  return {
    apiBaseUrl: stripTrailingSlash(apiBaseUrl),
    keycloak: {
      url: stripTrailingSlash(requiredString(keycloak, 'url')),
      realm: requiredString(keycloak, 'realm'),
      clientId: requiredString(keycloak, 'clientId'),
    },
  };
}

function requiredString(record: Record<string, unknown>, key: string): string {
  const value = record[key];

  if (typeof value !== 'string' || value.trim() === '') {
    throw new Error(`Runtime configuration field "${key}" must be a non-empty string.`);
  }

  return value.trim();
}

function stripTrailingSlash(value: string): string {
  const normalized = value.replace(/\/+$/, '');

  if (normalized === '') {
    throw new Error('Runtime configuration URLs must include a non-root path or host.');
  }

  return normalized;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}
