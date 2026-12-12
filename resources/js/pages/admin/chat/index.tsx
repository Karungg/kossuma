import { Head, Link, router, usePoll } from '@inertiajs/react';
import {
    ExternalLink,
    MessageCircle,
    Package,
    Settings2,
    User,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChatComposer } from '@/components/chat/chat-composer';
import { ChatMessageList } from '@/components/chat/chat-message-list';
import type { AdminChatPageProps } from '@/components/chat/types';
import { dashboard } from '@/routes/admin';
import { index as adminChatIndex } from '@/routes/admin/chat';
import { store as storeAdminMessage } from '@/routes/admin/chat/messages';
import { show as showAdminOrder } from '@/routes/admin/orders';
import { AdminChatInboxList } from './components/admin-chat-inbox-list';
import { QuickReplyManagerDialog } from './components/quick-reply-manager-dialog';

export default function AdminChatPage({
    filters,
    stats,
    conversations,
    activeConversation,
    messages,
    quickReplies,
    allQuickReplies,
}: AdminChatPageProps) {
    const [searchQuery, setSearchQuery] = useState(filters.search ?? '');
    const [isSending, setIsSending] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [quickReplyDialogOpen, setQuickReplyDialogOpen] = useState(false);
    const searchTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    usePoll(4000, {
        only: [
            'conversations',
            'activeConversation',
            'messages',
            'stats',
            'chat',
        ],
    });

    useEffect(() => {
        return () => {
            if (searchTimeoutRef.current) {
                clearTimeout(searchTimeoutRef.current);
            }
        };
    }, []);

    const handleSearchChange = (value: string) => {
        setSearchQuery(value);

        if (searchTimeoutRef.current) {
            clearTimeout(searchTimeoutRef.current);
        }

        searchTimeoutRef.current = setTimeout(() => {
            const query: Record<string, string | number> = {};

            if (value.trim() !== '') {
                query.search = value.trim();
            }

            if (activeConversation) {
                query.conversation = activeConversation.id;
            }

            router.get(
                adminChatIndex.url({ query }),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 300);
    };

    const handleSelectConversation = (conversationId: number) => {
        const query: Record<string, string | number> = {
            conversation: conversationId,
        };

        if (searchQuery.trim() !== '') {
            query.search = searchQuery.trim();
        }

        router.get(
            adminChatIndex.url({ query }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const handleSend = (payload: {
        body: string;
        attachment: File | null;
        attachedOrderId: number | null;
        attachedProductId: number | null;
        hideSenderName: boolean;
    }): Promise<boolean> => {
        if (!activeConversation) {
            return Promise.resolve(false);
        }

        setIsSending(true);
        setErrorMessage(null);

        return new Promise((resolve) => {
            router.post(
                storeAdminMessage.url(activeConversation.id),
                {
                    body: payload.body,
                    attachment: payload.attachment,
                    hide_sender_name: payload.hideSenderName ? 1 : 0,
                },
                {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => {
                        setIsSending(false);
                        resolve(true);
                    },
                    onError: (errors) => {
                        const firstError = Object.values(errors)[0];
                        setErrorMessage(
                            typeof firstError === 'string'
                                ? firstError
                                : 'Gagal mengirim balasan.',
                        );
                        setIsSending(false);
                        resolve(false);
                    },
                    onFinish: () => {
                        setIsSending(false);
                    },
                },
            );
        });
    };

    return (
        <>
            <Head title="Chat Pelanggan" />

            <div className="flex flex-col gap-5 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                            Chat Pelanggan
                        </h1>
                        <p className="text-xs text-gray-500 sm:text-sm">
                            {stats.totalConversations} percakapan aktif •{' '}
                            {stats.unreadTotal} pesan belum dibaca
                        </p>
                    </div>

                    <button
                        type="button"
                        onClick={() => setQuickReplyDialogOpen(true)}
                        data-test="open-quick-reply-manager-btn"
                        className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#E2C9EB] bg-[#F0E6F5] px-4 py-2.5 text-xs font-bold text-[#7D3394]"
                    >
                        <Settings2 className="h-4 w-4" />
                        <span>Kelola Quick Chat</span>
                    </button>
                </div>

                <section className="grid min-h-[600px] grid-cols-1 overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-xs lg:h-[calc(100vh-210px)] lg:grid-cols-12">
                    <div className="lg:col-span-4 lg:h-full lg:overflow-hidden">
                        <AdminChatInboxList
                            conversations={conversations}
                            activeConversationId={
                                activeConversation?.id ?? null
                            }
                            searchQuery={searchQuery}
                            onSearchChange={handleSearchChange}
                            onSelectConversation={handleSelectConversation}
                        />
                    </div>

                    <div className="flex h-[560px] flex-col overflow-hidden lg:col-span-8 lg:h-full">
                        {activeConversation ? (
                            <>
                                {/* Active Customer Header */}
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 bg-white px-5 py-3.5">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <div className="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#F0E6F5] text-[#7D3394]">
                                            {activeConversation.customer
                                                .avatarUrl ? (
                                                <img
                                                    src={
                                                        activeConversation
                                                            .customer.avatarUrl
                                                    }
                                                    alt={
                                                        activeConversation
                                                            .customer.name
                                                    }
                                                    className="h-full w-full object-cover"
                                                />
                                            ) : (
                                                <User className="h-5 w-5" />
                                            )}
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-bold text-gray-900">
                                                {
                                                    activeConversation.customer
                                                        .name
                                                }
                                            </p>
                                            <p className="truncate text-xs text-gray-500">
                                                {
                                                    activeConversation.customer
                                                        .email
                                                }
                                                {activeConversation.customer
                                                    .phone
                                                    ? ` • ${activeConversation.customer.phone}`
                                                    : ''}
                                            </p>
                                        </div>
                                    </div>

                                    {activeConversation.pendingShipmentOrders
                                        .length > 0 && (
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {activeConversation.pendingShipmentOrders
                                                .slice(0, 2)
                                                .map((order) => (
                                                    <Link
                                                        key={order.id}
                                                        href={showAdminOrder(
                                                            order.id,
                                                        )}
                                                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-[#E2C9EB] bg-[#F0E6F5] px-2.5 py-1 text-xs font-semibold text-[#7D3394]"
                                                    >
                                                        <Package className="h-3.5 w-3.5" />
                                                        <span className="tabular-nums">
                                                            {order.orderNumber}
                                                        </span>
                                                        <ExternalLink className="h-3 w-3" />
                                                    </Link>
                                                ))}
                                        </div>
                                    )}
                                </div>

                                <ChatMessageList
                                    messages={messages}
                                    viewerRole="admin"
                                    emptyTitle="Belum ada pesan di percakapan ini"
                                    emptyDescription="Kirim balasan atau gunakan template quick chat di bawah."
                                />

                                <ChatComposer
                                    role="admin"
                                    quickReplies={quickReplies}
                                    isSending={isSending}
                                    errorMessage={errorMessage}
                                    onOpenQuickReplyManager={() =>
                                        setQuickReplyDialogOpen(true)
                                    }
                                    onSend={handleSend}
                                />
                            </>
                        ) : (
                            <div className="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
                                <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F0E6F5] text-[#7D3394]">
                                    <MessageCircle className="h-6 w-6" />
                                </div>
                                <h2 className="text-base font-bold text-gray-900">
                                    Pilih percakapan pelanggan
                                </h2>
                                <p className="max-w-sm text-xs leading-relaxed text-gray-500">
                                    Klik salah satu pelanggan di sisi kiri untuk
                                    membaca pesan, melihat konteks pesanan yang
                                    sedang menunggu pengiriman, dan membalas
                                    secara langsung.
                                </p>
                            </div>
                        )}
                    </div>
                </section>
            </div>

            <QuickReplyManagerDialog
                open={quickReplyDialogOpen}
                onOpenChange={setQuickReplyDialogOpen}
                quickReplies={allQuickReplies}
            />
        </>
    );
}

AdminChatPage.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Chat Pelanggan',
            href: adminChatIndex(),
        },
    ],
};
