# Clarity dimension normalization

Clarity response dimension keys are not treated as case-sensitive. A requested `URL` dimension therefore matches response keys such as `URL` and `Url`; the requested name remains unchanged when constructing the API request.

For each requested dimension, the normalizer stores its canonical package key and a nullable value. A null value, an empty string, and a dimension absent from a row all represent an unavailable dimension value. They do not invalidate a row that contains valid numeric metrics, and the package never writes literal `null`, `undefined`, or `unknown` values.

When multiple dimensions are present, the persisted `dimension_key` contains stable `key=value` components. An unavailable value is represented by an empty component, for example `url=|source=search`. The metric `record_hash` is generated from this normalized key, so capitalization differences do not create separate identities.

The Phase 3.1 schema fix widens unindexed external dimension keys and labels to 1024 characters. Provider hosts and external identifiers are widened as well. Existing indexes remain short and hash-based, preserving compatibility with MySQL 8, MariaDB 10.3, and utf8mb4 index-length limits. Migration `2026_01_01_000010_widen_insights_external_values` applies the change to already-migrated applications.
