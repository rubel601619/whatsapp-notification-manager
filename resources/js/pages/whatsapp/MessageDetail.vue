<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import OperationsTable from '@/components/whatsapp/OperationsTable.vue';
import PageLinks from '@/components/whatsapp/PageLinks.vue';
import StatusBadge from '@/components/whatsapp/StatusBadge.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { maskedPhone, statusLabel, utcTimestamp } from '@/lib/whatsapp';
import { cancel, contact, messages } from '@/routes/whatsapp';
import type { Message, PageSlice } from '@/types/whatsapp';

const props = defineProps<{
    message: Message & {
        failure_code: string | null;
        scheduled_for: string | null;
        accepted_at: string | null;
        sent_at: string | null;
        delivered_at: string | null;
        read_at: string | null;
    };
    attempts: {
        attempt_number: number;
        outcome: string;
        http_status: number | null;
        provider_error_code: string | null;
        started_at: string;
        next_retry_at: string | null;
    }[];
    events: PageSlice<{
        id: number;
        status: string;
        provider_timestamp: string | null;
        error_code: string | null;
    }>;
    actions: {
        id: number;
        actor_user_id: number | null;
        action: string;
        created_at: string;
    }[];
}>();

const confirming = ref(false);
const form = useForm({});
const page = usePage();

function cancelMessage() {
    form.post(cancel.url(props.message.id), {
        preserveScroll: true,
        onSuccess: () => (confirming.value = false),
    });
}
</script>

<template>
    <WhatsAppPage
        section="Messages"
        title="Message details"
        :description="message.id"
    >
        <div>
            <Button variant="outline" size="sm" as-child
                ><Link :href="messages()">Back to messages</Link></Button
            >
        </div>
        <section
            class="rounded-xl border bg-card p-4 sm:p-5"
            aria-labelledby="delivery-heading"
        >
            <div class="flex flex-wrap items-center gap-3">
                <h2 id="delivery-heading" class="font-semibold">
                    {{ statusLabel(message.direction) }} message
                </h2>
                <StatusBadge :status="message.status" />
            </div>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-muted-foreground">Recipient / sender</dt>
                    <dd>
                        <Link
                            v-if="message.contact_id"
                            :href="contact(message.contact_id)"
                            class="underline underline-offset-4"
                        >
                            {{ maskedPhone(message.counterparty_phone_last4) }}
                        </Link>
                        <span v-else>{{
                            maskedPhone(message.counterparty_phone_last4)
                        }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Template</dt>
                    <dd class="break-all">
                        {{ message.template_name_snapshot ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Event</dt>
                    <dd>{{ message.event_key ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Failure code</dt>
                    <dd>{{ message.failure_code ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Created</dt>
                    <dd>{{ utcTimestamp(message.created_at) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Accepted by Meta</dt>
                    <dd>{{ utcTimestamp(message.accepted_at) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Delivered</dt>
                    <dd>{{ utcTimestamp(message.delivered_at) }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Read</dt>
                    <dd>{{ utcTimestamp(message.read_at) }}</dd>
                </div>
            </dl>

            <p
                v-if="message.status === 'outcome_unknown'"
                class="mt-4 text-sm text-muted-foreground"
            >
                Confirm the outcome with Meta or the recipient before initiating
                another send.
            </p>
            <div
                v-if="
                    message.direction === 'outbound' &&
                    message.status === 'queued'
                "
                class="mt-4"
            >
                <Button
                    v-if="!confirming"
                    variant="outline"
                    @click="confirming = true"
                    >Cancel queued send</Button
                >
                <form
                    v-else
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="cancelMessage"
                >
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="form.processing"
                        >Confirm cancellation</Button
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        :disabled="form.processing"
                        @click="confirming = false"
                        >Keep queued</Button
                    >
                </form>
            </div>
            <InputError :message="page.props.errors.cancel" />
        </section>

        <section class="space-y-3" aria-labelledby="events-heading">
            <h2 id="events-heading" class="font-semibold">Delivery events</h2>
            <OperationsTable
                :columns="['Status', 'Provider time', 'Error code']"
                caption="Delivery events"
                :empty="events.data.length === 0"
                empty-label="No delivery events recorded."
            >
                <tr v-for="event in events.data" :key="event.id">
                    <td><StatusBadge :status="event.status" /></td>
                    <td>{{ utcTimestamp(event.provider_timestamp) }}</td>
                    <td>{{ event.error_code ?? '—' }}</td>
                </tr>
            </OperationsTable>
            <PageLinks
                :previous="events.prev_page_url"
                :next="events.next_page_url"
                :page="events.current_page"
            />
        </section>

        <section class="space-y-3" aria-labelledby="attempts-heading">
            <h2 id="attempts-heading" class="font-semibold">Send attempts</h2>
            <OperationsTable
                :columns="[
                    'Attempt',
                    'Outcome',
                    'HTTP status',
                    'Error code',
                    'Started',
                    'Next retry',
                ]"
                caption="Send attempts"
                :empty="attempts.length === 0"
                empty-label="No send attempts recorded."
            >
                <tr v-for="attempt in attempts" :key="attempt.attempt_number">
                    <td>{{ attempt.attempt_number }}</td>
                    <td>{{ statusLabel(attempt.outcome) }}</td>
                    <td>{{ attempt.http_status ?? '—' }}</td>
                    <td>{{ attempt.provider_error_code ?? '—' }}</td>
                    <td>{{ utcTimestamp(attempt.started_at) }}</td>
                    <td>{{ utcTimestamp(attempt.next_retry_at) }}</td>
                </tr>
            </OperationsTable>
        </section>
        <section
            v-if="actions.length"
            class="space-y-3"
            aria-labelledby="actions-heading"
        >
            <h2 id="actions-heading" class="font-semibold">Operator actions</h2>
            <OperationsTable
                :columns="['Action', 'Operator ID', 'Recorded']"
                caption="Operator actions"
                :empty="false"
                empty-label=""
            >
                <tr v-for="action in actions" :key="action.id">
                    <td>{{ statusLabel(action.action) }}</td>
                    <td>{{ action.actor_user_id ?? '—' }}</td>
                    <td>{{ utcTimestamp(action.created_at) }}</td>
                </tr>
            </OperationsTable>
        </section>
    </WhatsAppPage>
</template>
