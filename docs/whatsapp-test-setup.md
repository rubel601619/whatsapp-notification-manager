# WhatsApp test setup

The initial implementation supports an operator-run test send for one configured Meta account and an allowlisted application user. It supports static text templates and templates with positional body text parameters. The test path uses the contact's exact template locale.

## Configure the test environment

1. Complete Meta setup with a test number and approved test recipients. Put the access token, app secret, webhook verify token, WABA ID, phone-number ID, and supported Graph API version in the corresponding `WHATSAPP_*` entries in the local `.env`. Use a different verify token from the app secret.
2. Set `WHATSAPP_PHONE_HMAC_KEY` to a dedicated random secret of at least 32 characters. Keep it stable across restarts. Changing it requires recomputing existing phone fingerprints.
3. Set `WHATSAPP_TEST_USER_IDS` to a comma-separated list of the application user IDs approved for test messages. Keep the queue on a durable driver such as `database`.
4. Run the migrations and refresh Laravel's configuration. In two terminals start the queue worker and scheduler.

```powershell
php artisan migrate
php artisan config:clear
php artisan queue:work --queue=whatsapp-webhooks,whatsapp,default --timeout=45
php artisan schedule:work
```

For a custom `WHATSAPP_QUEUE`, use that name and its `-webhooks` variant. Keep the worker timeout below the queue connection's `retry_after`. Restart workers after changing configuration.

Set Meta's HTTPS callback URL to `/webhooks/whatsapp` on the test host. Enter the same verify token as in `.env` and subscribe to the `messages` field. Webhook receipt works while outbound sending is disabled. See [Meta's webhook setup guide](https://developers.facebook.com/docs/graph-api/webhooks/getting-started).

## Run a test

Use an existing application user and verified consent evidence. The following example assumes Meta lists the template in the `utility` category. Use the category in Meta and the contact ID returned when registering the user.

```powershell
php artisan whatsapp:contact 42 --locale=en_US --timezone=UTC
php artisan whatsapp:consent 1 utility opted_in --evidence=consent-record-42
php artisan whatsapp:templates:sync
```

After confirming the environment points to the Meta test sender, set `WHATSAPP_ENABLED=true`, clear configuration, and restart the worker. Run the test with a request key that identifies this intended send. Reuse the same key for a repeated command to retrieve the original message.

```powershell
php artisan whatsapp:test-send 42 approved_template smoke-001
php artisan whatsapp:status <message-uuid>
```

Use `--parameters=N` to enter positional template body values through hidden prompts. An `accepted` status means Meta accepted the request. `delivered` and `read` appear after verified status events. Have the recipient reply and confirm a `received` inbound record. A `STOP` reply records global opt-out once processed. The default keyword can be replaced with a comma-separated list in `WHATSAPP_OPTOUT_KEYWORDS`.

If a send becomes `outcome_unknown`, verify the outcome with Meta or the test recipient before initiating another send. At the end of testing, set `WHATSAPP_ENABLED=false`, refresh configuration, and restart the worker.

## Open the administrator area

Set `WHATSAPP_ADMIN_USER_IDS` in `.env` to a comma-separated list of verified application user IDs, then clear Laravel's configuration cache. Run the migrations and sign in as one of those users. Open **WhatsApp** in the sidebar or visit `/whatsapp`. The administrator and test-recipient allowlists are independent.

The overview displays local queue and webhook activity. Configuration indicators report the presence of settings. Delivery confirmation comes from verified Meta events. Operators can filter messages, inspect attempts, cancel queued outbound sends, review template statuses, and record consent against a verified evidence reference.

Business-event notifications depend on approved triggers and access rules. Production retention, alerting, and live rollout remain later phases.
