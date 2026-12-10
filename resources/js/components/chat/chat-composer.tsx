import {
    EyeOff,
    ImagePlus,
    Loader2,
    Package,
    Send,
    Settings2,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChatOrderContextCard } from './chat-order-context-card';
import { ChatProductContextCard } from './chat-product-context-card';
import type {
    ChatOrderContext,
    ChatProductContext,
    ChatQuickReplyItem,
} from './types';

interface ChatComposerProps {
    role: 'customer' | 'admin';
    quickReplies: ChatQuickReplyItem[];
    pendingShipmentOrders?: ChatOrderContext[];
    initialSelectedOrder?: ChatOrderContext | null;
    initialSelectedProduct?: ChatProductContext | null;
    isSending: boolean;
    errorMessage?: string | null;
    compact?: boolean;
    onOpenQuickReplyManager?: () => void;
    onSend: (payload: {
        body: string;
        attachment: File | null;
        attachedOrderId: number | null;
        attachedProductId: number | null;
        hideSenderName: boolean;
    }) => Promise<boolean> | boolean;
}

const HIDE_NAME_STORAGE_KEY = 'kossuma_admin_chat_hide_name';

export function ChatComposer({
    role,
    quickReplies,
    pendingShipmentOrders = [],
    initialSelectedOrder = null,
    initialSelectedProduct = null,
    isSending,
    errorMessage = null,
    compact = false,
    onOpenQuickReplyManager,
    onSend,
}: ChatComposerProps) {
    const [body, setBody] = useState('');
    const [attachment, setAttachment] = useState<File | null>(null);
    const [attachmentPreview, setAttachmentPreview] = useState<string | null>(
        null,
    );
    const [selectedOrder, setSelectedOrder] = useState<ChatOrderContext | null>(
        initialSelectedOrder,
    );
    const [selectedProduct, setSelectedProduct] =
        useState<ChatProductContext | null>(initialSelectedProduct);
    const [showOrderPicker, setShowOrderPicker] = useState(false);
    const [hideSenderName, setHideSenderName] = useState<boolean>(() => {
        if (role !== 'admin' || typeof window === 'undefined') {
            return false;
        }

        return window.localStorage.getItem(HIDE_NAME_STORAGE_KEY) === '1';
    });

    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (initialSelectedOrder) {
            setSelectedOrder(initialSelectedOrder);
        }
    }, [initialSelectedOrder]);

    useEffect(() => {
        if (initialSelectedProduct) {
            setSelectedProduct(initialSelectedProduct);
        }
    }, [initialSelectedProduct]);

    useEffect(() => {
        if (!attachment) {
            setAttachmentPreview(null);
            return;
        }

        const url = URL.createObjectURL(attachment);
        setAttachmentPreview(url);

        return () => {
            URL.revokeObjectURL(url);
        };
    }, [attachment]);

    const handleToggleHideName = (checked: boolean) => {
        setHideSenderName(checked);

        if (typeof window !== 'undefined') {
            window.localStorage.setItem(
                HIDE_NAME_STORAGE_KEY,
                checked ? '1' : '0',
            );
        }
    };

    const handleSelectQuickReply = (reply: ChatQuickReplyItem) => {
        setBody(reply.body);
        requestAnimationFrame(() => {
            textareaRef.current?.focus();
            const len = reply.body.length;
            textareaRef.current?.setSelectionRange(len, len);
        });
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;

        if (file) {
            setAttachment(file);
        }

        e.target.value = '';
    };

    const canSubmit =
        !isSending &&
        (body.trim() !== '' ||
            attachment !== null ||
            selectedOrder !== null ||
            selectedProduct !== null);

    const handleSubmit = async (e?: React.FormEvent) => {
        e?.preventDefault();

        if (!canSubmit) {
            return;
        }

        const ok = await onSend({
            body: body.trim(),
            attachment,
            attachedOrderId: selectedOrder ? selectedOrder.id : null,
            attachedProductId: selectedProduct ? selectedProduct.id : null,
            hideSenderName: role === 'admin' ? hideSenderName : false,
        });

        if (ok) {
            setBody('');
            setAttachment(null);
            setSelectedOrder(null);
            setSelectedProduct(null);
            setShowOrderPicker(false);
        }
    };

    const handleKeyDown = (e: React.KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            void handleSubmit();
        }
    };

    return (
        <form
            onSubmit={(e) => void handleSubmit(e)}
            className={`flex flex-col gap-2.5 border-t border-gray-100 bg-white ${
                compact ? 'p-3' : 'p-3.5 sm:p-4'
            }`}
        >
            {/* Quick Chat Chips */}
            {(quickReplies.length > 0 ||
                (role === 'admin' && onOpenQuickReplyManager)) && (
                <div className="no-scrollbar flex items-center gap-1.5 overflow-x-auto pb-0.5">
                    {quickReplies.map((reply) => (
                        <button
                            key={reply.id}
                            type="button"
                            data-test={`quick-reply-${reply.id}`}
                            onClick={() => handleSelectQuickReply(reply)}
                            className="shrink-0 cursor-pointer rounded-full border border-[#E2C9EB] bg-[#F9F5FB] px-3 py-1 text-xs font-medium text-[#7D3394]"
                            title={reply.body}
                        >
                            {reply.label}
                        </button>
                    ))}

                    {role === 'admin' && onOpenQuickReplyManager && (
                        <button
                            type="button"
                            onClick={onOpenQuickReplyManager}
                            data-test="manage-quick-replies-btn"
                            className="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full border border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-600"
                        >
                            <Settings2 className="h-3.5 w-3.5" />
                            <span>Kelola</span>
                        </button>
                    )}
                </div>
            )}

            {/* Popover Daftar Pesanan Menunggu Pengiriman (hanya muncul saat ikon diklik) */}
            {role === 'customer' &&
                showOrderPicker &&
                pendingShipmentOrders.length > 0 &&
                !selectedOrder && (
                    <div className="flex max-h-40 flex-col gap-1.5 overflow-y-auto rounded-xl border border-gray-100 bg-[#F8F9FB] p-2">
                        <div className="flex items-center justify-between px-1">
                            <span className="text-[11px] font-semibold text-gray-600">
                                Pilih pesanan menunggu pengiriman
                            </span>
                            <button
                                type="button"
                                onClick={() => setShowOrderPicker(false)}
                                aria-label="Tutup daftar pesanan"
                                className="cursor-pointer text-gray-400"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </div>
                        {pendingShipmentOrders.map((order) => (
                            <button
                                key={order.id}
                                type="button"
                                data-test={`pick-order-context-${order.id}`}
                                onClick={() => {
                                    setSelectedOrder(order);
                                    setShowOrderPicker(false);
                                    textareaRef.current?.focus();
                                }}
                                className="flex cursor-pointer items-center justify-between gap-2 rounded-lg bg-white px-3 py-2 text-left text-xs text-gray-800 shadow-2xs"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-[#7D3394] tabular-nums">
                                        {order.orderNumber}
                                    </p>
                                    <p className="truncate text-gray-600">
                                        {order.firstProductName}
                                    </p>
                                </div>
                                <span className="shrink-0 font-bold text-[#DC2626] tabular-nums">
                                    {'Rp' +
                                        order.totalAmount.toLocaleString(
                                            'id-ID',
                                        )}
                                </span>
                            </button>
                        ))}
                    </div>
                )}

            {selectedOrder && (
                <ChatOrderContextCard
                    order={selectedOrder}
                    variant="composer"
                    onRemove={() => setSelectedOrder(null)}
                />
            )}

            {selectedProduct && (
                <ChatProductContextCard
                    product={selectedProduct}
                    variant="composer"
                    onRemove={() => setSelectedProduct(null)}
                />
            )}

            {/* Preview Lampiran Foto */}
            {attachmentPreview && (
                <div className="relative w-fit">
                    <img
                        src={attachmentPreview}
                        alt="Pratinjau lampiran foto"
                        className="h-20 w-20 rounded-xl border border-gray-200 object-cover"
                    />
                    <button
                        type="button"
                        onClick={() => setAttachment(null)}
                        aria-label="Hapus foto lampiran"
                        className="absolute -top-2 -right-2 inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-gray-900 text-white shadow-xs"
                    >
                        <X className="h-3.5 w-3.5" />
                    </button>
                </div>
            )}

            {/* Toggle Sembunyikan Nama Admin */}
            {role === 'admin' && (
                <label className="inline-flex w-fit cursor-pointer items-center gap-2 text-xs text-gray-600 select-none">
                    <input
                        type="checkbox"
                        checked={hideSenderName}
                        onChange={(e) => handleToggleHideName(e.target.checked)}
                        data-test="admin-hide-name-toggle"
                        className="h-4 w-4 cursor-pointer rounded border-gray-300 text-[#7D3394] focus:ring-[#7D3394]"
                    />
                    <EyeOff className="h-3.5 w-3.5 text-gray-400" />
                    <span>Sembunyikan nama saya dari pelanggan</span>
                </label>
            )}

            {errorMessage && (
                <p className="text-xs text-[#DC2626]">{errorMessage}</p>
            )}

            {/* Input Row */}
            <div className="flex items-end gap-2">
                <input
                    ref={fileInputRef}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={handleFileChange}
                    className="hidden"
                    data-test="chat-photo-input"
                />

                <button
                    type="button"
                    onClick={() => fileInputRef.current?.click()}
                    disabled={isSending}
                    aria-label="Lampirkan foto"
                    title="Kirim foto (JPG, PNG, WEBP maks 5 MB)"
                    className="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-600 disabled:opacity-50"
                >
                    <ImagePlus className="h-4 w-4" />
                </button>

                {role === 'customer' &&
                    pendingShipmentOrders.length > 0 &&
                    !selectedOrder && (
                        <button
                            type="button"
                            onClick={() => setShowOrderPicker((prev) => !prev)}
                            disabled={isSending}
                            aria-label="Lampirkan pesanan menunggu pengiriman"
                            title="Lampirkan pesanan menunggu pengiriman"
                            data-test="toggle-order-context-picker"
                            className={`relative inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border disabled:opacity-50 ${
                                showOrderPicker
                                    ? 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]'
                                    : 'border-gray-200 bg-white text-gray-600'
                            }`}
                        >
                            <Package className="h-4 w-4" />
                            <span className="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-[#7D3394]" />
                        </button>
                    )}

                <textarea
                    ref={textareaRef}
                    rows={1}
                    value={body}
                    onChange={(e) => setBody(e.target.value)}
                    onKeyDown={handleKeyDown}
                    disabled={isSending}
                    placeholder={
                        role === 'customer'
                            ? 'Tulis pesan ke Admin...'
                            : 'Tulis balasan untuk pelanggan...'
                    }
                    data-test="chat-message-input"
                    className="max-h-28 min-h-10 min-w-0 flex-1 resize-none rounded-xl border border-gray-200 bg-[#F8F9FB] px-3 py-2.5 text-sm leading-snug text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:bg-white focus:outline-none"
                />

                <button
                    type="submit"
                    disabled={!canSubmit}
                    aria-label="Kirim pesan"
                    data-test="chat-send-btn"
                    className={`inline-flex h-10 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#7D3394] text-xs font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 ${
                        compact ? 'w-10 px-0' : 'w-10 px-0 sm:w-auto sm:px-4'
                    }`}
                >
                    {isSending ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                        <Send className="h-4 w-4" />
                    )}
                    {!compact && <span className="hidden sm:inline">Kirim</span>}
                </button>
            </div>
        </form>
    );
}
