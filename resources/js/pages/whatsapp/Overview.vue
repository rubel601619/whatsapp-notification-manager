<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CheckCheck, CircleAlert, Clock3, Radio } from '@lucide/vue';
import { computed } from 'vue';
import Badge from '@/components/ui/badge/Badge.vue';
import Button from '@/components/ui/button/Button.vue';
import MessageTable from '@/components/whatsapp/MessageTable.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { utcTimestamp } from '@/lib/whatsapp';
import { messages } from '@/routes/whatsapp';
import type { Message } from '@/types/whatsapp';

const props = defineProps<{
    sendingEnabled: boolean;
    senderConfigured: boolean;
    webhookConfigured: boolean;
    lastWebhookAt: string | null;
    lastProcessedWebhookAt: string | null;
    pendingWebhooks: number;
    failedWebhooks: number;
    dueMessages: number;
    deliveryCount: number;
    failureCount: number;
    recentMessages: Message[];
}>();

const metrics = computed(() => [
    {
        label: 'Delivered in 24h',
        value: props.deliveryCount,
        icon: CheckCheck,
        tone: 'text-emerald-600 dark:text-emerald-400',
    },
    {
        label: 'Send issues in 24h',
        value: props.failureCount,
        icon: CircleAlert,
        tone: 'text-rose-600 dark:text-rose-400',
    },
    {
        label: 'Outbound due',
        value: props.dueMessages,
        icon: Clock3,
        tone: 'text-amber-600 dark:text-amber-400',
    },
    {
        label: 'Pending webhooks',
        value: props.pendingWebhooks,
        icon: Radio,
        tone: 'text-sky-600 dark:text-sky-400',
    },
]);
</script>

<template>
    <WhatsAppPage
        section="Overview"
        title="WhatsApp operations"
        description="Monitor message delivery, incoming webhooks, and sender configuration."
    >
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div
                v-for="metric in metrics"
                :key="metric.label"
                class="rounded-xl border bg-card p-4"
            >
                <component
                    :is="metric.icon"
                    :class="metric.tone"
                    class="mb-3 size-5"
                    aria-hidden="true"
                />
                <p class="text-2xl font-semibold tabular-nums">
                    {{ metric.value }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ metric.label }}
                </p>
            </div>
        </div>

        <section
            class="rounded-xl border bg-card p-4 sm:p-5"
            aria-labelledby="integration-heading"
        >
            <h2 id="integration-heading" class="text-base font-semibold">
                Integration health
            </h2>
            <dl class="mt-4 grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="mb-1 text-muted-foreground">Outbound sending</dt>
                    <dd>
                        <Badge variant="outline">{{
                            sendingEnabled ? 'Enabled' : 'Disabled'
                        }}</Badge>
                    </dd>
                </div>
                <div>
                    <dt class="mb-1 text-muted-foreground">
                        Sender configuration
                    </dt>
                    <dd>{{ senderConfigured ? 'Present' : 'Incomplete' }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-muted-foreground">
                        Webhook configuration
                    </dt>
                    <dd>{{ webhookConfigured ? 'Present' : 'Incomplete' }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-muted-foreground">
                        Last webhook received
                    </dt>
                    <dd>{{ utcTimestamp(lastWebhookAt) }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-muted-foreground">
                        Last webhook processed
                    </dt>
                    <dd>{{ utcTimestamp(lastProcessedWebhookAt) }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-muted-foreground">Failed webhooks</dt>
                    <dd>{{ failedWebhooks }}</dd>
                </div>
            </dl>
        </section>

        <section class="space-y-3" aria-labelledby="recent-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="recent-heading" class="text-base font-semibold">
                    Recent messages
                </h2>
                <Button variant="outline" size="sm" as-child
                    ><Link :href="messages()">View all messages</Link></Button
                >
            </div>
            <MessageTable
                :items="recentMessages"
                empty-label="No messages have been recorded yet."
            />
        </section>
    </WhatsAppPage>
</template>
