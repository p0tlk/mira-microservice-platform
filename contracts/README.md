# Report Requested Event Contract

This directory is the canonical producer-to-worker contract for
`report.requested` version 1. The schema is pinned to SHA-256
`67803e3135aff8e80ef56b54cc3e796133777f4b3db7109bb03702d4ae436b71`.
CI verifies the checksum, compiles the JSON Schema Draft 2020-12 document,
validates the example, and runs the real producer-to-worker serializer test.

The API and worker must not keep repository-local schema copies. A compatible
clarification to v1 requires matching serializer tests. Any incompatible change
requires a new event version rather than editing v1 in place.

`report-requested.v1.example.json` is the unchanged JSON body example.
`report-requested.v1.headers.example.json` shows the producer headers,
including both standard `Content-Type` and the required application header
`X-MiRa-Content-Type` used after the AMQP transport boundary.
