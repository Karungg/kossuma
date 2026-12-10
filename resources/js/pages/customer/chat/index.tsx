import { Head, Link, router, usePoll } from '@inertiajs/react';
import { ArrowLeft, MessageCircle, ShoppingBag } from 'lucide-react';
import { useState } from 'react';
import { ChatComposer } from '@/components/chat/chat-composer';
import { ChatMessageList } from '@/components/chat/chat-message-list';
import type { CustomerChatPayload } from '@/components/chat/types';
import { HomeLayout } from '@/layouts/home-layout';
import { home } from '@/routes';
import { store as storeCustomerMessage } from '@/routes/customer/chat/messages';
import { index as customerOrdersIndex } from '@/routes/customer/orders';

export default function CustomerChatPage({
    messages,
    pendingShipmentOrders,
    selectedOrderContext,
    selectedProductContext,
    quickReplies,
}: CustomerChatPayload) {
    const [isSending, setIsSending] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    usePoll(4000, {
        only: ['conversation', 'messages', 'pendingShipmentOrders', 'chat'],
    });

    const handleSend = (payload: {
        body: string;
        attachment: File | null;
        attachedOrderId: number | null;
        attachedProductId: number | null;
        hideSenderName: boolean;
    }): Promise<boolean> => {
        setIsSending(true);
        setErrorMessage(null);

        return new Promise((resolve) => {
            router.post(
                storeCustomerMessage.url(),
                {
                    body: payload.body,
                    attachment: payload.attachment,
                    attached_order_id: payload.attachedOrderId,
                    attached_product_id: payload.attachedProductId,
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
                                : 'Gagal mengirim pesan. Periksa input Anda.',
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
        <HomeLayout>
            <Head title="Chat Admin — Kossuma Bogor" />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6 lg:px-8">
                {/* Sub-header Bar */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-100 bg-white px-4 py-3.5 shadow-2xs">
                    <div className="flex items-center gap-3">
                        <Link
                            href={home()}
                            className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            <span>Kembali ke Beranda</span>
                        </Link>
                        <div className="h-4 w-px bg-gray-200" />
                        <h1 className="text-base font-extrabold tracking-tight text-gray-900 sm:text-lg">
                            Chat Admin Kossuma Bogor
                        </h1>
                    </div>

                    <Link
                        href={customerOrdersIndex()}
                        className="inline-flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-[#7D3394]"
                    >
                        <ShoppingBag className="h-3.5 w-3.5" />
                        <span>Pesanan Saya</span>
                    </Link>
                </div>

                {/* Chat Room Card */}
                <section className="flex h-[calc(100vh-230px)] min-h-[500px] flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-xs">
                    <div className="flex items-center justify-between gap-3 border-b border-gray-100 bg-white px-5 py-3.5">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#F0E6F5] text-[#7D3394]">
                                <MessageCircle className="h-5 w-5" />
                            </div>
                            <div>
                                <p className="text-sm font-bold text-gray-900">
                                    Layanan Pelanggan Kossuma Bogor
                                </p>
                                <p className="text-xs text-gray-500">
                                    Jam layanan: Senin–Sabtu, 08.00–17.00 WIB
                                </p>
                            </div>
                        </div>
                    </div>

                    <ChatMessageList
                        messages={messages}
                        viewerRole="customer"
                        emptyTitle="Halo! Ada yang bisa kami bantu?"
                        emptyDescription="Tanyakan ketersediaan produk, saran penyajian frozen food, atau lampirkan pesanan Anda yang sedang menunggu pengiriman."
                    />

                    <ChatComposer
                        role="customer"
                        quickReplies={quickReplies}
                        pendingShipmentOrders={pendingShipmentOrders}
                        initialSelectedOrder={selectedOrderContext}
                        initialSelectedProduct={selectedProductContext}
                        isSending={isSending}
                        errorMessage={errorMessage}
                        onSend={handleSend}
                    />
                </section>
            </div>
        </HomeLayout>
    );
}
