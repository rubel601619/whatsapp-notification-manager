# WhatsApp Notification Manager — Development Rules

## 1. Authority and scope

These rules apply to all developers and coding agents implementing the WhatsApp Notification Manager in this repository.

Use this precedence when instructions conflict:

1. Explicit, current product-owner decision or acceptance criterion.
2. Security, privacy, and legal/compliance requirements.
3. [`requirements_whatsapp-notification-manager.docx`](./requirements_whatsapp-notification-manager.docx).
4. [`architecture.md`](./architecture.md), [`database-schema.md`](./database-schema.md), and [`phase.md`](./phase.md).
5. Existing repository conventions.

Do not silently resolve a product decision in code. Record the question and keep the affected feature disabled when the answer changes scope, consent, recipients, message category, retention, or multi-tenant behavior.

## 2. Repository baseline

- Backend: PHP 8.3+, Laravel 13, Laravel HTTP client, Laravel queues/scheduler, PHPUnit.
- Frontend: Vue 3 Composition API, TypeScript, Inertia 3, Tailwind CSS 4, existing UI primitives.
- Local database: MySQL; keep migrations/tests portable where practical.
- Queue: existing database-backed queue unless an approved infrastructure decision changes it.
- Formatting and checks: Laravel Pint, Larastan, Vite Plus checks, Vue TypeScript checks, and PHPUnit.

Do not introduce a package, service, state-management library, alternate HTTP client, or queue backend unless the standard stack cannot satisfy a documented requirement and the change is approved.

## 3. Scope rules

- Implement one company-owned WABA/phone number for v1 unless multi-client onboarding is explicitly approved.
- Persist inbound replies for webhook acceptance/audit; do not build an inbox, assignment workflow, or free-form reply UI without approval.
- Treat task assignment, approaching deadline, and approval request as candidate triggers until the event matrix is signed off.
- Do not implement runtime-editable automation rules in v1; use explicit, testable trigger adapters.
- Do not infer marketing consent from general or utility consent.
- Do not hardcode Meta pricing, message category eligibility, or a forever-valid Graph API version.

## 4. Architecture rules

- All Meta API calls originate on the Laravel server through one typed Cloud API client.
- Controllers validate/authorize and delegate. They do not contain provider workflows.
- Vue components never call Meta directly and never receive provider credentials.
- Domain listeners create notification commands; they do not construct provider payloads.
- Models contain relationships, casts, scopes, and local invariants—not HTTP calls, queue orchestration, or hidden side effects.
- Use jobs for outbound sends and webhook processing.
- Dispatch jobs only after the transaction that creates their database work commits.
- Keep trigger adapters, orchestration, provider transport, consent, template resolution, and webhook projection as separate concerns.
- Prefer explicit value objects/enums for phone numbers, template parameters, statuses, and provider errors.

## 5. Security and privacy rules

- Never commit or print access tokens, app secrets, verify tokens, signed payloads, production phone numbers, or real message content.
- Keep secrets in environment/deployment secret storage. Add only empty placeholders to `.env.example`.
- Validate webhook signatures from the exact raw request body before parsing or persisting business data.
- Use timing-safe comparison for verification tokens.
- Encrypt phone numbers, message/template content, template parameters, and retained webhook payloads.
- Use a dedicated keyed HMAC of normalized E.164 numbers for lookup/uniqueness; never use a plain hash as anonymization.
- Mask phone numbers and minimize message content in the UI, logs, exceptions, notifications, tests, and screenshots.
- Redact authorization headers and sensitive JSON fields before logging HTTP failures.
- Use policies/authorization for every manager route, action, export, message detail, and linked application resource.
- Apply least-privilege Meta permissions and allow credential rotation without code changes.
- Collect only data needed for delivery, compliance, and approved support. Implement retention before production.
- Use synthetic recipients/content in fixtures and automated tests.

Any discovered credential must be treated as exposed: stop using it, notify the project owner, rotate it, and remove it from reachable history/logs using the approved incident process.

## 6. Consent and recipient rules

- Normalize a number to E.164 before storage, HMAC, comparison, or sending.
- A send is eligible only when the required current consent projections permit its category, the recipient is active, and the event preference permits it.
- Re-check eligibility immediately before every provider attempt, including retries.
- Record every opt-in/opt-out as an append-only consent event and update the current projection in the same transaction.
- An opt-out suppresses queued and future messages; no queue snapshot can override it.
- Keep evidence minimal, attributable, timestamped, and authorized.
- Treat unknown consent as not eligible.
- Use recipient locale with an explicit fallback; do not silently send a different language when the product has not approved fallback behavior.

## 7. Template and message rules

- Send only a Meta-approved template outside an eligible customer-service window.
- Free-form outbound messaging is disabled for v1 unless separately approved and tested.
- Validate all required template parameters and their types before queueing.
- Never place secrets or access-bypassing identifiers in template parameters or links.
- Snapshot the template name/language/parameters used for a message without duplicating unnecessary personal data.
- Display API success as `accepted`; only a verified status webhook can establish `delivered` or `read`.
- Do not allow a late/out-of-order event to downgrade message status.
- Do not alter or delete historical attempt/status rows to make a retry look successful.

## 8. Idempotency and concurrency rules

- Every outbound business notification has a deterministic idempotency key.
- Every webhook delivery has a database-enforced deduplication key.
- Rely on unique constraints plus conflict handling, not only application-level “exists” checks.
- Scheduler scans must be repeatable without duplicate messages.
- Webhook redelivery must be a successful no-op after the original effect.
- Use short transactions for claims and projections. Never hold a database lock while calling Meta.
- A job may be delivered more than once; its handler must be safe when repeated.
- Race tests must cover duplicate event creation, simultaneous workers, opt-out versus send, and duplicate/out-of-order webhooks.

## 9. Queue, retry, and failure rules

- Set explicit connection and request timeouts.
- Retry only errors classified as transient: eligible timeouts/network failures, rate limits, and documented provider server errors.
- Do not automatically retry invalid numbers, rejected templates, permission/authentication failures, invalid parameters, or consent suppression.
- Use bounded attempts, exponential backoff with jitter, and an explicit retry deadline.
- Respect a valid provider retry delay when supplied.
- Before a retry, re-check consent, recipient status, template status, trigger cancellation, and resource access.
- Never implement unbounded loops, recursive dispatch, or retries in a web request.
- Preserve a redacted attempt record and expose exhausted failures to operations.
- A manual retry is authorized and audited, and it must still pass all current eligibility checks.

## 10. Webhook rules

- Keep the public controller small: verify, persist a deduplicated inbox row, dispatch after commit, and return quickly.
- Reject invalid signatures without invoking business handlers.
- Tolerate unknown fields and event types; record/ignore safely instead of crashing the endpoint.
- Parse provider payloads defensively. Missing optional fields are not exceptional unless required for the specific handler.
- Store provider IDs and timestamps needed for traceability; minimize raw payload retention.
- Process each business effect exactly once even when transport is at least once.
- Update `last_customer_message_at` only from a valid inbound customer message.
- Send no automatic reply merely because an inbound message was received unless that behavior/template is approved.

## 11. Database rules

- Follow `database-schema.md`; update the document in the same change when an approved implementation differs.
- Use string columns plus PHP backed enums rather than database `ENUM`.
- Add foreign keys, unique constraints, and indexes deliberately; test the constraints that enforce correctness.
- Store all times in UTC and convert only at presentation/scheduling boundaries.
- Do not store PHP class names as durable polymorphic types; use a controlled morph map.
- Avoid destructive cascade deletes for consent/message history until retention behavior is approved.
- Production rollback disables the feature; it does not drop historical tables.
- Data backfills must be restartable, bounded, observable, and safe on partially processed data.

## 12. Backend code quality

- Use strict, typed method signatures and PHP backed enums for finite states.
- Prefer constructor injection and small interfaces at provider boundaries.
- Use Form Requests for non-trivial request validation and Policies/Gates for authorization.
- Use Laravel's HTTP fake in automated tests; automated tests must never call Meta.
- Return normalized provider result/error objects rather than leaking arbitrary response arrays across the application.
- Keep logs structured with safe IDs (`message_id`, `event_key`, provider request ID) and no personal content.
- Use database queries that are bounded and indexed; batch scheduled/retention work.
- Match existing Laravel formatting and naming conventions; run Pint on changed PHP files.

## 13. Frontend code quality

- Use `<script setup lang="ts">`, typed props/forms, and existing layouts/components.
- Keep pages thin; use focused components/composables for reusable interaction.
- Use Wayfinder/existing route conventions rather than hardcoded internal URLs.
- Present status labels accurately: queued, accepted, delivered, read, failed, suppressed, cancelled.
- Mask personal data by default and avoid rendering raw payloads or stack traces.
- Provide loading, empty, validation, and error states for every data operation.
- Ensure keyboard access, labels, focus handling, and readable status text; color alone must not convey status.
- Frontend checks do not replace backend validation or authorization.

## 14. Test requirements

Every implementation change includes tests proportional to its failure risk.

Minimum suites:

- Unit: normalization/HMAC, consent transitions, template parameter validation, idempotency, status ordering, retry classification, locale fallback.
- Feature: policies, manager routes/actions, webhook challenge/signature, opt-out, filters, masking, and validation.
- Queue/API: accepted send, permanent error, transient retry, retry exhaustion, stale/duplicate job, and eligibility change before retry.
- Concurrency/idempotency: duplicate trigger, repeated scheduler, duplicate webhook, out-of-order status, simultaneous claim, opt-out/send race.
- Integration/UAT: real Meta test-number scenarios are manual/controlled and use dedicated recipients.

Use `Carbon` test time or the repository's supported clock controls for deadline/window tests. Never make timing tests depend on wall-clock sleeps.

## 15. Required quality gates

Before marking an implementation task complete, run the relevant focused tests, then the repository gates:

```powershell
composer test
npm run check
npm run types:check
npm run build
```

If a full gate cannot run, report the exact command, failure, and unverified risk. Do not describe work as passing when only a subset ran.

## 16. Change discipline

- Read the current client brief and related implementation document before changing the integration.
- Keep changes scoped; do not refactor unrelated starter-kit code.
- Preserve user changes and do not overwrite a dirty worktree.
- Never modify `.env` with real credentials as part of implementation; update `.env.example` placeholders and documentation.
- Update documentation, configuration examples, tests, and runbooks in the same change as behavior.
- Migrations are additive once shared/production environments may have run them; use a new migration rather than editing history.
- Do not enable a trigger, production credential, or global feature flag as a side effect of deploying code.
- Use clear commits/PR descriptions that identify phase, decision record, schema effects, security effects, and rollback.

## 17. Definition of done

A task is done only when:

- Approved requirements and acceptance criteria are traceable to code/tests.
- Security, authorization, consent, idempotency, retry, and privacy paths are handled.
- Database constraints and migrations match `database-schema.md`.
- User-visible statuses and errors are accurate and redacted.
- Focused tests and required quality gates pass.
- Operational logging/metrics and failure recovery exist where the task introduces new failure modes.
- Documentation and `.env.example` are current.
- No secret or real recipient/message data was added to source control.
- The feature remains disabled until its phase exit and release approval are complete.

