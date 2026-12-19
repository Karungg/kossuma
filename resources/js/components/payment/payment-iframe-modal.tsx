import { Clock, RefreshCw } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { buildIframePaymentUrl } from '@/lib/payment-popup';

interface PaymentIframeModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    provider: string;
    paymentUrl: string;
    orderNumber: string;
    channelLabel: string;
    countdownLabel?: string | null;
}

const TRUSTED_CLOSE_ORIGINS = new Set([
    'https://checkout.doku.com',
    'https://jokul.doku.com',
    'https://sandbox.doku.com',
    'https://staging.doku.com',
]);

export function PaymentIframeModal({
    open,
    onOpenChange,
    provider,
    paymentUrl,
    orderNumber,
    channelLabel,
    countdownLabel = null,
}: PaymentIframeModalProps) {
    const [isFrameLoaded, setIsFrameLoaded] = useState(false);
    const [frameKey, setFrameKey] = useState(0);

    const iframeUrl = useMemo(
        () => buildIframePaymentUrl(paymentUrl, provider),
        [paymentUrl, provider],
    );

    useEffect(() => {
        if (!open) {
            setIsFrameLoaded(false);

            return;
        }

        const handleMessage = (event: MessageEvent) => {
            if (!TRUSTED_CLOSE_ORIGINS.has(event.origin)) {
                return;
            }

            const payload = event.data as { func?: unknown } | null;

            if (payload && payload.func === 'closeJokul') {
                onOpenChange(false);
            }
        };

        window.addEventListener('message', handleMessage);

        return () => {
            window.removeEventListener('message', handleMessage);
        };
    }, [open, onOpenChange]);

    const handleReloadFrame = () => {
        setIsFrameLoaded(false);
        setFrameKey((prev) => prev + 1);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="payment-iframe-modal"
                className="flex max-h-[92dvh] w-full max-w-[calc(100%-1.5rem)] flex-col gap-0 overflow-hidden rounded-2xl border border-gray-100 bg-white p-0 shadow-xl sm:max-w-2xl"
            >
                <DialogHeader className="flex flex-row items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 pr-12 text-left">
                    <div className="min-w-0">
                        <DialogTitle className="truncate text-base font-bold text-gray-900">
                            {channelLabel}
                        </DialogTitle>
                        <DialogDescription className="truncate text-xs text-gray-500">
                            Pesanan {orderNumber}
                        </DialogDescription>
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                        {countdownLabel && (
                            <span
                                data-test="payment-iframe-countdown"
                                className="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs font-bold text-amber-800 tabular-nums"
                            >
                                <Clock className="h-3.5 w-3.5 shrink-0" />
                                <span>{countdownLabel}</span>
                            </span>
                        )}

                        <button
                            type="button"
                            onClick={handleReloadFrame}
                            data-test="payment-iframe-reload"
                            className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700"
                        >
                            <RefreshCw className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">Muat Ulang</span>
                        </button>
                    </div>
                </DialogHeader>

                <div className="relative h-[76dvh] w-full bg-[#F8F9FB] sm:h-[80dvh]">
                    {!isFrameLoaded && (
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 flex flex-col gap-4 bg-white p-6"
                        >
                            <div className="h-12 w-full animate-pulse rounded-xl bg-gray-100" />
                            <div className="h-24 w-full animate-pulse rounded-xl bg-gray-100" />
                            <div className="h-40 w-full animate-pulse rounded-xl bg-gray-100" />
                            <div className="mt-auto h-11 w-full animate-pulse rounded-xl bg-gray-100" />
                        </div>
                    )}

                    {open && (
                        <iframe
                            key={frameKey}
                            src={iframeUrl}
                            title={`Pembayaran ${channelLabel} ${orderNumber}`}
                            onLoad={() => setIsFrameLoaded(true)}
                            allow="payment *"
                            className="h-full w-full border-0 bg-white"
                        />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
