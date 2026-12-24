<script setup lang="ts">
import Badge from '@/components/ui/badge/Badge.vue';
import { statusLabel } from '@/lib/whatsapp';

defineProps<{ status: string }>();

const attention = [
    'failed',
    'outcome_unknown',
    'rejected',
    'opted_out',
    'blocked',
];
const confirmed = [
    'active',
    'approved',
    'delivered',
    'read',
    'opted_in',
    'received',
];
</script>

<template>
    <Badge
        variant="outline"
        :class="{
            'border-rose-300/60 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/70 dark:text-rose-200':
                attention.includes(status),
            'border-emerald-300/60 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200':
                confirmed.includes(status),
        }"
    >
        {{ statusLabel(status) }}
    </Badge>
</template>
