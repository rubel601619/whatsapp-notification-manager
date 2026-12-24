<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Input from '@/components/ui/input/Input.vue';
import MessageTable from '@/components/whatsapp/MessageTable.vue';
import PageLinks from '@/components/whatsapp/PageLinks.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { statusLabel } from '@/lib/whatsapp';
import { messages as messagesRoute } from '@/routes/whatsapp';
import type { Message, PageSlice } from '@/types/whatsapp';

const props = defineProps<{
    messages: PageSlice<Message>;
    filters: Partial<
        Record<
            | 'direction'
            | 'status'
            | 'event'
            | 'template'
            | 'locale'
            | 'from'
            | 'to',
            string | null
        >
    >;
    statuses: string[];
}>();

const form = useForm({
    direction: props.filters.direction ?? '',
    status: props.filters.status ?? '',
    event: props.filters.event ?? '',
    template: props.filters.template ?? '',
    locale: props.filters.locale ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const fields = [
    { key: 'event', label: 'Event key', type: 'text' },
    { key: 'template', label: 'Template name', type: 'text' },
    { key: 'locale', label: 'Template locale', type: 'text' },
    { key: 'from', label: 'From (UTC)', type: 'date' },
    { key: 'to', label: 'Through (UTC)', type: 'date' },
] as const;
</script>

<template>
    <WhatsAppPage
        section="Messages"
        title="Messages"
        description="Review outbound delivery and inbound activity."
    >
        <form
            class="grid grid-cols-1 gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4"
            @submit.prevent="
                form.get(messagesRoute.url(), { preserveState: true })
            "
        >
            <label class="grid gap-1.5 text-sm font-medium">
                Direction
                <select
                    v-model="form.direction"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">All directions</option>
                    <option value="outbound">Outbound</option>
                    <option value="inbound">Inbound</option>
                </select>
                <InputError :message="form.errors.direction" />
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Status
                <select
                    v-model="form.status"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">All statuses</option>
                    <option
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ statusLabel(status) }}
                    </option>
                </select>
                <InputError :message="form.errors.status" />
            </label>
            <label
                v-for="field in fields"
                :key="field.key"
                class="grid gap-1.5 self-start text-sm font-medium"
            >
                {{ field.label }}
                <Input v-model="form[field.key]" :type="field.type" />
                <InputError :message="form.errors[field.key]" />
            </label>
            <div class="flex items-end gap-2">
                <Button type="submit" :disabled="form.processing"
                    >Apply filters</Button
                >
                <Button variant="ghost" as-child
                    ><Link :href="messagesRoute()">Clear</Link></Button
                >
            </div>
        </form>

        <MessageTable
            :items="messages.data"
            empty-label="No messages match these filters."
        />
        <PageLinks
            :page="messages.current_page"
            :previous="messages.prev_page_url"
            :next="messages.next_page_url"
        />
    </WhatsAppPage>
</template>
