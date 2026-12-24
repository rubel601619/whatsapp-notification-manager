<script setup lang="ts">
import OperationsTable from '@/components/whatsapp/OperationsTable.vue';
import PageLinks from '@/components/whatsapp/PageLinks.vue';
import StatusBadge from '@/components/whatsapp/StatusBadge.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { statusLabel, utcTimestamp } from '@/lib/whatsapp';
import type { PageSlice } from '@/types/whatsapp';

defineProps<{
    templates: PageSlice<{
        id: number;
        name: string;
        language: string;
        category: string;
        status: string;
        last_synced_at: string | null;
    }>;
}>();
</script>

<template>
    <WhatsAppPage
        section="Templates"
        title="Templates"
        description="Review the latest template statuses synced from the configured Meta account."
    >
        <OperationsTable
            :columns="[
                'Template',
                'Language',
                'Category',
                'Meta status',
                'Last synchronized',
            ]"
            caption="WhatsApp templates"
            :empty="templates.data.length === 0"
            empty-label="No templates have been synchronized for this account."
        >
            <tr v-for="template in templates.data" :key="template.id">
                <td class="font-medium">{{ template.name }}</td>
                <td>{{ template.language }}</td>
                <td>{{ statusLabel(template.category) }}</td>
                <td><StatusBadge :status="template.status" /></td>
                <td>{{ utcTimestamp(template.last_synced_at) }}</td>
            </tr>
        </OperationsTable>
        <PageLinks
            :page="templates.current_page"
            :previous="templates.prev_page_url"
            :next="templates.next_page_url"
        />
    </WhatsAppPage>
</template>
