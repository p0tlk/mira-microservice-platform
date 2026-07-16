# MiRa production overlay

This overlay is a secure production starting point, not a provider-specific
turnkey deployment. It reuses `deploy/kubernetes/base`, excludes the local Postgres,
RabbitMQ, Redis, Keycloak, Elasticsearch, Kibana, and Filebeat resources, and
expects managed services and externally supplied secrets.

## What the overlay changes

- Enforces the Kubernetes Restricted Pod Security standard.
- Runs application containers as non-root with RuntimeDefault seccomp, all
  Linux capabilities dropped, privilege escalation disabled, read-only root
  filesystems, and bounded writable `emptyDir` mounts.
- Uses dedicated service accounts and disables API-token automounting except
  for Prometheus, which needs the Kubernetes API for cAdvisor discovery.
- Starts with default-deny NetworkPolicies and opens only documented flows.
- Adds TLS Ingress placeholders for the application and Grafana.
- Runs two frontend and outbox-relay replicas with topology spreading and
  disruption budgets. KEDA owns API scaling at 2-20 replicas and worker
  scaling at 0-50 replicas.
- Adds application alert rules and a two-replica Alertmanager cluster. The
  default receiver deliberately discards notifications until an environment
  supplies an approved receiver configuration.
- Separates runtime, migration, KEDA scaler, and Grafana credentials.

## Required platform services

Before applying the overlay, provide:

- Kubernetes 1.30 or newer with a CNI that enforces NetworkPolicy.
- KEDA 2.20.1 or a compatible tested release.
- An nginx IngressClass, or patches for the installed ingress controller.
- TLS Secrets named `mira-tls` and `mira-grafana-tls`, normally issued by
  cert-manager or the platform certificate service.
- A default StorageClass for Prometheus, Grafana, and Alertmanager PVCs.
- A production Keycloak realm reachable over HTTPS. Configure the
  `mira-frontend` public client with Authorization Code + PKCE, an audience of
  `mira-api`, explicit client scopes, and the `user`/`admin` roles. Do not seed
  users or administrator passwords from Git.
- Managed PostgreSQL, RabbitMQ, and Redis endpoints reachable over TLS.
- A managed, authenticated log platform and a cluster log agent that ships
  container stdout/stderr. The local unauthenticated Elastic stack is not
  included.

### Data-service expectations

- **PostgreSQL:** multi-zone primary/standby failover, encrypted storage and
  transport, separate `mira_app` and `mira_migrator` roles, automated backups,
  point-in-time recovery, and scheduled restore tests. The application role
  should have DML rights only; the migration role owns DDL changes.
- **RabbitMQ:** at least three broker nodes across failure domains, a durable
  vhost whose default queue type is quorum, publisher confirms, TLS, separate
  application and read-only scaler users, exported definitions, and tested
  broker recovery. Set the vhost default queue type before MiRa declares
  `app_jobs` and its retry/failure queues.
- **Redis:** managed primary/replica failover, TLS, authentication, memory and
  eviction alerts, and persistence/backups appropriate for rate limits,
  distributed locks, and the shared metrics registry.

Document recovery time and recovery point objectives. Run database restore and
broker failover exercises before calling the deployment production-ready.

## External inputs

Create the namespace and four Secrets before the workloads. Prefer External
Secrets, a CSI secrets-store driver, or the platform's native secret manager.
`secret-inputs.example.yaml` is an interface reference and must not be applied
with placeholder values.

| Secret | Required keys | Intended consumer |
| --- | --- | --- |
| `mira-app-secrets` | `APP_SECRET`, `DATABASE_URL`, `MESSENGER_TRANSPORT_DSN`, `REDIS_DSN`, `PROM_METRICS_DSN`, `LOCK_DSN` | API, worker, relay |
| `mira-migration-secrets` | Same keys, with a DDL-capable `DATABASE_URL` | Migration Job only |
| `mira-keda-secrets` | `RABBITMQ_SCALER_USERNAME`, `RABBITMQ_SCALER_PASSWORD` | KEDA TriggerAuthentication |
| `mira-grafana-secrets` | `GRAFANA_ADMIN_USER`, `GRAFANA_ADMIN_PASSWORD` | Grafana only |

The RabbitMQ scaler user needs management API permission to read queue depth,
not publish or consume permission.

Layer a small environment overlay above this directory and replace all of:

- `registry.example.com` image names; pin production images by digest.
- `mira.example.com`, `grafana.mira.example.com`, and `id.example.com`.
- External Postgres, RabbitMQ, and Redis endpoints.
- `SYMFONY_TRUSTED_PROXIES` with the real ingress/pod proxy CIDRs.
- The `ingress-nginx` namespace selector if the controller uses another
  namespace.
- The `0.0.0.0/0` egress CIDR in `network-policies.yaml` with managed-service
  or egress-gateway CIDRs. Native NetworkPolicy cannot select FQDNs; use a CNI
  FQDN policy or controlled egress proxy when fixed CIDRs are unavailable.
- The Keycloak host in the frontend Content-Security-Policy.

## Alert delivery

Prometheus evaluates alerts for API availability, 5xx rate, p95 latency,
outbox delay/dead messages, worker failures, and rule-evaluation failures.
Alertmanager is HA, but the checked-in receiver is intentionally `null`.

Create an environment-owned Secret containing `alertmanager.yml` with the
approved PagerDuty, Slack, email, or webhook receiver, then patch the
StatefulSet's `config` volume from:

```yaml
configMap:
  name: mira-alertmanager-config
```

to:

```yaml
secret:
  secretName: mira-alertmanager-config
```

Do not place receiver tokens in this repository. For larger installations,
use managed Prometheus/Grafana/Alertmanager and preserve the same rule set.
The bundled Prometheus and Grafana remain single-replica because their local
PVCs are ReadWriteOnce; they are operational starters, not full monitoring HA.

## Render and deploy

Render before applying:

```powershell
kubectl kustomize .\deploy\kubernetes\overlays\production
```

Create externally managed Secrets and TLS certificates, then run the migration
Job before waiting for application rollouts:

```powershell
kubectl apply -f .\deploy\kubernetes\base\namespace.yaml
kubectl apply -k .\deploy\kubernetes\overlays\production
kubectl wait --namespace mira --for=condition=complete job/mira-migrate --timeout=10m
kubectl rollout status --namespace mira deployment/mira-api --timeout=5m
kubectl rollout status --namespace mira deployment/mira-outbox-relay --timeout=5m
kubectl rollout status --namespace mira deployment/mira-frontend --timeout=5m
kubectl rollout status --namespace mira statefulset/mira-alertmanager --timeout=5m
```

The migration Job is immutable. Give each release a unique Job name in the
delivery pipeline, or delete only a completed prior Job before reapplying.

Do not set API or worker Deployment replica counts manually. KEDA's generated
HPAs own them. The relay replica count remains a normal Deployment setting;
multiple relays are safe because database claims use row locking and tokens.
