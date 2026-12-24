# WhatsApp Notification Manager — Development Phases

## Delivery approach

Build the integration behind a disabled feature flag and release it through explicit gates. A phase is complete only when its exit criteria are met; later work must not conceal unresolved consent, security, or Meta setup blockers.

## Phase 0 — Scope and decision gate

### Work

- Review the client brief with the product owner and business administrator.
- Approve the initial event matrix: event key, trigger condition, recipient, delay, recurrence, cancellation rule, template, locale, and owner.
- Decide whether inbound replies are external-only or require an in-app inbox.
- Confirm single-business v1 versus multi-client onboarding.
- Approve consent wording, collection evidence, opt-out behavior, supported countries/languages, expected volume, and retention periods.
- Define administrator roles and access to phone numbers, message bodies, failures, retries, and exports.
- Record non-functional targets for delivery latency, availability, throughput, and support response.

### Deliverables

- Signed-off scope and out-of-scope list.
- Approved event/recipient matrix.
- Consent and data-retention decision record.
- Environment and ownership matrix.

### Exit criteria

- Every item in the “Decisions required” table in `architecture.md` has an owner and approved answer.
- No candidate notification trigger is treated as committed without approval.
- Multi-client onboarding and in-app conversation UI are explicitly included or deferred.

## Phase 1 — Meta business and environment setup

### Work

- Obtain administrator access to the company's Meta Business Portfolio.
- Create/connect the Meta developer app, WhatsApp use case, WABA, and business phone number.
- Complete verification and billing steps required for the target markets.
- Start with Meta's test number and approved test recipients.
- Provision separate non-production and production credentials/IDs.
- Request only necessary permissions and establish a production-token rotation process.
- Add documented environment placeholders and protected deployment secrets.

### Deliverables

- Meta asset inventory with owner (no token values in the document).
- Test sender and approved test-recipient list.
- Environment configuration checklist.
- Credential issuance and rotation runbook.

### Exit criteria

- A protected server environment can authenticate to the supported Graph API version.
- No secret appears in Git, Vue code, browser responses, screenshots, or ordinary logs.
- Test and production identifiers cannot be confused by configuration.

## Phase 2 — Application foundation and schema

### Work

- Add the disabled WhatsApp feature configuration and environment validation.
- Implement migrations and models from `database-schema.md`.
- Add backed enums, encrypted casts, phone normalization/HMAC service, factories, and authorization policies.
- Add dedicated queue naming/configuration while retaining the existing Laravel queue infrastructure.
- Establish structured, redacted logging and metrics names.
- Seed only safe local template/contact fixtures; never copy production recipient data.

### Deliverables

- Reviewed migrations, models, factories, enums, configuration, and policy skeletons.
- Schema diagram aligned with implemented foreign keys/indexes.
- Automated schema, encryption, uniqueness, and authorization tests.

### Exit criteria

- Migrations pass on the supported database and test database.
- Unique constraints prove message and webhook deduplication at database level.
- Sensitive model fields do not serialize or log in plaintext.
- Feature remains disabled and no external message can be sent.

## Phase 3 — Consent and recipient management

### Work

- Implement recipient profile create/update with E.164 normalization.
- Implement transactional opt-in/opt-out state changes and immutable consent history.
- Implement event preferences and locale/timezone management.
- Add administrator/self-service pages as approved by the access model.
- Add opt-out keyword processing hooks without enabling conversation features.
- Implement masked phone display and restricted detail access.

### Deliverables

- Consent service and recipient/preference endpoints/pages.
- Consent audit view.
- Tests for opt-in, opt-out, correction, race conditions, masking, and authorization.

### Exit criteria

- A contact with unknown/opted-out consent cannot pass send eligibility.
- Opt-out overrides event preference and suppresses already queued work at send time.
- Consent evidence is attributable and queryable without exposing unnecessary personal data.

## Phase 4 — Template catalog and outbound pipeline

### Work

- Create and submit templates in the correct Meta categories and languages.
- Implement template synchronization and parameter-schema validation.
- Implement the Cloud API client with pinned API version, timeouts, normalized errors, and redaction.
- Implement notification orchestration, idempotency, transactional creation, and after-commit dispatch.
- Implement the send job, attempt history, bounded retry/backoff, and permanent-error classification.
- Add a manual test-send action limited to authorized test recipients.

### Deliverables

- Approved test templates.
- Template catalog/sync UI or command.
- API client, orchestrator, send job, and operational message views.
- HTTP-faked success/failure/retry test suite.

### Exit criteria

- An approved template reaches a consenting test recipient.
- API acceptance is displayed as `accepted`, not `delivered`.
- Duplicate commands create one message and at most one accepted provider send.
- Invalid recipients, rejected templates, expired tokens, rate limits, timeouts, and provider failures follow documented retry rules.

## Phase 5 — Webhooks, delivery status, and inbound receipt

### Work

- Expose the HTTPS verification and event endpoint.
- Implement challenge validation and raw-body signature validation.
- Add durable webhook inbox, unique deduplication, fast acknowledgement, and queued processing.
- Apply monotonic status projection for sent/delivered/read/failed events.
- Persist inbound replies securely and update the last-customer-message timestamp.
- Connect opt-out detection to the consent service.
- Add replay-safe administrative recovery for failed webhook processing.

### Deliverables

- Configured Meta webhook subscription.
- Webhook controller and processor jobs.
- Message status timeline and inbound audit record.
- Signature, duplicate, out-of-order, malformed, and replay tests.

### Exit criteria

- Verification succeeds only with the configured token.
- Invalid signatures produce no business/database effects beyond safe security telemetry.
- Redelivery does not repeat status, inbound, opt-out, or domain actions.
- A real test reply is received through the webhook and linked/matched when possible.
- Delivery/read is shown only after corresponding verified events.

## Phase 6 — Approved business triggers and reminders

### Work

- Implement one adapter per approved domain event; do not couple domain models to Meta.
- Implement scheduled reminder scans in bounded batches.
- Re-check underlying resource visibility and recipient eligibility when creating and sending.
- Cancel/suppress obsolete reminders when a task is completed, an approval is resolved, or the recipient loses access.
- Create deterministic idempotency keys for every event and reminder slot.
- Add localized template parameter mapping and safe application links.

### Deliverables

- Implemented event matrix with traceability to tests and templates.
- Scheduler entries and operational commands.
- Trigger-level metrics and support filters.

### Exit criteria

- Every trigger has tests for eligible, unauthorized, opted-out, duplicate, obsolete, and missing-template cases.
- Re-running listeners/schedules cannot create duplicate sends.
- Every link requires the application's normal authentication and authorization.
- Only approved triggers are enabled.

## Phase 7 — Administration and operations

### Work

- Complete overview, template, recipient, message, failure, and settings pages.
- Add filters by status, trigger, template, locale, and date without exposing secret payloads.
- Add restricted retry/cancel actions with audit records.
- Add health metrics and alerts for queue backlog, webhook silence/failure, token errors, template failures, and delivery degradation.
- Implement retention/anonymization jobs and dry-run reporting.
- Write troubleshooting, token rotation, queue recovery, webhook recovery, and outage runbooks.

### Deliverables

- Authorized Inertia/Vue administration area.
- Metrics/dashboard and alert definitions.
- Retention jobs and operational runbooks.

### Exit criteria

- Support staff can diagnose a failure using safe identifiers and status history.
- A developer can rotate credentials without a code change.
- Retention jobs preserve required consent evidence and do not break relational integrity.
- Unauthorized users cannot access manager routes or infer message/contact details.

## Phase 8 — Security review, UAT, and controlled rollout

### Work

- Run automated quality gates and a focused security/privacy review.
- Execute the client acceptance scenarios with dedicated test recipients.
- Test the 24-hour window rules if any free-form behavior was separately approved.
- Test invalid recipient, rejected/paused template, expired token, transient outage, queue retry, duplicate webhook, opt-out, and access revocation.
- Verify production webhook TLS/reachability, queue workers, scheduler, alerts, backups, and kill switch.
- Enable one low-risk trigger for a small production pilot, observe, then expand deliberately.

### Deliverables

- UAT evidence mapped to acceptance criteria.
- Production readiness and rollback checklist.
- Configuration/handover guide, approved template inventory, test results, and troubleshooting guide.

### Exit criteria

- `composer test`, `npm run check`, `npm run types:check`, and `npm run build` pass.
- The client accepts delivery/status, consent, opt-out, duplicate prevention, failure handling, and access-control behavior.
- Operations owns alerts and runbooks.
- The product owner explicitly approves expansion beyond the pilot.

## Suggested workstream order

```mermaid
flowchart LR
    P0[0 Decisions] --> P1[1 Meta setup]
    P0 --> P2[2 Foundation]
    P1 --> P4[4 Outbound]
    P2 --> P3[3 Consent]
    P2 --> P4
    P4 --> P5[5 Webhooks]
    P3 --> P6[6 Triggers]
    P5 --> P6
    P5 --> P7[7 Operations]
    P6 --> P8[8 UAT and rollout]
    P7 --> P8
```

Meta business setup and application foundation can proceed in parallel after the scope gate. Trigger implementation waits for both consent enforcement and the reliable message/webhook pipeline.

## Definition of handover complete

- Required credentials and IDs are inventoried by owner and environment without exposing secret values.
- Approved templates and their parameter contracts are documented.
- Configuration, deployment, workers, scheduler, webhook, monitoring, retention, and rollback procedures are current.
- Test/UAT evidence covers all client acceptance criteria.
- Known limitations and deferred decisions are accepted by the product owner.
- A named operational owner can troubleshoot failed messages and execute token/webhook/queue recovery.

