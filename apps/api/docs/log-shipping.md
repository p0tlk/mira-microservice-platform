# Log Shipping Contract

## Application Boundary

The application writes newline-delimited Monolog JSON to the container output streams. It does not connect to Elasticsearch, retry indexing requests, or buffer search-cluster outages. Those responsibilities belong to the deployment collector, such as Filebeat, Vector, Fluent Bit, or an OpenTelemetry Collector.

The `job_dispatch` channel is emitted directly to standard error in production. Other application errors are emitted by the main JSON handler.

## Collector Requirements

- Parse each line as JSON exactly once and preserve the original timestamp, level, channel, message, context, and extra objects.
- Preserve `request_id`, `report_id`, `outbox_message_id`, `message_id`, `route`, `source`, `outcome`, `duration_seconds`, `exception`, and `poisoned` when present.
- Add deployment metadata such as service name, environment, version, instance, region, and container identifier in the collector.
- Buffer and retry outside the PHP process with bounded disk usage and backpressure alerts.
- Route malformed non-JSON lines to a fallback dataset instead of dropping them.
- Redact infrastructure credentials and avoid deriving metric labels from log fields.

## Elasticsearch Target

Use a versioned data stream or index family such as `micro-api-logs-*`. Apply mappings for identifiers and outcome fields as keywords, timestamps as dates, and `duration_seconds` as a floating-point value. Keep exception messages searchable but do not aggregate on them.

Collector failure must not change API or relay behavior. Alert on collector backlog, rejected documents, mapping failures, and sustained output unavailability.
