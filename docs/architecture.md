# WhatsApp Notification Manager — Implementation Architecture

## 1. Purpose

This document turns the client brief in [`requirements_whatsapp-notification-manager.docx`](./requirements_whatsapp-notification-manager.docx) into an implementation design for this Laravel 13 and Vue 3 application.

The first release will send approved WhatsApp templates through Meta's official WhatsApp Cloud API, enforce consent and opt-out rules, process delivery and inbound-message webhooks, and give authorized administrators enough visibility to operate and troubleshoot the integration.

## 2. Scope baseline

### Included in v1

- One company-owned Meta Business Portfolio, WhatsApp Business Account (WABA), and sending phone number.
- A server-side WhatsApp Cloud API client; credentials never reach Vue or browser responses.
- Approved template messages for confirmed application events.
- Per-recipient consent, opt-out suppression, language, and notification preferences.
- Queued sending, bounded retry, idempotency, and duplicate prevention.
- Webhook verification, signature validation, deduplication, and asynchronous processing.
- Sent, delivered, read, and failed status tracking when Meta provides those events.
- Receipt and secure persistence of inbound replies for audit/processing.
- An administrator UI for connection health, templates, recipients/consent, message history, and failures.
- Separate test and production configuration.

### Deferred until the client decides

- Showing conversations and replies inside the application.
- Assigning conversations to agents or teams.
- Sending free-form replies from the application.
- Allowing multiple client businesses to connect their own WABAs.
- Embedded Signup, App Review, or Advanced Access for client onboarding.
- Runtime-editable automation rules. Initial trigger rules should remain explicit application code/configuration.

Receiving an inbound message through the webhook is included because it is an acceptance criterion. A conversation inbox is not included unless separately approved.

## 3. Decisions required before trigger development

| Decision | Required answer | Default used by this design |
| --- | --- | --- |
| Initial events | Exact events, recipients, delay, reminder cadence, and cancellation rules | Task assignment, approaching deadline, approval request are candidates only |
| Recipient identity | Which application entity owns a WhatsApp number | Existing `users` record |
| Consent | Collection point, evidence, wording, and opt-out keywords/process | Explicit opt-in; any recorded opt-out suppresses all new sends |
| Languages | Supported template languages and fallback | Recipient locale, then configured default |
| Replies | External handling or in-app display | Persist and acknowledge operationally; no inbox UI |
| Data retention | Retention for payloads, message bodies, status events, and logs | Must be approved before production |
| Environments | Test and production WABA/number/app arrangement | Separate credentials and phone-number IDs |
| Authorization | Roles allowed to configure, view, retry, or export | Explicit policies; administrator access is not assumed from authentication alone |

No candidate trigger becomes active until its row in the event matrix has been approved by the product owner.

## 4. System context

```mermaid
flowchart LR
    Event[Application event or scheduler] --> Orchestrator[Notification orchestrator]
    Orchestrator --> Guard[Consent, preference, authorization, and template checks]
    Guard --> DB[(MySQL)]
    Guard --> Queue[Laravel queue]
    Queue --> Sender[WhatsApp send job]
    Sender --> Meta[Meta Graph API]
    Meta --> Webhook[Public HTTPS webhook]
    Webhook --> Inbox[Webhook event inbox]
    Inbox --> Processor[Webhook processor job]
    Processor --> DB
    DB --> Admin[Inertia and Vue admin UI]
```

The application database is the operational source of truth. Meta's message ID links a local message to later delivery events, but a successful send API response means `accepted`, not `delivered`.

## 5. Backend components

Suggested namespaces are design guidance; keep each class focused and name it for the business behavior it owns.

| Component | Suggested location | Responsibility |
| --- | --- | --- |
| WhatsApp configuration | `config/services.php` or `config/whatsapp.php` | Read environment values, defaults, feature flag, API version, and timeouts |
| Cloud API client | `app/Services/WhatsApp/WhatsAppCloudClient.php` | Build authenticated HTTP requests and normalize API responses/errors |
| Notification orchestrator | `app/Services/WhatsApp/NotificationOrchestrator.php` | Validate eligibility, resolve template/locale, create the message atomically, and dispatch after commit |
| Send job | `app/Jobs/WhatsApp/SendWhatsAppMessage.php` | Lock one message, send it, record the attempt, and schedule only safe retries |
| Webhook controller | `app/Http/Controllers/Webhooks/WhatsAppWebhookController.php` | Handle verification GET and signed POST requests with a fast response |
| Webhook processor | `app/Jobs/WhatsApp/ProcessWhatsAppWebhook.php` | Apply status updates, persist inbound messages, and invoke allowed business handlers |
| Consent service | `app/Services/WhatsApp/ConsentService.php` | Record auditable transitions and update the current suppression projection atomically |
| Template synchronizer | `app/Actions/WhatsApp/SyncWhatsAppTemplates.php` | Import Meta template IDs, categories, languages, and statuses |
| Trigger adapters | `app/Listeners/WhatsApp/*` | Translate approved domain events into notification commands |
| Scheduler | `routes/console.php` plus action/job classes | Find due reminders in bounded batches and emit idempotent commands |
| Policies | `app/Policies/*` | Protect configuration, recipient, message, and inbound-content access |

Use Laravel's HTTP client rather than making Graph API requests from controllers, models, Vue components, or domain listeners.

The client sends messages to `POST https://graph.facebook.com/{API_VERSION}/{PHONE_NUMBER_ID}/messages`. Request `whatsapp_business_messaging` for messaging and add `whatsapp_business_management` only where account/template management requires it.

## 6. Frontend modules

Add the manager under an authorization-protected administration area.

| Page | Minimum behavior |
| --- | --- |
| Overview | Feature/environment label, connection check, queue/webhook health, recent delivery counts, and current failures |
| Templates | Name, language, category, Meta status, last sync, and rejection reason; template creation may link to Meta in v1 |
| Recipients | Masked phone, locale, current consent, preference summary, invalid/blocked state, and consent history |
| Messages | Filterable direction, trigger, recipient, template, status, timestamps, and safe error summary |
| Message detail | Status timeline and attempts without secrets or unnecessary raw personal data |
| Settings | Non-secret IDs and operational defaults; secrets remain deployment configuration |

Vue pages must use typed props and existing UI primitives. Server-side policies and queries enforce access; hiding a button is never the authorization control.

## 7. Outbound message flow

1. An approved domain event or scheduled reminder creates a notification command with an immutable event key and source identifier.
2. The orchestrator resolves the intended user/contact and re-checks application authorization for the underlying task or approval.
3. It verifies that WhatsApp is enabled, the recipient has a usable number, current consent is opted in, the event preference is enabled, and an approved template exists for the chosen locale.
4. In one database transaction, it creates the message with a unique idempotency key and commits the resolved template parameters needed by the job.
5. The send job is dispatched only after the transaction commits.
6. The job acquires a row lock or atomically claims the message. Already accepted/final messages are no-ops.
7. The API client sends the template, stores Meta's message ID, and records the result as `accepted`.
8. Webhook events move the message to `sent`, `delivered`, `read`, or `failed` and append an immutable status record.

### Idempotency key

Use a deterministic key whose inputs describe one intended business notification, for example:

```text
sha256(environment | event_key | source_type | source_id | recipient_id | schedule_slot | template_id)
```

`schedule_slot` distinguishes legitimate reminders such as “24 hours before” and “1 hour before.” Re-running a scheduler or receiving a duplicate event must generate the same key.

## 8. Inbound webhook flow

### Verification request

- Compare the supplied verify token with configuration using a timing-safe comparison.
- Return the challenge only when the mode and token are valid.
- Rate-limit verification failures and never log the token.

### Event request

1. Read the raw request body before JSON mutation.
2. Validate Meta's signature with the app secret. Reject invalid signatures without queueing work.
3. Derive a stable deduplication key from Meta event/message identifiers; use a payload hash only as a fallback.
4. Persist a minimal webhook inbox record and return a success response quickly.
5. Dispatch processing after commit.
6. The processor applies status transitions or creates an inbound message exactly once.
7. An inbound customer message updates `last_customer_message_at`, which is the only local basis for the 24-hour service-window calculation.
8. Opt-out detection invokes the consent service before any optional conversation behavior.

Webhook redelivery may repeat transport processing, but it must never repeat a business action.

## 9. Status model

Outbound message status is a projection of recorded events.

```text
pending -> queued -> sending -> accepted -> sent -> delivered -> read
                 \-> suppressed
                 \-> failed
                 \-> cancelled
```

- `accepted` means Meta accepted the API request and returned a message ID.
- `delivered` is set only from a corresponding webhook event.
- `read` implies delivered even when intermediate events arrive late or out of order.
- A terminal failure never returns to pending automatically.
- Late or duplicate events are recorded, but cannot downgrade a more advanced status.
- Manual retry creates or re-queues an explicitly eligible attempt; it does not erase history.

## 10. Retry and failure rules

- Retry rate limits and explicit transient provider rejections with exponential backoff and jitter.
- Record timeouts, connection failures, interrupted workers, and other ambiguous send results as `outcome_unknown`. An automatic resend could deliver a second copy if Meta processed the original request.
- Do not automatically retry invalid numbers, permission failures, rejected/missing templates, malformed parameters, opted-out recipients, or other permanent client errors.
- Set a small, explicit maximum attempt count and a job retry deadline.
- Re-check opt-in, recipient state, template status, and cancellation conditions immediately before every retry.
- Respect a provider retry delay when available.
- Send exhausted or unexpected failures to the existing failed-jobs mechanism and expose a safe operational summary.
- Never use an unbounded `while` loop or recursively dispatch retries.

Exact attempt counts and delay values are operational configuration, not hardcoded business rules.

## 11. Consent, preferences, and 24-hour window

- Consent is explicit, attributable, timestamped, and supported by evidence appropriate to its source.
- `whatsapp_contact_consents` contains current scope-level projections for fast suppression; `whatsapp_consent_events` is the audit trail.
- Opt-out takes effect before subsequent outbound jobs are sent, including jobs already queued.
- Global opt-out overrides event-level preferences.
- Marketing consent must not be inferred from a utility notification opt-in.
- Outside the 24-hour customer-service window, only an approved template may be sent.
- Free-form outbound replies remain disabled in v1. If later enabled, eligibility is computed from the latest accepted inbound customer timestamp, never from a UI timer alone.

## 12. Configuration contract

Add placeholders to `.env.example`; real values belong only in protected deployment secrets.

```dotenv
WHATSAPP_ENABLED=false
WHATSAPP_GRAPH_API_VERSION=
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_WABA_ID=
WHATSAPP_DEFAULT_LOCALE=en_US
WHATSAPP_QUEUE=whatsapp
WHATSAPP_CONNECT_TIMEOUT_SECONDS=5
WHATSAPP_REQUEST_TIMEOUT_SECONDS=15
```

Do not provide a default API version in code that silently becomes stale. Pin a supported version per deployment and include an upgrade task in release maintenance.

## 13. Security and privacy

- Encrypt access tokens, app secrets, phone numbers, message bodies, and raw payloads where retained.
- Store a keyed HMAC of the normalized E.164 phone number for equality lookup and uniqueness; do not use an unkeyed phone hash.
- Mask phone numbers in lists and logs.
- Redact authorization headers, tokens, app secrets, message bodies, template parameters, webhook payloads, and signed URLs from logs.
- Validate webhook signature against the exact raw body.
- Apply least-privilege Meta permissions and rotate production tokens without code changes.
- Authorize every message-detail and linked-resource request on the server.
- Links in WhatsApp messages still lead through the application's normal authentication and authorization checks.
- Define and implement retention/purge jobs before production. A raw webhook payload must not be retained indefinitely by default.
- Record administrator changes to consent, settings, manual sends, retries, and exports in the application's audit mechanism.

## 14. Observability

Track at least:

- created, suppressed, accepted, delivered, read, and failed counts by trigger/template/locale;
- send latency and delivery latency;
- queue depth, oldest queued job age, retry count, and exhausted jobs;
- webhook signature failures, processing failures, duplicates, and last successfully processed event time;
- token/permission failures and template rejection/disablement;
- opt-in and opt-out transitions.

Alerts should identify the operational category without exposing recipient content or credentials.

## 15. Test strategy

### Automated

- Unit tests for phone normalization, idempotency key generation, status ordering, consent state transitions, locale fallback, retry classification, and template parameter validation.
- Feature tests for authorization, settings validation, consent operations, message filters, webhook verification, signature validation, duplicate webhook handling, and opt-out suppression.
- Queue tests using Laravel HTTP fakes for success, timeouts, rate limits, permanent failures, expired tokens, and retry exhaustion.
- Scheduler tests proving repeated scans do not create duplicate messages.
- Database tests for unique constraints and cascade/restrict behavior.

### Integration and UAT

- Send an approved template using Meta's test number and approved test recipients.
- Confirm accepted, sent/delivered/read/failed transitions from real webhooks.
- Receive a reply and confirm signature validation, deduplication, secure persistence, and service-window timestamp.
- Exercise invalid recipient, rejected template, expired token, transient failure, duplicate webhook, opt-out, and unauthorized-link cases.
- Run a controlled production pilot with dedicated recipients before general rollout.

## 16. Release and rollback

- Keep `WHATSAPP_ENABLED=false` through schema deployment, data setup, and smoke tests.
- Enable approved triggers individually; do not activate all candidates in one release.
- A kill switch must stop creation and sending of new outbound messages while preserving webhook processing.
- Rollback disables sending and trigger listeners first. Do not roll back migrations that would destroy message or consent history.
- Document token rotation, webhook reconfiguration, template failure, queue recovery, and Meta outage procedures before launch.

## 17. Related implementation documents

- [`database-schema.md`](./database-schema.md) — tables, constraints, indexes, retention, and migration order.
- [`phase.md`](./phase.md) — phased delivery plan and exit criteria.
- [`agent.md`](./agent.md) — mandatory implementation rules for developers and coding agents.

## 18. Source references from the client brief

Recheck these official/provider-maintained references during implementation and before launch because API versions, policy, eligibility, and pricing can change:

- [Meta WhatsApp Cloud API getting started](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started)
- [Meta WhatsApp Cloud API collection](https://www.postman.com/meta/whatsapp-business-platform/documentation/wlk6lh4/whatsapp-cloud-api)
- [WhatsApp Business Messaging Policy](https://whatsappbusiness.com/policy/)
- [WhatsApp Business Platform pricing](https://whatsappbusiness.com/products/platform-pricing/)

