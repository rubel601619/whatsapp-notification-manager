<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import OperationsTable from '@/components/whatsapp/OperationsTable.vue';
import PageLinks from '@/components/whatsapp/PageLinks.vue';
import StatusBadge from '@/components/whatsapp/StatusBadge.vue';
import WhatsAppPage from '@/components/whatsapp/WhatsAppPage.vue';
import { maskedPhone, utcTimestamp } from '@/lib/whatsapp';
import { contact as contactRoute } from '@/routes/whatsapp';
import type { Contact, PageSlice } from '@/types/whatsapp';

defineProps<{ contacts: PageSlice<Contact> }>();
</script>

<template>
    <WhatsAppPage
        section="Contacts"
        title="Contacts"
        description="Review registered recipients and their consent history."
    >
        <OperationsTable
            :columns="[
                'Contact',
                'Phone',
                'Application user',
                'Locale',
                'Recipient status',
                'Latest reply',
            ]"
            caption="WhatsApp contacts"
            :empty="contacts.data.length === 0"
            empty-label="No WhatsApp contacts have been registered."
        >
            <tr v-for="contact in contacts.data" :key="contact.id">
                <td>
                    <Link
                        :href="contactRoute(contact.id)"
                        class="font-medium underline-offset-4 hover:underline"
                    >
                        Contact #{{ contact.id }}
                    </Link>
                </td>
                <td>{{ maskedPhone(contact.display_phone_last4) }}</td>
                <td>{{ contact.user_id ?? 'Detached' }}</td>
                <td>{{ contact.locale }}</td>
                <td><StatusBadge :status="contact.recipient_status" /></td>
                <td>{{ utcTimestamp(contact.last_customer_message_at) }}</td>
            </tr>
        </OperationsTable>
        <PageLinks
            :page="contacts.current_page"
            :previous="contacts.prev_page_url"
            :next="contacts.next_page_url"
        />
    </WhatsAppPage>
</template>
