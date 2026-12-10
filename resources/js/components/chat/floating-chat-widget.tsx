import { Link, usePage } from '@inertiajs/react';
import {
    Loader2,
    LogIn,
    Maximize2,
    MessageCircle,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { login } from '@/routes';
import {
    index as customerChatIndex,
    widget as customerChatWidget,
} from '@/routes/customer/chat';
import { store as storeCustomerMessage } from '@/routes/customer/chat/messages';
import { ChatComposer } from './chat-composer';
import { ChatMessageList } from './chat-message-list';
import type { CustomerChatPayload } from './types';

function readXsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export function FloatingChatWidget() {
    const page = usePage();
    const { auth, chat, product } = page.props as unknown as {
        auth?: {
            user?: { id: string; name: string } | null;
            roles?: string[];
        };
        chat?: {
            unread_count?: number;
        };
        product?: {
            id?: string | number;
        };
    };

    const isLoggedIn = Boolean(auth?.user);
    const isAdmin = auth?.roles?.includes('Admin') ?? false;
    const isOnChatPage =
        page.url.startsWith('/chat') || page.url.startsWith('/admin');
    const parsedProductId =
        page.url.startsWith('/products/') && product?.id !== undefined
            ? Number(product.id)
            : NaN;
    const currentProductId =
        Number.isInteger(parsedProductId) && parsedProductId > 0
            ? parsedProductId
            : null;
    const attachedContextForProductIdRef = useRef<number | null>(null);
    const hasLoadedRef = useRef(false);

    const [isOpen, setIsOpen] = useState(false);
    const [isLoading, setIsLoading] = useState(false);
    const [isSending, setIsSending] = useState(false);
    const [payload, setPayload] = useState<CustomerChatPayload | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [unreadCount, setUnreadCount] = useState<number>(
        chat?.unread_count ?? 0,
    );

    useEffect(() => {
        setUnreadCount(chat?.unread_count ?? 0);
    }, [chat?.unread_count]);

    const loadWidgetData = useCallback(
        async (showSpinner = false, includeProductContext = false) => {
            if (!isLoggedIn || isAdmin) {
                return;
            }

            if (showSpinner) {
                setIsLoading(true);
            }

            try {
                const requestUrl =
                    includeProductContext && currentProductId !== null
                        ? customerChatWidget.url({
                              query: { product: currentProductId },
                          })
                        : customerChatWidget.url();

                const response = await fetch(requestUrl, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    return;
                }

                const data = (await response.json()) as CustomerChatPayload;

                if (includeProductContext && currentProductId !== null) {
                    attachedContextForProductIdRef.current = currentProductId;
                }

                hasLoadedRef.current = true;
                setPayload(data);
                setUnreadCount(data.conversation.unreadCount);
                setErrorMessage(null);
            } catch {
                setErrorMessage(null);
            } finally {
                if (showSpinner) {
                    setIsLoading(false);
                }
            }
        },
        [isLoggedIn, isAdmin, currentProductId],
    );

    useEffect(() => {
        if (!isOpen || !isLoggedIn || isAdmin) {
            return;
        }

        const shouldAttachProduct =
            currentProductId !== null &&
            attachedContextForProductIdRef.current !== currentProductId;

        void loadWidgetData(!hasLoadedRef.current, shouldAttachProduct);

        const interval = setInterval(() => {
            if (document.visibilityState === 'visible') {
                void loadWidgetData(false, false);
            }
        }, 4000);

        return () => clearInterval(interval);
    }, [isOpen, isLoggedIn, isAdmin, currentProductId, loadWidgetData]);

    const handleSend = async (input: {
        body: string;
        attachment: File | null;
        attachedOrderId: number | null;
        attachedProductId: number | null;
        hideSenderName: boolean;
    }): Promise<boolean> => {
        setIsSending(true);
        setErrorMessage(null);

        try {
            const formData = new FormData();

            if (input.body !== '') {
                formData.append('body', input.body);
            }

            if (input.attachment) {
                formData.append('attachment', input.attachment);
            }

            if (input.attachedOrderId !== null) {
                formData.append(
                    'attached_order_id',
                    String(input.attachedOrderId),
                );
            }

            if (input.attachedProductId !== null) {
                formData.append(
                    'attached_product_id',
                    String(input.attachedProductId),
                );
            }

            const response = await fetch(storeCustomerMessage.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: formData,
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const errorData = (await response.json().catch(() => null)) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                } | null;
                const firstError = errorData?.errors
                    ? Object.values(errorData.errors)[0]?.[0]
                    : errorData?.message;
                setErrorMessage(
                    firstError || 'Gagal mengirim pesan. Coba lagi.',
                );
                return false;
            }

            const updated = (await response.json()) as CustomerChatPayload;
            setPayload(updated);
            setUnreadCount(updated.conversation.unreadCount);
            return true;
        } catch {
            setErrorMessage('Koneksi terganggu. Coba kirim ulang pesan Anda.');
            return false;
        } finally {
            setIsSending(false);
        }
    };

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [isOpen]);

    if (isOnChatPage || isAdmin) {
        return null;
    }

    const hasMobileBottomBar =
        page.url.startsWith('/products/') || page.url.startsWith('/cart');
    const bottomPositionClass =
        !isOpen && hasMobileBottomBar
            ? 'bottom-20 sm:bottom-6'
            : 'bottom-4 sm:bottom-6';

    return (
        <div
            className={`fixed right-4 z-40 sm:right-6 ${bottomPositionClass}`}
        >
            {isOpen ? (
                <div
                    role="dialog"
                    aria-label="Chat dengan Admin Kossuma Bogor"
                    data-test="floating-chat-panel"
                    className="flex h-[520px] max-h-[80vh] w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-xl sm:w-[400px]"
                >
                    {/* Header */}
                    <div className="flex items-center justify-between gap-2 bg-[#7D3394] px-4 py-3 text-white">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-bold">
                                Chat Kossuma Bogor
                            </p>
                            <p className="text-[11px] text-white/85">
                                Layanan pelanggan Senin–Sabtu, 08.00–17.00 WIB
                            </p>
                        </div>

                        <div className="flex items-center gap-1">
                            {isLoggedIn && (
                                <Link
                                    href={
                                        currentProductId !== null
                                            ? customerChatIndex.url({
                                                  query: {
                                                      product: currentProductId,
                                                  },
                                              })
                                            : customerChatIndex()
                                    }
                                    aria-label="Buka chat layar penuh"
                                    title="Buka layar penuh"
                                    className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-white/90"
                                >
                                    <Maximize2 className="h-4 w-4" />
                                </Link>
                            )}
                            <button
                                type="button"
                                onClick={() => setIsOpen(false)}
                                aria-label="Tutup jendela chat"
                                className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-white/90"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    {/* Body */}
                    {!isLoggedIn ? (
                        <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6 text-center">
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F0E6F5] text-[#7D3394]">
                                <MessageCircle className="h-6 w-6" />
                            </div>
                            <h3 className="text-base font-bold text-gray-900">
                                Masuk untuk Mulai Chat
                            </h3>
                            <p className="text-xs leading-relaxed text-gray-500">
                                Silakan masuk ke akun Kossuma Bogor Anda agar
                                admin dapat membantu pesanan dan pertanyaan Anda
                                secara langsung.
                            </p>
                            <Link
                                href={login()}
                                data-test="floating-chat-login-btn"
                                className="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-2.5 text-xs font-bold text-white"
                            >
                                <LogIn className="h-4 w-4" />
                                <span>Masuk Sekarang</span>
                            </Link>
                        </div>
                    ) : isLoading && !payload ? (
                        <div className="flex flex-1 items-center justify-center gap-2 text-xs text-gray-500">
                            <Loader2 className="h-4 w-4 animate-spin text-[#7D3394]" />
                            <span>Memuat percakapan...</span>
                        </div>
                    ) : (
                        <>
                            <ChatMessageList
                                messages={payload?.messages ?? []}
                                viewerRole="customer"
                                compact
                            />
                            <ChatComposer
                                role="customer"
                                quickReplies={payload?.quickReplies ?? []}
                                pendingShipmentOrders={
                                    payload?.pendingShipmentOrders ?? []
                                }
                                initialSelectedProduct={
                                    payload?.selectedProductContext ?? null
                                }
                                isSending={isSending}
                                errorMessage={errorMessage}
                                compact
                                onSend={handleSend}
                            />
                        </>
                    )}
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsOpen(true)}
                    aria-label="Buka Chat Admin Kossuma Bogor"
                    data-test="floating-chat-toggle"
                    className="relative inline-flex h-12 cursor-pointer items-center gap-2 rounded-full bg-[#7D3394] px-4 text-sm font-bold text-white shadow-lg"
                >
                    <MessageCircle className="h-5 w-5" />
                    <span className="hidden sm:inline">Chat Admin</span>

                    {unreadCount > 0 && (
                        <span className="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#DC2626] px-1 text-[10px] font-bold text-white shadow-xs">
                            {unreadCount > 99 ? '99+' : unreadCount}
                        </span>
                    )}
                </button>
            )}
        </div>
    );
}
