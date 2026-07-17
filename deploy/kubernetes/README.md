# MiRa on local Kubernetes

This local-development bundle deploys the Angular frontend, Keycloak identity
provider, API, Messenger worker, transactional-outbox relay, schema migration
Job, Postgres 16, RabbitMQ, Redis, Prometheus, Grafana, Elasticsearch, Kibana,
Filebeat, and KEDA autoscaling for the API and worker.

The shared resources now live in `base/`. For a hardened deployment backed by
managed data services and an external identity provider, use the
[`overlays/production`](overlays/production/README.md) runbook instead.

## Prerequisites

- `kubectl` and Kubernetes 1.30 or newer through Docker Desktop, kind, or
  minikube.
- A default StorageClass for the single-replica development data services.

If you already operate Postgres, RabbitMQ, or Redis, remove
`dependencies-dev.yaml` from `kustomization.yaml` and change
`base/backend-configmap.yaml` and your Secret to their service addresses. The worker
scaler also needs the external broker's RabbitMQ management URL in
`RABBITMQ_MANAGEMENT_URL`.

## Install KEDA

`base/keda.yaml` contains KEDA custom resources, so install the operator and CRDs
before applying the MiRa Kustomization. This repository pins KEDA 2.20.1:

```powershell
kubectl apply --server-side -f https://github.com/kedacore/keda/releases/download/v2.20.1/keda-2.20.1.yaml
kubectl get pods --namespace keda
```

KEDA is cluster-scoped and should be installed only once per cluster.

## Build and load the images

Run from the repository root:

```powershell
docker build -t mira-api:1.0.0 .\apps\api
docker build -t mira-worker:1.0.0 .\apps\worker
docker build -t mira-frontend:1.0.0 .\apps\frontend
```

Docker Desktop Kubernetes can use these images directly. For kind or minikube:

```powershell
kind load docker-image mira-api:1.0.0 mira-worker:1.0.0 mira-frontend:1.0.0 --name <cluster-name>
# or
minikube image load mira-api:1.0.0
minikube image load mira-worker:1.0.0
minikube image load mira-frontend:1.0.0
```

Every workload uses `imagePullPolicy: IfNotPresent` so the local tags are used.
Use a new local tag after rebuilding; Kubernetes may otherwise reuse an older
node-cached image even after `kubectl rollout restart`.

## Create the Secret

Do not commit real credentials. Copy the template, replace every placeholder,
and apply it before the stack:

```powershell
Copy-Item .\deploy\kubernetes\secret.example.yaml .\deploy\kubernetes\secret.local.yaml
# Edit the local Secret, including the Keycloak and Grafana administrators.
kubectl apply -f .\deploy\kubernetes\base\namespace.yaml
kubectl apply -f .\deploy\kubernetes\secret.local.yaml
```

Keep the Postgres and RabbitMQ credentials consistent with the credentials
embedded in `DATABASE_URL` and `MESSENGER_TRANSPORT_DSN`. Application workloads
load non-sensitive values from the backend ConfigMap and sensitive values from
this Secret. Keycloak and Grafana use their dedicated administrator entries.

## Apply safely

> **Migration baseline:** the current consolidated migration is a fresh-schema
> baseline. It does not upgrade a database whose `doctrine_migration_versions`
> table records the removed historical migrations. For local Kubernetes, start
> with an empty schema/database. Preserve an existing database only after it has
> been separately reconciled and baselined to the consolidated migration.

```powershell
kubectl apply -k .\deploy\kubernetes
kubectl rollout status --namespace mira statefulset/postgresql --timeout=5m
kubectl rollout status --namespace mira statefulset/rabbitmq --timeout=5m
kubectl rollout status --namespace mira statefulset/redis --timeout=5m
kubectl wait --namespace mira --for=condition=complete job/mira-migrate --timeout=10m
kubectl rollout status --namespace mira deployment/mira-keycloak --timeout=5m
kubectl rollout status --namespace mira deployment/mira-api --timeout=5m
kubectl rollout status --namespace mira deployment/mira-worker --timeout=5m
kubectl rollout status --namespace mira deployment/mira-outbox-relay --timeout=5m
kubectl rollout status --namespace mira deployment/mira-frontend --timeout=5m
kubectl rollout status --namespace mira deployment/mira-prometheus --timeout=5m
kubectl rollout status --namespace mira deployment/mira-grafana --timeout=5m
kubectl rollout status --namespace mira statefulset/mira-elasticsearch --timeout=10m
kubectl rollout status --namespace mira deployment/mira-kibana --timeout=10m
kubectl rollout status --namespace mira daemonset/mira-filebeat --timeout=5m
kubectl wait --namespace mira --for=condition=complete job/mira-kibana-setup --timeout=5m
```

It is safe to apply the Kustomization as one unit. Each database-using workload
has an API-image init container that waits until
`doctrine:migrations:up-to-date` succeeds. The migration Job is therefore the
only process that can advance the schema during initial rollout.

The Job is immutable. Before rerunning it for another local deployment, delete
the completed Job and apply again:

```powershell
kubectl delete job --namespace mira mira-migrate --ignore-not-found
kubectl apply -k .\deploy\kubernetes
```

## Open the application

Run each port-forward in its own terminal:

```powershell
kubectl port-forward --namespace mira service/mira-keycloak 8081:8080
kubectl port-forward --namespace mira service/mira-frontend 4200:80
```

Open `http://localhost:4200`. The imported development realm contains:

| Login | Password | Realm role |
| --- | --- | --- |
| `demo-user` | `User123!` | `user` |
| `demo-admin` | `Admin123!` | `admin` (includes `user`) |

These users and passwords, the `start-dev` Keycloak mode, and the bootstrap
administrator are strictly local-development defaults. Use a persistent,
externally managed Keycloak realm without seeded passwords in production.

The browser uses `http://localhost:8081` as the token issuer, while the API
fetches signing keys over the cluster-internal Keycloak Service. If you expose
the stack at another hostname, update all of these together:

- `frontend/runtime-config.json`
- `base/backend-configmap.yaml` (`KEYCLOAK_ISSUER` and `KEYCLOAK_JWKS_URI`)
- `keycloak-dev.yaml` (`KC_HOSTNAME`)
- the frontend client's redirects and web origins in `keycloak/mira-realm.json`

## Open observability

The observability Services are deliberately cluster-internal. Run each
port-forward you need in its own terminal and keep that terminal open:

```powershell
kubectl port-forward --namespace mira service/mira-grafana 3000:3000
kubectl port-forward --namespace mira service/mira-prometheus 9090:9090
kubectl port-forward --namespace mira service/mira-elasticsearch 9200:9200
kubectl port-forward --namespace mira service/mira-kibana 5601:5601
```

- Grafana: `http://localhost:3000` (credentials are `GRAFANA_ADMIN_USER` and
  `GRAFANA_ADMIN_PASSWORD` in `secret.local.yaml`)
- Prometheus: `http://localhost:9090`
- Elasticsearch API: `http://localhost:9200`
- Kibana: `http://localhost:5601`

Grafana is provisioned with the MiRa application dashboard and a
Kubernetes/cAdvisor container dashboard. Filebeat ships container logs from the
`mira` namespace to Elasticsearch data streams matching `mira-logs-*`. The
`mira-kibana-setup` Job creates that Kibana data view and selects it by default.
If Elasticsearch data is deliberately reset without recreating the namespace,
delete that completed Job before applying again so it reruns.

Elasticsearch security is disabled in this local-only bundle. Do not expose it
outside the workstation or use this configuration in production.

## Operate and troubleshoot

```powershell
kubectl port-forward --namespace mira service/mira-api 8888:80
Invoke-RestMethod http://127.0.0.1:8888/health/live
Invoke-RestMethod http://127.0.0.1:8888/health/ready

kubectl logs --namespace mira deployment/mira-keycloak -f
kubectl logs --namespace mira deployment/mira-frontend -f
kubectl logs --namespace mira deployment/mira-api -c php-fpm
kubectl logs --namespace mira deployment/mira-worker -f
kubectl logs --namespace mira deployment/mira-outbox-relay -f
kubectl logs --namespace mira deployment/mira-prometheus -f
kubectl logs --namespace mira deployment/mira-grafana -f
kubectl logs --namespace mira statefulset/mira-elasticsearch -f
kubectl logs --namespace mira deployment/mira-kibana -f
kubectl logs --namespace mira daemonset/mira-filebeat -f
```

The API Service routes HTTP to an nginx sidecar, which forwards FastCGI to
PHP-FPM in the same Pod. Kubernetes readiness uses `/health/ready`; nginx and
PHP-FPM have separate liveness checks.

KEDA owns the API and worker replica counts:

- API: 1-4 replicas, targeting 5 non-probe requests/second per replica from
  Prometheus. Health and metrics routes are excluded to prevent a probe-driven
  scaling feedback loop.
- Worker: 0-5 replicas, targeting one ready or unacknowledged `app_jobs`
  RabbitMQ message per replica. The five-minute scale-down stabilization protects
  long-running report jobs.

Inspect the generated autoscalers and scale only the relay manually:

```powershell
kubectl get scaledobjects,hpa --namespace mira
kubectl scale deployment/mira-outbox-relay --namespace mira --replicas=2
```

Do not run `kubectl scale` for `mira-api` or `mira-worker`; KEDA's generated HPAs
will reconcile those replica counts.

Multiple relay replicas are safe because outbox rows are claimed with database
row locking and claim tokens.

## Reload changed configuration

Generated realm and frontend ConfigMaps receive content hashes, so applying the
Kustomization rolls their consumers when their files change. Environment
variables from the backend ConfigMap and Secret are read only when a Pod starts.
After changing either, restart the affected deployments:

```powershell
kubectl rollout restart --namespace mira deployment/mira-keycloak
kubectl rollout restart --namespace mira deployment/mira-api
kubectl rollout restart --namespace mira deployment/mira-worker
kubectl rollout restart --namespace mira deployment/mira-outbox-relay
kubectl rollout restart --namespace mira deployment/mira-frontend
kubectl rollout restart --namespace mira deployment/mira-prometheus
kubectl rollout restart --namespace mira deployment/mira-grafana
kubectl rollout restart --namespace mira deployment/mira-kibana
kubectl rollout restart --namespace mira daemonset/mira-filebeat
```
