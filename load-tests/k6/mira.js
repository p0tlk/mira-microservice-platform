import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

const testMode = __ENV.TEST_MODE || 'read';
const baseUrl = (__ENV.BASE_URL || 'http://host.docker.internal:8888').replace(/\/$/, '');
const duration = __ENV.DURATION || '2m';
const reportsPerMinute = positiveInteger(__ENV.REPORTS_PER_MINUTE, 30);
const pollIntervalSeconds = positiveNumber(__ENV.POLL_INTERVAL_SECONDS, 1);

if (!['read', 'lifecycle'].includes(testMode)) {
  throw new Error('TEST_MODE must be either "read" or "lifecycle".');
}

const reportCompletionMs = new Trend('report_completion_ms', true);
const reportCompleted = new Rate('report_completed');

const commonThresholds = {
  checks: ['rate>0.99'],
  http_req_failed: ['rate<0.01'],
};

export const options = {
  scenarios:
    testMode === 'lifecycle'
      ? {
          report_lifecycle: {
            executor: 'constant-arrival-rate',
            exec: 'reportLifecycle',
            rate: reportsPerMinute,
            timeUnit: '1m',
            duration,
            preAllocatedVUs: 10,
            maxVUs: 50,
            gracefulStop: '30s',
          },
        }
      : {
          api_read: {
            executor: 'ramping-arrival-rate',
            exec: 'apiRead',
            startRate: 1,
            timeUnit: '1s',
            preAllocatedVUs: 20,
            maxVUs: 50,
            stages: [
              { duration: '20s', target: 5 },
              { duration: '40s', target: 20 },
              { duration: '20s', target: 0 },
            ],
            gracefulStop: '10s',
          },
        },
  thresholds:
    testMode === 'lifecycle'
      ? {
          ...commonThresholds,
          'http_req_duration{endpoint:create_report}': ['p(95)<500'],
          'http_req_duration{endpoint:get_report}': ['p(95)<300'],
          report_completed: ['rate>0.99'],
          report_completion_ms: ['p(95)<8000'],
        }
      : {
          ...commonThresholds,
          'http_req_duration{endpoint:auth_me}': ['p(95)<250'],
        },
};

export function setup() {
  return { accessToken: resolveAccessToken() };
}

export function apiRead(data) {
  const response = http.get(`${baseUrl}/auth/me`, {
    headers: authorizationHeaders(data.accessToken),
    tags: { endpoint: 'auth_me' },
  });

  check(response, {
    'auth/me returns 200': (result) => result.status === 200,
    'auth/me returns the token subject': (result) => typeof safeJson(result)?.subject === 'string',
  });
}

export function reportLifecycle(data) {
  const startedAt = Date.now();
  const idempotencyKey = uuidV4();
  const url = `https://load-${__VU}-${__ITER}-${startedAt}.example.test/`;
  const createResponse = http.post(`${baseUrl}/report`, JSON.stringify({ url }), {
    headers: {
      ...authorizationHeaders(data.accessToken),
      'Content-Type': 'application/json',
      'Idempotency-Key': idempotencyKey,
    },
    tags: { endpoint: 'create_report' },
  });

  const createAccepted = check(createResponse, {
    'report creation returns 202': (result) => result.status === 202,
  });
  const reportUuid = safeJson(createResponse)?.data?.uuid;

  if (!createAccepted || typeof reportUuid !== 'string') {
    reportCompleted.add(false);
    return;
  }

  const deadline = Date.now() + 15_000;

  while (Date.now() < deadline) {
    sleep(pollIntervalSeconds);

    const statusResponse = http.get(`${baseUrl}/report/${reportUuid}`, {
      headers: authorizationHeaders(data.accessToken),
      tags: { endpoint: 'get_report' },
    });
    const statusOk = check(statusResponse, {
      'report status returns 200': (result) => result.status === 200,
    });

    if (!statusOk) {
      reportCompleted.add(false);
      return;
    }

    const status = safeJson(statusResponse)?.data?.status;

    if (status === 'finished') {
      reportCompletionMs.add(Date.now() - startedAt);
      reportCompleted.add(true);
      return;
    }

    if (status === 'failed') {
      reportCompleted.add(false);
      return;
    }
  }

  reportCompleted.add(false);
}

function authorizationHeaders(accessToken) {
  return { Authorization: `Bearer ${accessToken}` };
}

function resolveAccessToken() {
  if (__ENV.ACCESS_TOKEN) {
    return __ENV.ACCESS_TOKEN;
  }

  const tokenUrl = __ENV.OIDC_TOKEN_URL;
  const clientId = __ENV.OIDC_CLIENT_ID;
  const clientSecret = __ENV.OIDC_CLIENT_SECRET;

  if (!tokenUrl || !clientId || !clientSecret) {
    throw new Error(
      'Set ACCESS_TOKEN or all of OIDC_TOKEN_URL, OIDC_CLIENT_ID, and OIDC_CLIENT_SECRET.',
    );
  }

  const tokenResponse = http.post(
    tokenUrl,
    {
      grant_type: 'client_credentials',
      client_id: clientId,
      client_secret: clientSecret,
      ...(typeof __ENV.OIDC_SCOPE === 'string' && __ENV.OIDC_SCOPE.length > 0
        ? { scope: __ENV.OIDC_SCOPE }
        : {}),
    },
    {
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      tags: { endpoint: 'oidc_token' },
    },
  );

  const tokenIssued = check(tokenResponse, {
    'OIDC token endpoint returns 200': (result) => result.status === 200,
  });
  const accessToken = safeJson(tokenResponse)?.access_token;

  if (!tokenIssued || typeof accessToken !== 'string' || accessToken.length === 0) {
    throw new Error('Keycloak did not issue an access token for the load-test client.');
  }

  return accessToken;
}

function safeJson(response) {
  try {
    return response.json();
  } catch {
    return null;
  }
}

function positiveNumber(value, fallback) {
  const number = Number(value ?? fallback);

  if (!Number.isFinite(number) || number <= 0) {
    throw new Error(`Expected a positive number, received "${value}".`);
  }

  return number;
}

function positiveInteger(value, fallback) {
  const number = positiveNumber(value, fallback);

  if (!Number.isInteger(number)) {
    throw new Error(`Expected a positive integer, received "${value}".`);
  }

  return number;
}

function uuidV4() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
    const random = Math.floor(Math.random() * 16);
    const value = character === 'x' ? random : (random & 0x3) | 0x8;

    return value.toString(16);
  });
}
