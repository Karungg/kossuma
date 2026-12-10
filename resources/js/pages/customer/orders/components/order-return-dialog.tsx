import { useForm } from '@inertiajs/react';
import { Camera, Film, RotateCcw, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { store as storeOrderReturn } from '@/routes/customer/orders/returns';
import type { CustomerOrder, ReturnSelectOption } from '../types';

interface OrderReturnDialogProps {
    order: CustomerOrder | null;
    reasons: ReturnSelectOption[];
    resolutions: ReturnSelectOption[];
    onClose: () => void;
}

interface SelectedItemQuantity {
    order_item_id: number;
    quantity: number;
}

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

export function OrderReturnDialog({
    order,
    reasons,
    resolutions,
    onClose,
}: OrderReturnDialogProps) {
    const [selectedMap, setSelectedMap] = useState<Record<number, number>>({});
    const [previews, setPreviews] = useState<
        Array<{ url: string; name: string; isVideo: boolean }>
    >([]);

    const { data, setData, post, processing, errors, clearErrors, transform } =
        useForm<{
            reason_category: string;
            resolution_type: string;
            customer_description: string;
            items: SelectedItemQuantity[];
            evidence_files: File[];
        }>({
            reason_category: reasons[0]?.value ?? 'damaged',
            resolution_type: resolutions[0]?.value ?? 'refund',
            customer_description: '',
            items: [],
            evidence_files: [],
        });

    useEffect(() => {
        if (order) {
            const initial: Record<number, number> = {};
            if (order.items.length > 0) {
                initial[order.items[0].id] = order.items[0].quantity;
            }
            setSelectedMap(initial);
            setData({
                reason_category: reasons[0]?.value ?? 'damaged',
                resolution_type: resolutions[0]?.value ?? 'refund',
                customer_description: '',
                items: Object.entries(initial).map(([id, quantity]) => ({
                    order_item_id: Number(id),
                    quantity,
                })),
                evidence_files: [],
            });
            setPreviews((prev) => {
                prev.forEach((item) => URL.revokeObjectURL(item.url));
                return [];
            });
            clearErrors();
        }
    }, [order]);

    useEffect(() => {
        return () => {
            previews.forEach((item) => URL.revokeObjectURL(item.url));
        };
    }, [previews]);

    const toggleItem = (itemId: number, maxQty: number) => {
        setSelectedMap((prev) => {
            const next = { ...prev };
            if (next[itemId]) {
                delete next[itemId];
            } else {
                next[itemId] = maxQty;
            }
            return next;
        });
    };

    const updateItemQty = (itemId: number, qty: number, maxQty: number) => {
        const clamped = Math.max(1, Math.min(maxQty, qty));
        setSelectedMap((prev) => ({
            ...prev,
            [itemId]: clamped,
        }));
    };

    const handleAddFiles = (event: React.ChangeEvent<HTMLInputElement>) => {
        const chosen = Array.from(event.target.files ?? []);
        if (chosen.length === 0) {
            return;
        }

        const slots = Math.max(0, 5 - data.evidence_files.length);
        const accepted = chosen.slice(0, slots);
        if (accepted.length === 0) {
            event.target.value = '';
            return;
        }

        const nextPreviews = accepted.map((file) => ({
            url: URL.createObjectURL(file),
            name: file.name,
            isVideo: file.type.startsWith('video/'),
        }));

        setData('evidence_files', [...data.evidence_files, ...accepted]);
        setPreviews((prev) => [...prev, ...nextPreviews]);
        event.target.value = '';
    };

    const handleRemoveFile = (index: number) => {
        setPreviews((prev) => {
            const removed = prev[index];
            if (removed) {
                URL.revokeObjectURL(removed.url);
            }
            return prev.filter((_, idx) => idx !== index);
        });
        setData(
            'evidence_files',
            data.evidence_files.filter((_, idx) => idx !== index),
        );
    };

    const selectedItemsPayload: SelectedItemQuantity[] = Object.entries(
        selectedMap,
    ).map(([id, quantity]) => ({
        order_item_id: Number(id),
        quantity,
    }));

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!order || selectedItemsPayload.length === 0) {
            return;
        }

        transform((current) => ({
            ...current,
            items: selectedItemsPayload,
        }));

        post(storeOrderReturn.url(order.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={order !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-h-[88vh] overflow-y-auto rounded-2xl bg-white sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-lg font-bold text-gray-900">
                        <RotateCcw className="h-5 w-5 text-[#7D3394]" />
                        <span>Ajukan Pengembalian Barang</span>
                    </DialogTitle>
                    <DialogDescription className="text-xs text-gray-500">
                        {order
                            ? `Pesanan ${order.orderNumber} • Unggah foto/video kondisi paket agar Head Office Kossuma dapat segera membantu.`
                            : ''}
                    </DialogDescription>
                </DialogHeader>

                {order && (
                    <form
                        onSubmit={handleSubmit}
                        className="flex flex-col gap-5 pt-2"
                    >
                        <div className="flex flex-col gap-2">
                            <span className="text-sm font-medium text-gray-800">
                                Pilih Produk yang Bermasalah
                            </span>
                            <div className="flex flex-col divide-y divide-gray-100 rounded-xl border border-gray-200">
                                {order.items.map((item) => {
                                    const checked = Boolean(
                                        selectedMap[item.id],
                                    );
                                    const qty = selectedMap[item.id] ?? 1;

                                    return (
                                        <div
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 p-3"
                                        >
                                            <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                                                <input
                                                    type="checkbox"
                                                    checked={checked}
                                                    onChange={() =>
                                                        toggleItem(
                                                            item.id,
                                                            item.quantity,
                                                        )
                                                    }
                                                    className="h-4 w-4 cursor-pointer rounded border-gray-300 text-[#7D3394] accent-[#7D3394]"
                                                />
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm text-gray-900">
                                                        {item.productName}
                                                    </p>
                                                    <p className="text-xs text-gray-500 tabular-nums">
                                                        {formatRupiah(
                                                            item.price,
                                                        )}{' '}
                                                        • Dibeli {item.quantity}{' '}
                                                        barang
                                                    </p>
                                                </div>
                                            </label>

                                            {checked && item.quantity > 1 && (
                                                <div className="flex shrink-0 items-center gap-1.5">
                                                    <span className="text-xs text-gray-500">
                                                        Jml:
                                                    </span>
                                                    <input
                                                        type="number"
                                                        min={1}
                                                        max={item.quantity}
                                                        value={qty}
                                                        onChange={(e) =>
                                                            updateItemQty(
                                                                item.id,
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                                item.quantity,
                                                            )
                                                        }
                                                        className="h-8 w-14 rounded-lg border border-gray-200 px-2 text-center text-xs text-gray-900 tabular-nums"
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                            <InputError message={errors.items} />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="return-reason-select"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Alasan Retur
                                </label>
                                <select
                                    id="return-reason-select"
                                    value={data.reason_category}
                                    onChange={(e) =>
                                        setData(
                                            'reason_category',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 w-full cursor-pointer rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                >
                                    {reasons.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.reason_category} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="return-resolution-select"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Solusi yang Diharapkan
                                </label>
                                <select
                                    id="return-resolution-select"
                                    value={data.resolution_type}
                                    onChange={(e) =>
                                        setData(
                                            'resolution_type',
                                            e.target.value,
                                        )
                                    }
                                    className="h-11 w-full cursor-pointer rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                >
                                    {resolutions.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.resolution_type} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <label
                                htmlFor="return-description-input"
                                className="text-sm font-medium text-gray-800"
                            >
                                Ceritakan Kondisi Barang
                            </label>
                            <textarea
                                id="return-description-input"
                                rows={3}
                                required
                                value={data.customer_description}
                                onChange={(e) =>
                                    setData(
                                        'customer_description',
                                        e.target.value,
                                    )
                                }
                                placeholder="Contoh: Saat paket dibuka, kemasan pempek pecah dan kuah tumpah di dalam kardus."
                                data-test="return-description-input"
                                className="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                            />
                            <InputError message={errors.customer_description} />
                        </div>

                        <div className="flex flex-col gap-2">
                            <div className="flex items-center justify-between">
                                <span className="text-sm font-medium text-gray-800">
                                    Bukti Foto atau Video (Wajib)
                                </span>
                                <span className="text-xs text-gray-400">
                                    1–5 file (JPG/PNG/WebP/MP4)
                                </span>
                            </div>

                            <div className="flex flex-wrap items-center gap-2.5">
                                {previews.map((preview, idx) => (
                                    <div
                                        key={preview.url}
                                        className="relative flex h-18 w-18 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-100"
                                    >
                                        {preview.isVideo ? (
                                            <div className="flex flex-col items-center gap-1 px-1 text-center text-[10px] text-gray-600">
                                                <Film className="h-5 w-5 text-[#7D3394]" />
                                                <span className="line-clamp-1">
                                                    Video
                                                </span>
                                            </div>
                                        ) : (
                                            <img
                                                src={preview.url}
                                                alt={preview.name}
                                                className="h-full w-full object-cover"
                                            />
                                        )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleRemoveFile(idx)
                                            }
                                            aria-label={`Hapus bukti ${idx + 1}`}
                                            className="absolute top-1 right-1 flex h-5 w-5 cursor-pointer items-center justify-center rounded-full bg-gray-900/75 text-white"
                                        >
                                            <X className="h-3 w-3" />
                                        </button>
                                    </div>
                                ))}

                                {data.evidence_files.length < 5 && (
                                    <label className="flex h-18 w-18 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-gray-300 bg-gray-50 text-gray-500">
                                        <Camera className="h-5 w-5 text-[#7D3394]" />
                                        <span className="text-[11px] font-medium">
                                            Unggah
                                        </span>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                                            multiple
                                            data-test="return-evidence-input"
                                            onChange={handleAddFiles}
                                            className="hidden"
                                        />
                                    </label>
                                )}
                            </div>
                            <InputError
                                message={
                                    errors.evidence_files ??
                                    (
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    )['evidence_files.0']
                                }
                            />
                        </div>

                        <div className="flex items-center justify-end gap-2.5 border-t border-gray-100 pt-4">
                            <button
                                type="button"
                                onClick={onClose}
                                className="cursor-pointer rounded-xl bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-700"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    processing ||
                                    selectedItemsPayload.length === 0
                                }
                                data-test="submit-return-button"
                                className="cursor-pointer rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {processing
                                    ? 'Mengirim Pengajuan...'
                                    : 'Kirim Pengajuan Retur'}
                            </button>
                        </div>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
