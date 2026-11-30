export interface ChatOrderContext {
    id: number;
    orderNumber: string;
    status: string;
    statusLabel: string;
    paymentStatus: string;
    totalAmount: number;
    itemCount: number;
    totalUnits: number;
    firstProductName: string;
    firstProductImageUrl: string | null;
    createdAtLabel: string;
}

export interface ChatMessage {
    id: number;
    senderRole: 'customer' | 'admin';
    senderDisplayName: string;
    isSenderNameHidden: boolean;
    body: string | null;
    attachmentUrl: string | null;
    attachedOrder: ChatOrderContext | null;
    createdAtLabel: string;
    isRead: boolean;
}

export interface ChatQuickReplyItem {
    id: number;
    audience: 'customer' | 'admin';
    label: string;
    body: string;
    sortOrder: number;
    isActive: boolean;
}

export interface CustomerChatPayload {
    conversation: {
        id: number;
        unreadCount: number;
        lastMessageAtLabel: string;
    };
    messages: ChatMessage[];
    pendingShipmentOrders: ChatOrderContext[];
    selectedOrderContext: ChatOrderContext | null;
    quickReplies: ChatQuickReplyItem[];
}

export interface AdminChatConversationItem {
    id: number;
    customer: {
        id: string;
        name: string;
        email: string;
        phone: string;
        avatarUrl: string | null;
    };
    lastMessagePreview: string;
    lastMessageAtLabel: string;
    unreadCount: number;
}

export interface AdminActiveConversation extends AdminChatConversationItem {
    pendingShipmentOrders: ChatOrderContext[];
}

export interface AdminChatPageProps {
    filters: {
        search: string;
        conversation: number | null;
    };
    stats: {
        totalConversations: number;
        unreadTotal: number;
    };
    conversations: AdminChatConversationItem[];
    activeConversation: AdminActiveConversation | null;
    messages: ChatMessage[];
    quickReplies: ChatQuickReplyItem[];
    allQuickReplies: ChatQuickReplyItem[];
}
