# MiRa load tests

The load suite uses Grafana k6 2.1.0 and deliberately requires a real Keycloak
access token. It does not enable the OAuth password grant or commit a client
secret merely to make testing easier.

## Prepare

Keep the API port-forward running:

```powershell
kubectl port-forward --namespace mira service/mira-api 8888:80
```

Sign in to the frontend as `demo-user`, open the browser Network panel, select
an API request, and copy only the bearer token value from its `Authorization`
header. Store it in the current terminal and start the test before it expires:

```powershell
$env:MIRA_ACCESS_TOKEN = "ey..."
```

Do not put the token in source control, shell history, screenshots, or a k6
script. For CI, provision a dedicated confidential Keycloak client with
service accounts enabled, assign only the `user` realm role, and add an
audience mapper for `mira-api` so the API accepts its token. Inject the client
credentials through the CI secret store. The test obtains a short-lived token
at runtime; do not store an access token as a long-lived CI secret:

```powershell
$env:OIDC_TOKEN_URL = "https://identity.example.test/realms/mira/protocol/openid-connect/token"
$env:OIDC_CLIENT_ID = "mira-load-test"
$env:OIDC_CLIENT_SECRET = "..."
```

`ACCESS_TOKEN` remains supported for short local runs. When both mechanisms
are set, the explicit access token takes precedence.

## Authenticated read profile

This non-mutating profile ramps from 1 to 20 requests/second against `/auth/me`
and enforces a 250 ms p95 latency plus a sub-1% HTTP failure rate:

```powershell
docker run --rm -i `
  -e BASE_URL=http://host.docker.internal:8888 `
  -e ACCESS_TOKEN=$env:MIRA_ACCESS_TOKEN `
  -e TEST_MODE=read `
  -v "${PWD}\load-tests\k6:/scripts:ro" `
  grafana/k6:2.1.0 run /scripts/mira.js
```

For the client-credentials flow, replace the `ACCESS_TOKEN` environment line
with `OIDC_TOKEN_URL`, `OIDC_CLIENT_ID`, and `OIDC_CLIENT_SECRET`. The
The monorepo also contains a manual `Authenticated load test` workflow
that uses repository secrets with those names prefixed by `MIRA_LOAD_`.

## Report lifecycle profile

This profile **creates database rows and RabbitMQ jobs**. Run it only against a
disposable local environment. By default it starts 30 reports/minute for two
minutes, polls once per second, requires more than 99% completion, and requires
the p95 end-to-end completion time to remain below eight seconds:

```powershell
docker run --rm -i `
  -e BASE_URL=http://host.docker.internal:8888 `
  -e ACCESS_TOKEN=$env:MIRA_ACCESS_TOKEN `
  -e TEST_MODE=lifecycle `
  -e REPORTS_PER_MINUTE=30 `
  -e DURATION=2m `
  -e POLL_INTERVAL_SECONDS=1 `
  -v "${PWD}\load-tests\k6:/scripts:ro" `
  grafana/k6:2.1.0 run /scripts/mira.js
```

The lifecycle rate stays below the current 60-report/minute per-IP creation
limit. Increase it only after deliberately changing the admission policy.

The thresholds make k6 exit non-zero when latency, HTTP reliability, or report
completion violates the defined envelope, which makes the same scripts usable
in CI later.
