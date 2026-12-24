# WhatsApp Notification Manager — Database Schema

## 1. Design goals

The schema supports consent enforcement, reliable queued delivery, webhook deduplication, accurate status history, and operational troubleshooting. It targets the repository's Laravel migrations and MySQL runtime while avoiding MySQL-only `ENUM` columns so tests can remain portable.

All timestamps are stored in UTC. Application enums validate string state fields. Primary keys use Laravel `id()` unless the application adopts ULIDs consistently before these migrations are created.

## 2. Relationship overview

```mermaid
erDiagram
    users ||--o| whatsapp_contacts : has
    whatsapp_contacts ||--o{ whatsapp_contact_consents : projects
    whatsapp_contacts ||--o{ whatsapp_consent_events : records
    whatsapp_contacts ||--o{ whatsapp_notification_preferences : configures
    whatsapp_contacts ||--o{ whatsapp_messages : exchanges
    whatsapp_templates ||--o{ whatsapp_messages : renders
    whatsapp_messages ||--o{ whatsapp_message_attempts : attempts
    whatsapp_messages ||--o{ whatsapp_message_status_events : receives
    whatsapp_webhook_events ||--o{ whatsapp_message_status_events : produces
    whatsapp_webhook_events ||--o{ whatsapp_messages : contains_inbound
```

Existing Laravel `jobs`, `job_batches`, and `failed_jobs` tables continue to provide queue infrastructure and are not duplicated here.

## 3. Table specifications

### 3.1 `whatsapp_contacts`

One WhatsApp recipient profile per application user in v1. Current consent is kept in a separate scope-level projection; every transition is also written to `whatsapp_consent_events`.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `user_id` | bigint unsigned | yes | null | Unique FK to `users.id`; null when the user deletes their account |
| `phone_number` | text | no | — | E.164 value encrypted by an application cast |
| `phone_number_hmac` | char(64) | no | — | Unique keyed HMAC of normalized E.164 number |
| `display_phone_last4` | char(4) | yes | null | Safe masked-display suffix |
| `locale` | varchar(16) | no | configured default | WhatsApp template locale such as `en_US` |
| `timezone` | varchar(64) | no | application default | IANA timezone for reminder timing |
| `recipient_status` | varchar(32) | no | `active` | `active`, `invalid`, `blocked`, `disabled` |
| `last_customer_message_at` | timestamp | yes | null | Latest valid inbound customer message |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |
| `deleted_at` | timestamp | yes | null | Optional soft delete; does not erase audit history |

Constraints and indexes:

- Unique: `user_id`.
- Unique: `phone_number_hmac` among active records; choose a documented soft-delete reuse policy.
- Index: `recipient_status`.
- Index: `last_customer_message_at` only if service-window queries require it.
- Foreign key: `user_id` references `users.id` with `nullOnDelete()`. A detached contact retains consent history and is ineligible for sending. Anonymization and purge follow the approved retention policy.

`phone_number_hmac` uses a dedicated rotatable key, not the encrypted ciphertext and not plain SHA-256. Normalize to E.164 before encryption and HMAC calculation.

### 3.2 `whatsapp_contact_consents`

Current consent projection by scope. This table is optimized for send-time enforcement; the event table remains the audit source.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `contact_id` | bigint unsigned | no | — | FK to `whatsapp_contacts.id` |
| `scope` | varchar(32) | no | — | `all`, `utility`, `marketing`, `authentication`, or approved future scope |
| `status` | varchar(32) | no | `unknown` | `unknown`, `opted_in`, or `opted_out` |
| `consented_at` | timestamp | yes | null | Latest effective opt-in time |
| `opted_out_at` | timestamp | yes | null | Latest effective opt-out time |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique: (`contact_id`, `scope`).
- Index: (`scope`, `status`).
- Foreign key: contact uses `restrictOnDelete()` unless an approved purge workflow replaces it.

An opted-out `all` row suppresses every category. Category-specific sends must also satisfy the consent policy approved for that category; marketing consent is never inferred from a utility or global channel opt-in.

### 3.3 `whatsapp_consent_events`

Append-only audit records for opt-in, opt-out, and administrative corrections.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `contact_id` | bigint unsigned | no | — | FK to `whatsapp_contacts.id` |
| `state` | varchar(32) | no | — | `opted_in` or `opted_out` |
| `scope` | varchar(32) | no | `all` | `all`, `utility`, `marketing`, or approved future scope |
| `source` | varchar(64) | no | — | `profile`, `admin`, `webhook_keyword`, `import`, etc. |
| `evidence` | json | yes | null | Minimal structured proof; exclude secrets and unnecessary content |
| `actor_user_id` | bigint unsigned | yes | null | Authorized user who recorded the change |
| `occurred_at` | timestamp | no | — | When the consent action occurred |
| `created_at` | timestamp | no | — | When the application stored it |

Constraints and indexes:

- Index: (`contact_id`, `occurred_at`).
- Index: (`state`, `occurred_at`) for compliance reports.
- Foreign keys: contact uses `restrictOnDelete()`; actor uses `nullOnDelete()`.
- No update/delete through normal application services. Corrections append a new event.

The consent service must update the matching current projection and append this event in one transaction.

### 3.4 `whatsapp_notification_preferences`

Per-contact event preferences. Absence means the trigger's documented default, but consent and recipient status always take precedence.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `contact_id` | bigint unsigned | no | — | FK to contact |
| `event_key` | varchar(100) | no | — | Stable key such as `task.assigned` |
| `enabled` | boolean | no | true | Event-level preference |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique: (`contact_id`, `event_key`).
- Foreign key: contact uses `cascadeOnDelete()` only if contact deletion is approved; otherwise restrict.

### 3.5 `whatsapp_templates`

Local projection of templates approved or reviewed in Meta.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `meta_template_id` | varchar(100) | yes | null | Provider template identifier |
| `waba_id` | varchar(100) | no | — | Account from which the template was synchronized |
| `name` | varchar(512) | no | — | Meta template name |
| `language` | varchar(16) | no | — | Template language/locale |
| `category` | varchar(32) | no | — | `utility`, `marketing`, `authentication`, or provider value |
| `status` | varchar(32) | no | `draft` | `draft`, `pending`, `approved`, `rejected`, `paused`, `disabled` |
| `parameter_schema` | json | no | — | Named local parameters mapped to Meta components/positions |
| `components_snapshot` | json | yes | null | Sanitized provider component structure for review/debugging |
| `rejection_reason` | text | yes | null | Safe provider reason |
| `last_synced_at` | timestamp | yes | null | Last successful provider sync |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique: (`name`, `language`).
- Unique nullable: `meta_template_id` when provider guarantees it is stable/unique.
- Index: (`status`, `category`).

Only templates with `status = approved` may create a new outbound send. The resolved template metadata and parameters are snapshotted on the message so later template edits do not rewrite history.

### 3.6 `whatsapp_messages`

Canonical record for outbound notification intents and inbound customer messages.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | char(36) | no | — | UUID primary key; safe external reference |
| `contact_id` | bigint unsigned | yes | null | Null only while an inbound sender cannot be matched |
| `template_id` | bigint unsigned | yes | null | Required for v1 outbound messages; null for inbound |
| `origin_webhook_event_id` | char(36) | yes | null | Webhook envelope that contained an inbound message |
| `counterparty_phone_number` | text | no | — | Encrypted E.164 destination/sender snapshot |
| `counterparty_phone_hmac` | char(64) | no | — | Keyed HMAC for matching and support lookup |
| `counterparty_phone_last4` | char(4) | yes | null | Safe masked-display suffix |
| `direction` | varchar(16) | no | — | `outbound` or `inbound` |
| `status` | varchar(32) | no | — | Current projected status |
| `event_key` | varchar(100) | yes | null | Approved trigger key |
| `source_type` | varchar(100) | yes | null | Controlled morph alias, not a PHP class name |
| `source_id` | varchar(64) | yes | null | Domain record identifier |
| `idempotency_key` | char(64) | yes | null | Required/unique for outbound notifications |
| `meta_message_id` | varchar(255) | yes | null | Provider message ID; unique when present |
| `sender_phone_number_id` | varchar(100) | yes | null | Configured Meta sending ID captured for outbound work |
| `template_name_snapshot` | varchar(512) | yes | null | Name used for outbound send |
| `template_language_snapshot` | varchar(16) | yes | null | Language used for outbound send |
| `template_parameters` | longtext | yes | null | Encrypted JSON or separately encrypted value |
| `message_type` | varchar(32) | no | `template` | `template`, `text`, `image`, `document`, etc. |
| `content` | longtext | yes | null | Encrypted inbound body or sanitized content descriptor |
| `reply_to_meta_message_id` | varchar(255) | yes | null | Provider context for replies |
| `scheduled_for` | timestamp | yes | null | Intended send time |
| `queued_at` | timestamp | yes | null | First queue time |
| `accepted_at` | timestamp | yes | null | Provider API acceptance time |
| `sent_at` | timestamp | yes | null | Provider sent event time |
| `delivered_at` | timestamp | yes | null | Provider delivered event time |
| `read_at` | timestamp | yes | null | Provider read event time |
| `failed_at` | timestamp | yes | null | Final/provider failure time |
| `suppressed_at` | timestamp | yes | null | Eligibility suppression time |
| `failure_code` | varchar(100) | yes | null | Safe normalized/provider code |
| `failure_summary` | varchar(500) | yes | null | Redacted operational summary |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique nullable: `idempotency_key`.
- Unique nullable: `meta_message_id`.
- Index: (`contact_id`, `created_at`).
- Index: (`counterparty_phone_hmac`, `created_at`).
- Index: (`direction`, `status`, `created_at`).
- Index: (`event_key`, `created_at`).
- Index: (`source_type`, `source_id`).
- Index: (`status`, `scheduled_for`) for dispatch/recovery queries.
- Foreign keys: contact, template, and origin webhook event use `restrictOnDelete()` to preserve history.
- Application check: outbound requires `idempotency_key`; inbound requires `meta_message_id`; v1 outbound requires a template.

Do not enforce provider event ordering by timestamp alone. The status projector must use an allowed monotonic transition map and tolerate duplicate/out-of-order events.

### 3.7 `whatsapp_message_attempts`

One row for each outbound HTTP attempt. It supports retry analysis without overwriting the previous failure.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `message_id` | char(36) | no | — | FK to `whatsapp_messages.id` |
| `attempt_number` | unsigned smallint | no | — | Starts at 1 per message |
| `outcome` | varchar(32) | no | — | `accepted`, `transient_failure`, `permanent_failure`, `unknown` |
| `http_status` | unsigned smallint | yes | null | HTTP response status |
| `provider_error_code` | varchar(100) | yes | null | Provider code without sensitive payload |
| `error_summary` | varchar(500) | yes | null | Redacted summary |
| `request_id` | varchar(255) | yes | null | Safe provider request/trace ID |
| `started_at` | timestamp | no | — | Attempt start |
| `finished_at` | timestamp | yes | null | Attempt completion |
| `next_retry_at` | timestamp | yes | null | Calculated retry time |
| `created_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique: (`message_id`, `attempt_number`).
- Index: (`outcome`, `created_at`).
- Foreign key: message uses `cascadeOnDelete()` only as part of an approved retention purge.

Never store authorization headers, raw access tokens, or full request/response bodies here.

### 3.8 `whatsapp_webhook_events`

Durable inbox for verified webhook delivery and deduplication.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | char(36) | no | — | UUID primary key |
| `deduplication_key` | char(64) | no | — | Unique key from provider IDs/type or fallback HMAC |
| `event_type` | varchar(100) | no | — | Normalized status/message/system event type |
| `provider_object_id` | varchar(255) | yes | null | Relevant Meta message/event identifier |
| `signature_valid` | boolean | no | true | Rows should normally exist only after validation |
| `payload` | longtext | yes | null | Encrypted, retention-limited raw/minimized JSON |
| `payload_hmac` | char(64) | no | — | Integrity/deduplication aid without exposing content |
| `processing_status` | varchar(32) | no | `pending` | `pending`, `processing`, `processed`, `ignored`, `failed` |
| `received_at` | timestamp | no | — | HTTP receipt time |
| `processed_at` | timestamp | yes | null | Successful/ignored completion time |
| `last_error` | varchar(500) | yes | null | Redacted error summary |
| `created_at` | timestamp | no | — | Laravel timestamp |
| `updated_at` | timestamp | no | — | Laravel timestamp |

Constraints and indexes:

- Unique: `deduplication_key`.
- Index: (`processing_status`, `received_at`).
- Index: (`event_type`, `received_at`).
- Index: `provider_object_id`.

Invalid-signature bodies should be rejected before durable payload storage. Security counters/logs may record only non-sensitive request metadata.

### 3.9 `whatsapp_message_status_events`

Append-only delivery timeline derived from verified webhooks.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint unsigned | no | — | Primary key |
| `message_id` | char(36) | no | — | FK to message |
| `webhook_event_id` | char(36) | yes | null | FK to webhook event |
| `status` | varchar(32) | no | — | Provider/local normalized status |
| `provider_timestamp` | timestamp | yes | null | Event time supplied by provider |
| `error_code` | varchar(100) | yes | null | Provider status error code |
| `error_summary` | varchar(500) | yes | null | Redacted reason |
| `created_at` | timestamp | no | — | Local processing time |

Constraints and indexes:

- Unique: (`webhook_event_id`, `message_id`, `status`) when webhook event ID is present.
- Index: (`message_id`, `provider_timestamp`).
- Index: (`status`, `created_at`).
- Foreign keys: message and webhook event use `restrictOnDelete()` until retention rules explicitly allow purge.

### 3.10 `whatsapp_message_actions`

The admin area uses `whatsapp_message_actions` to record message cancellations. It stores the action, timestamp, a required message UUID with a restricted foreign key, and an optional actor user ID cleared on account deletion. The action and message state change commit in the same transaction.

## 4. Optional tables, not part of v1

Do not create these until the corresponding scope is approved:

- `whatsapp_accounts` and `whatsapp_phone_numbers` for multiple WABAs or tenant connections.
- `whatsapp_conversations`, `whatsapp_conversation_assignments`, and agent read state for an in-app inbox.
- `whatsapp_automation_rules` for administrator-editable trigger definitions.
- `whatsapp_template_versions` if the product needs local template authoring/versioning.

If multi-account support is approved later, add `whatsapp_account_id` to contacts, templates, messages, and webhook events, then change uniqueness constraints to be account-scoped.

## 5. Transaction boundaries and concurrency

- Create an outbound message and dispatch its job with `afterCommit()`.
- Enforce duplicate prevention with the unique `idempotency_key`, not a “check then insert” query.
- Claim a send by atomic conditional update or `lockForUpdate()` inside a short transaction; never hold a database lock during the HTTP request.
- Reserve an attempt number before sending and finalize the row afterward.
- Apply a consent event plus its current projection in one transaction.
- Insert the webhook event using the unique deduplication key; a duplicate-key result is a successful no-op.
- Apply a status event and update the message projection in one transaction.

## 6. Data classification and retention

| Data | Classification | Storage rule | Retention action |
| --- | --- | --- | --- |
| Access token/app secret | Secret | Deployment secret store only | Rotate; never persist in these tables |
| Phone number | Personal data | Encrypted plus HMAC lookup | Anonymize/purge under approved policy |
| Template parameters | Potential personal data | Encrypted; minimize fields | Purge/anonymize after operational need |
| Inbound message content | Personal/possibly sensitive | Encrypted and tightly authorized | Short approved retention unless legally required |
| Webhook payload | Personal/operational | Minimize, encrypt, restrict | Purge on a short schedule |
| Consent events | Compliance record | Append-only, minimal evidence | Retain per approved legal/business policy |
| Status/attempt metadata | Operational | Redacted | Aggregate or purge per approved policy |

The production release cannot complete until exact retention periods, export needs, and anonymization behavior are approved.

## 7. Migration order

1. Create `whatsapp_contacts`.
2. Create `whatsapp_contact_consents`, `whatsapp_consent_events`, and `whatsapp_notification_preferences`.
3. Create `whatsapp_templates` and `whatsapp_webhook_events`.
4. Create `whatsapp_messages`.
5. Create `whatsapp_message_attempts` and `whatsapp_message_status_events`.
6. Add optional audit integration only after confirming the application's audit mechanism.

Each migration must have a safe `down()` method for an empty/non-production installation. Once production history exists, rollback procedures should disable the feature instead of dropping data-bearing tables.

## 8. Model conventions

- Use PHP backed enums for direction, consent, recipient, template, message, webhook, and attempt states.
- Use encrypted casts for phone number, parameters, content, and retained payload.
- Hide encrypted/sensitive fields from serialization.
- Use explicit relationships and query scopes; avoid global scopes that could hide failed/suppressed records from operational jobs.
- Use controlled morph aliases for `source_type` if a polymorphic link is implemented.
- Do not put API calls or queue dispatches in model observers.
- Factories must generate fake phone numbers and content only.

## 9. Schema acceptance checks

- Two scheduler runs cannot insert the same idempotency key.
- Two deliveries of the same webhook cannot create duplicate status or inbound-message effects.
- Send claims and consent writes serialize on the contact row. An opt-out committed before the claim suppresses the send. An already claimed external send may be in flight.
- An accepted API response without a webhook remains `accepted`, never `delivered`.
- Out-of-order status events cannot downgrade `read` to `sent`.
- Deleting a user cannot silently destroy consent or delivery evidence.
- Sensitive columns are encrypted at rest and excluded from JSON/logging.
- Operational filters use indexed columns and do not decrypt every contact to find a phone number.

