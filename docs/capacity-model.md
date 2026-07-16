# Theoretical Scan Capacity

This document is a planning model, not a benchmark, service-level objective, or
production capacity claim. It shows how scan duration and worker count affect
steady-state throughput. Real capacity must be lower whenever PostgreSQL,
RabbitMQ, network, CPU, memory, retries, or external website limits become the
bottleneck.

## Deployed Concurrency

Each worker pod starts one `messenger:consume async` process. That process handles
one report at a time, so one running worker pod represents one concurrent scan.

KEDA scales from RabbitMQ queue depth with the following configured limits:

| Environment | Minimum workers | Maximum workers | Queue target |
| --- | ---: | ---: | ---: |
| Local Kubernetes | 0 | 5 | 1 queued or unacknowledged message per worker |
| Production overlay | 0 | 50 | 1 queued or unacknowledged message per worker |

KEDA polls every 10 seconds and can scale the worker Deployment from zero. New
bursts therefore experience polling, scheduling, image-startup, and application
startup delay before reaching steady state.

## Capacity Formula

Use these variables:

| Variable | Meaning |
| --- | --- |
| `R` | Active worker replicas |
| `C` | Consumers per worker pod, currently `1` |
| `S` | Mean end-to-end scan duration in seconds |
| `U` | Useful utilization allowance between `0` and `1` |

The steady-state planning formulas are:

```text
scans_per_second = R * C * U / S
scans_per_day    = 86,400 * R * C * U / S
backlog_seconds  = queued_scans * S / (R * C * U)
```

The scenarios below use `U = 0.70`. The unused 30 percent is a planning allowance
for autoscaling transitions, process recycling, database work, broker latency,
retries, and uneven job durations. It is an assumption, not a measured value.

## Scans Per Day

| Mean scan duration | 1 worker | 5 workers (local max) | 50 workers (production max) |
| --- | ---: | ---: | ---: |
| 5 seconds | 12,096 | 60,480 | 604,800 |
| 10 seconds | 6,048 | 30,240 | 302,400 |
| 30 seconds | 2,016 | 10,080 | 100,800 |
| 60 seconds | 1,008 | 5,040 | 50,400 |
| 5 minutes | 201 | 1,008 | 10,080 |

Table values are rounded down to complete scans.

For example, with a 30-second mean scan duration, 10 active workers provide a
planning rate of 14 scans per minute or 20,160 scans per day. At the production
maximum of 50 workers, a backlog of 10,000 scans would take about 2 hours and
23 minutes to drain after the Deployment has reached full scale.

## User Scenarios

The number of users depends on how many scans each user starts:

```text
users_per_day = scans_per_day / mean_scans_per_user_per_day
```

Using the 30-second, 50-worker scenario:

| Mean scans per user per day | Theoretical users per day |
| ---: | ---: |
| 1 | 100,800 |
| 5 | 20,160 |
| 10 | 10,080 |

These are workload equivalents, not simultaneous logged-in users. Frontend
traffic, report polling, authentication, and API reads require a separate HTTP
capacity model.

## Current Synthetic Processor

The portfolio worker currently simulates processing with two random pauses of
200 to 600 milliseconds. Their expected combined delay is 0.8 seconds before
database and messaging overhead. That artificial delay is useful for exercising
progress, claims, metrics, and autoscaling, but it is not representative of a
real website scanner and must not be presented as measured scan performance.

## Other Throughput Gates

| Stage | Current configuration | Planning implication |
| --- | --- | --- |
| Report creation | 60 requests per minute per client IP | Abuse control; it is not a global API throughput limit |
| Outbox relay | Up to 50 messages per run, then a 2-second pause | At most 25 messages per second per relay before execution time |
| Local relay | 1 replica | Nominal dispatch ceiling below 25 messages per second |
| Production relay | 2 replicas | Nominal dispatch ceiling below 50 messages per second |
| Worker | 1 concurrent report per pod | Scan duration determines worker throughput |
| Production worker | KEDA maximum of 50 pods | The table stops at the configured scaling boundary |

The sustainable platform rate is the lowest capacity among admission, durable
outbox publication, RabbitMQ, worker processing, and persistence.

## Replacing Assumptions

If the platform is run later, replace `S` with the observed mean from the
`app_reports_processing_duration_seconds` histogram and compare calculated
throughput with `app_reports_processed_total`. Keep the theoretical table until
the environment, dataset, test duration, and observed percentiles can be
reported alongside real measurements.
