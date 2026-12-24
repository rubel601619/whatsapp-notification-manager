<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Input from '@/components/ui/input/Input.vue';
import OperationsTable from '@/components/whatsapp/OperationsTable.vue';
import PageLinks from '@/components/whatsapp/PageLinks.vue';
import StatusBadge from '@/components/whatsapp/StatusBadge.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { maskedPhone, statusLabel, utcTimestamp } from '@/lib/whatsapp';
import { consent, contacts } from '@/routes/whatsapp';
import type { Contact, PageSlice } from '@/types/whatsapp';

const props = defineProps<{
    contact: Contact;
    scopes: string[];
    consents: Record<string, string>;
    events: PageSlice<{
        id: number;
        scope: string;
        state: string;
        source: string;
        actor_user_id: number | null;
        occurred_at: string;
    }>;
}>();

const form = useForm({ scope: 'all', state: '', reference: '' });

function recordConsent() {
    form.post(consent.url(props.contact.id), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <WhatsAppPage
        section="Contacts"
        :title="`Contact #${contact.id}`"
        :description="`${maskedPhone(contact.display_phone_last4)} · ${contact.locale} · ${contact.timezone}`"
    >
        <div class="flex flex-wrap items-center gap-3">
            <Button variant="outline" size="sm" as-child
                ><Link :href="contacts()">Back to contacts</Link></Button
            >
            <StatusBadge :status="contact.recipient_status" />
            <span class="text-sm text-muted-foreground"
                >Latest reply
                {{ utcTimestamp(contact.last_customer_message_at) }}</span
            >
        </div>

        <section
            class="rounded-xl border bg-card p-4 sm:p-5"
            aria-labelledby="consent-heading"
        >
            <h2 id="consent-heading" class="font-semibold">Current consent</h2>
            <dl class="mt-4 grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
                <div v-for="scope in scopes" :key="scope">
                    <dt class="mb-1 text-muted-foreground">
                        {{ statusLabel(scope) }}
                    </dt>
                    <dd>
                        <StatusBadge :status="consents[scope] ?? 'unknown'" />
                    </dd>
                </div>
            </dl>
            <p
                v-if="consents.all === 'opted_out'"
                class="mt-4 text-sm text-muted-foreground"
            >
                Global opt-out blocks sending in every category.
            </p>
        </section>

        <section
            v-if="contact.user_id !== null"
            class="rounded-xl border bg-card p-4 sm:p-5"
            aria-labelledby="record-heading"
        >
            <h2 id="record-heading" class="font-semibold">
                Record a consent decision
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Use the reference from the recipient’s verified consent record.
            </p>
            <form
                class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="recordConsent"
            >
                <label class="grid gap-1.5 self-start text-sm font-medium">
                    Scope
                    <select
                        v-model="form.scope"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option
                            v-for="scope in scopes"
                            :key="scope"
                            :value="scope"
                        >
                            {{ statusLabel(scope) }}
                        </option>
                    </select>
                    <InputError :message="form.errors.scope" />
                </label>
                <label class="grid gap-1.5 self-start text-sm font-medium">
                    Decision
                    <select
                        v-model="form.state"
                        required
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option disabled value="">Select a decision</option>
                        <option value="opted_in">Opted in</option>
                        <option value="opted_out">Opted out</option>
                    </select>
                    <InputError :message="form.errors.state" />
                </label>
                <label class="grid gap-1.5 self-start text-sm font-medium">
                    Evidence reference
                    <Input v-model="form.reference" maxlength="80" required />
                    <InputError :message="form.errors.reference" />
                </label>
                <div class="flex items-end">
                    <Button :disabled="form.processing" type="submit"
                        >Record decision</Button
                    >
                </div>
            </form>
        </section>

        <section class="space-y-3" aria-labelledby="consent-history-heading">
            <h2 id="consent-history-heading" class="font-semibold">
                Consent history
            </h2>
            <OperationsTable
                :columns="[
                    'Scope',
                    'Decision',
                    'Source',
                    'Operator ID',
                    'Recorded',
                ]"
                caption="Consent history"
                :empty="events.data.length === 0"
                empty-label="No consent decisions recorded."
            >
                <tr v-for="event in events.data" :key="event.id">
                    <td>{{ statusLabel(event.scope) }}</td>
                    <td><StatusBadge :status="event.state" /></td>
                    <td>{{ statusLabel(event.source) }}</td>
                    <td>{{ event.actor_user_id ?? '—' }}</td>
                    <td>{{ utcTimestamp(event.occurred_at) }}</td>
                </tr>
            </OperationsTable>
            <PageLinks
                :previous="events.prev_page_url"
                :next="events.next_page_url"
                :page="events.current_page"
            />
        </section>
    </WhatsAppPage>
</template>
