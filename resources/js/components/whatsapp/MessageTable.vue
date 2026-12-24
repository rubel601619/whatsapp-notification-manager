<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import OperationsTable from '@/components/whatsapp/OperationsTable.vue';
import StatusBadge from '@/components/whatsapp/StatusBadge.vue';
import { maskedPhone, statusLabel, utcTimestamp } from '@/lib/whatsapp';
import { message } from '@/routes/whatsapp';
import type { Message } from '@/types/whatsapp';

defineProps<{ items: Message[]; emptyLabel: string }>();
</script>

<template>
    <OperationsTable
        :columns="[
            'Message',
            'Recipient / sender',
            'Template',
            'Direction',
            'Status',
            'Created',
        ]"
        caption="WhatsApp messages"
        :empty="items.length === 0"
        :empty-label="emptyLabel"
    >
        <tr v-for="item in items" :key="item.id">
            <td>
                <Link
                    :href="message(item.id)"
                    :aria-label="`View message ${item.id}`"
                    class="font-mono text-xs font-medium underline-offset-4 hover:underline"
                >
                    {{ item.id.slice(0, 8) }}
                </Link>
                <p
                    v-if="item.event_key"
                    class="mt-0.5 text-xs text-muted-foreground"
                >
                    {{ item.event_key }}
                </p>
            </td>
            <td>{{ maskedPhone(item.counterparty_phone_last4) }}</td>
            <td>
                <span class="block max-w-60 truncate">{{
                    item.template_name_snapshot ?? '—'
                }}</span>
                <span
                    v-if="item.template_language_snapshot"
                    class="text-xs text-muted-foreground"
                >
                    {{ item.template_language_snapshot }}
                </span>
            </td>
            <td>{{ statusLabel(item.direction) }}</td>
            <td><StatusBadge :status="item.status" /></td>
            <td class="text-muted-foreground">
                {{ utcTimestamp(item.created_at) }}
            </td>
        </tr>
    </OperationsTable>
</template>
