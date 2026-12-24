export type Message = {
    id: string;
    direction: string;
    status: string;
    event_key: string | null;
    contact_id: number | null;
    counterparty_phone_last4: string | null;
    template_name_snapshot: string | null;
    template_language_snapshot: string | null;
    created_at: string;
};

export type Contact = {
    id: number;
    user_id: number | null;
    display_phone_last4: string | null;
    locale: string;
    timezone: string;
    recipient_status: string;
    last_customer_message_at: string | null;
};

export type PageSlice<T> = {
    data: T[];
    current_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
