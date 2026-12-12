import { EyeOff, MessageCircle } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ImageLightbox, type LightboxImageItem } from '@/components/media';
import { ChatOrderContextCard } from './chat-order-context-card';
import { ChatProductContextCard } from './chat-product-context-card';
import type { ChatMessage } from './types';

interface ChatMessageListProps {
    messages: ChatMessage[];
    viewerRole: 'customer' | 'admin';
    emptyTitle?: string;
    emptyDescription?: string;
    compact?: boolean;
}

export function ChatMessageList({
    messages,
    viewerRole,
    emptyTitle = 'Belum ada percakapan',
    emptyDescription = 'Kirim pesan, lampirkan foto, atau pilih pertanyaan cepat di bawah untuk mulai mengobrol.',
    compact = false,
}: ChatMessageListProps) {
    const bottomRef = useRef<HTMLDivElement>(null);
    const [lightboxOpen, setLightboxOpen] = useState(false);
    const [lightboxIndex, setLightboxIndex] = useState(0);

    const galleryImages = useMemo<LightboxImageItem[]>(
        () =>
            messages
                .filter((msg) => Boolean(msg.attachmentUrl))
                .map((msg) => ({
                    id: String(msg.id),
                    url: msg.attachmentUrl as string,
                    thumbnailUrl: msg.attachmentUrl as string,
                    alt: msg.body || 'Lampiran foto chat',
                    label: `${msg.senderDisplayName} • ${msg.createdAtLabel}`,
                })),
        [messages],
    );

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length]);

    const handleOpenImage = (messageId: number) => {
        const idx = galleryImages.findIndex(
            (img) => img.id === String(messageId),
        );

        if (idx >= 0) {
            setLightboxIndex(idx);
            setLightboxOpen(true);
        }
    };

    if (messages.length === 0) {
        return (
            <div className="flex flex-1 flex-col items-center justify-center gap-2.5 p-6 text-center">
                <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#F0E6F5] text-[#7D3394]">
                    <MessageCircle className="h-5 w-5" />
                </div>
                <p className="text-sm font-bold text-gray-900">{emptyTitle}</p>
                <p className="max-w-xs text-xs leading-relaxed text-gray-500">
                    {emptyDescription}
                </p>
            </div>
        );
    }

    return (
        <>
            <div
                className={`flex flex-1 flex-col gap-3 overflow-y-auto bg-[#F8F9FB] ${
                    compact ? 'p-3.5' : 'p-4 sm:p-5'
                }`}
            >
                {messages.map((message) => {
                    const isMine = message.senderRole === viewerRole;
                    const isFromAdmin = message.senderRole === 'admin';

                    return (
                        <div
                            key={message.id}
                            data-test={`chat-message-${message.id}`}
                            className={`flex flex-col gap-1 ${
                                isMine ? 'items-end' : 'items-start'
                            }`}
                        >
                            <div
                                className={`flex max-w-[85%] flex-col gap-2 rounded-2xl px-3.5 py-2.5 sm:max-w-[75%] ${
                                    isMine
                                        ? 'rounded-br-sm bg-[#7D3394] text-white'
                                        : 'rounded-bl-sm border border-gray-100 bg-white text-gray-900 shadow-2xs'
                                }`}
                            >
                                {message.attachedOrder && (
                                    <ChatOrderContextCard
                                        order={message.attachedOrder}
                                        variant={
                                            isMine
                                                ? 'bubble-dark'
                                                : 'bubble-light'
                                        }
                                        showAdminLink={viewerRole === 'admin'}
                                    />
                                )}

                                {message.attachedProduct && (
                                    <ChatProductContextCard
                                        product={message.attachedProduct}
                                        variant={
                                            isMine
                                                ? 'bubble-dark'
                                                : 'bubble-light'
                                        }
                                        showAdminLink={viewerRole === 'admin'}
                                    />
                                )}

                                {message.attachmentUrl && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            handleOpenImage(message.id)
                                        }
                                        className="block cursor-pointer overflow-hidden rounded-xl bg-gray-100 text-left"
                                    >
                                        <img
                                            src={message.attachmentUrl}
                                            alt={
                                                message.body ||
                                                'Lampiran foto chat'
                                            }
                                            loading="lazy"
                                            className="max-h-56 w-full max-w-xs object-cover"
                                        />
                                    </button>
                                )}

                                {message.body && (
                                    <p className="text-xs leading-relaxed whitespace-pre-wrap break-words sm:text-sm">
                                        {message.body}
                                    </p>
                                )}
                            </div>

                            <div
                                className={`flex flex-wrap items-center gap-1.5 px-1 text-[11px] font-normal text-gray-500 ${
                                    isMine ? 'justify-end' : 'justify-start'
                                }`}
                            >
                                {isFromAdmin && (
                                    <>
                                        <span data-test={`chat-admin-name-${message.id}`}>
                                            {viewerRole === 'customer'
                                                ? message.isSenderNameHidden
                                                    ? 'Admin Kossuma Bogor'
                                                    : `Admin: ${message.senderDisplayName}`
                                                : message.senderDisplayName}
                                        </span>
                                        {viewerRole === 'admin' &&
                                            message.isSenderNameHidden && (
                                                <span className="inline-flex items-center gap-1 text-gray-400">
                                                    <EyeOff className="h-3 w-3" />
                                                    <span>
                                                        (Nama disembunyikan)
                                                    </span>
                                                </span>
                                            )}
                                        <span className="text-gray-300">•</span>
                                    </>
                                )}
                                <span>{message.createdAtLabel}</span>
                            </div>
                        </div>
                    );
                })}
                <div ref={bottomRef} />
            </div>

            {galleryImages.length > 0 && (
                <ImageLightbox
                    images={galleryImages}
                    open={lightboxOpen}
                    initialIndex={lightboxIndex}
                    onOpenChange={setLightboxOpen}
                />
            )}
        </>
    );
}
