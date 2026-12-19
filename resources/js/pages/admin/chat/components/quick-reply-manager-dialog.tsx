import { router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ChatQuickReplyItem } from '@/components/chat/types';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    destroy as destroyQuickReply,
    store as storeQuickReply,
    update as updateQuickReply,
} from '@/routes/admin/chat/quick-replies';

interface QuickReplyManagerDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    quickReplies: ChatQuickReplyItem[];
}

export function QuickReplyManagerDialog({
    open,
    onOpenChange,
    quickReplies,
}: QuickReplyManagerDialogProps) {
    const [activeAudience, setActiveAudience] = useState<'admin' | 'customer'>(
        'admin',
    );
    const [editingId, setEditingId] = useState<number | null>(null);
    const [label, setLabel] = useState('');
    const [body, setBody] = useState('');
    const [isActive, setIsActive] = useState(true);
    const [processing, setProcessing] = useState(false);
    const [deletingItem, setDeletingItem] =
        useState<ChatQuickReplyItem | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const filteredReplies = quickReplies.filter(
        (item) => item.audience === activeAudience,
    );

    const resetForm = () => {
        setEditingId(null);
        setLabel('');
        setBody('');
        setIsActive(true);
        setErrorMessage(null);
    };

    const handleStartEdit = (item: ChatQuickReplyItem) => {
        setEditingId(item.id);
        setActiveAudience(item.audience);
        setLabel(item.label);
        setBody(item.body);
        setIsActive(item.isActive);
        setErrorMessage(null);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        setErrorMessage(null);

        const payload = {
            audience: activeAudience,
            label: label.trim(),
            body: body.trim(),
            is_active: isActive,
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                resetForm();
                setProcessing(false);
            },
            onError: (errors: Record<string, string>) => {
                setErrorMessage(
                    Object.values(errors)[0] || 'Gagal menyimpan quick chat.',
                );
                setProcessing(false);
            },
        };

        if (editingId !== null) {
            router.put(updateQuickReply.url(editingId), payload, options);
        } else {
            router.post(storeQuickReply.url(), payload, options);
        }
    };

    const handleDelete = (item: ChatQuickReplyItem) => {
        setDeletingItem(item);
    };

    const handleConfirmDelete = () => {
        if (!deletingItem) {
            return;
        }

        const target = deletingItem;
        setProcessing(true);
        router.delete(destroyQuickReply.url(target.id), {
            preserveScroll: true,
            onFinish: () => {
                if (editingId === target.id) {
                    resetForm();
                }
                setProcessing(false);
                setDeletingItem(null);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="text-lg font-bold text-gray-900">
                        Kelola Template Quick Chat
                    </DialogTitle>
                    <DialogDescription className="text-xs leading-relaxed text-gray-500 sm:text-sm">
                        Atur tombol pesan cepat yang muncul untuk Admin maupun
                        Pelanggan. Saat diklik, teks akan mengisi kolom pesan
                        dan tetap bisa diedit sebelum dikirim.
                    </DialogDescription>
                </DialogHeader>

                {/* Audience Tabs */}
                <div className="flex items-center gap-2 border-b border-gray-100 pb-3">
                    <button
                        type="button"
                        onClick={() => {
                            setActiveAudience('admin');
                            resetForm();
                        }}
                        className={`cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold ${
                            activeAudience === 'admin'
                                ? 'bg-[#F0E6F5] text-[#7D3394]'
                                : 'bg-gray-100 text-gray-600'
                        }`}
                    >
                        Quick Chat Admin
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setActiveAudience('customer');
                            resetForm();
                        }}
                        className={`cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold ${
                            activeAudience === 'customer'
                                ? 'bg-[#F0E6F5] text-[#7D3394]'
                                : 'bg-gray-100 text-gray-600'
                        }`}
                    >
                        Quick Chat Pelanggan
                    </button>
                </div>

                {/* Add / Edit Form */}
                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-3 border-b border-gray-100 pb-4"
                >
                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="quick-reply-label"
                            className="text-xs font-medium text-gray-700"
                        >
                            Label Tombol Singkat
                        </label>
                        <input
                            id="quick-reply-label"
                            type="text"
                            value={label}
                            onChange={(e) => setLabel(e.target.value)}
                            placeholder="Misal: Pesanan sedang disiapkan"
                            className="h-10 rounded-xl border border-gray-200 px-3 text-xs text-gray-900 focus:border-[#7D3394] focus:outline-none sm:text-sm"
                        />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="quick-reply-body"
                            className="text-xs font-medium text-gray-700"
                        >
                            Isi Pesan Template
                        </label>
                        <textarea
                            id="quick-reply-body"
                            rows={3}
                            value={body}
                            onChange={(e) => setBody(e.target.value)}
                            placeholder="Tulis isi pesan lengkap yang akan dimasukkan ke kolom chat..."
                            className="rounded-xl border border-gray-200 p-3 text-xs text-gray-900 focus:border-[#7D3394] focus:outline-none sm:text-sm"
                        />
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-gray-600">
                            <input
                                type="checkbox"
                                checked={isActive}
                                onChange={(e) => setIsActive(e.target.checked)}
                                className="h-4 w-4 cursor-pointer rounded border-gray-300 text-[#7D3394]"
                            />
                            <span>Aktifkan template ini</span>
                        </label>

                        <div className="flex items-center gap-2">
                            {editingId !== null && (
                                <button
                                    type="button"
                                    onClick={resetForm}
                                    className="cursor-pointer rounded-xl bg-gray-100 px-3.5 py-2 text-xs font-semibold text-gray-700"
                                >
                                    Batal Edit
                                </button>
                            )}
                            <button
                                type="submit"
                                disabled={
                                    processing ||
                                    label.trim() === '' ||
                                    body.trim() === ''
                                }
                                className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#7D3394] px-4 py-2 text-xs font-bold text-white disabled:opacity-50"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                <span>
                                    {editingId !== null
                                        ? 'Simpan Perubahan'
                                        : 'Tambah Template'}
                                </span>
                            </button>
                        </div>
                    </div>

                    {errorMessage && (
                        <p className="text-xs text-[#DC2626]">{errorMessage}</p>
                    )}
                </form>

                {/* Existing Templates List */}
                <div className="flex flex-col gap-2">
                    <span className="text-xs font-semibold text-gray-700">
                        Daftar Template ({filteredReplies.length})
                    </span>

                    {filteredReplies.length === 0 ? (
                        <p className="py-4 text-center text-xs text-gray-500">
                            Belum ada template untuk kategori ini.
                        </p>
                    ) : (
                        <ul className="divide-y divide-gray-100">
                            {filteredReplies.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-start justify-between gap-3 py-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            <span className="text-xs font-semibold text-gray-900">
                                                {item.label}
                                            </span>
                                            {!item.isActive && (
                                                <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-500">
                                                    Nonaktif
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-0.5 text-xs leading-relaxed text-gray-600">
                                            {item.body}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleStartEdit(item)
                                            }
                                            aria-label={`Ubah ${item.label}`}
                                            className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-gray-200 text-gray-600"
                                        >
                                            <Pencil className="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            disabled={processing}
                                            onClick={() => handleDelete(item)}
                                            aria-label={`Hapus ${item.label}`}
                                            className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-red-100 text-[#DC2626]"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </DialogContent>

            <ConfirmDialog
                open={deletingItem !== null}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen) {
                        setDeletingItem(null);
                    }
                }}
                title="Hapus Template Pesan?"
                description={
                    deletingItem
                        ? `Template "${deletingItem.label}" akan dihapus dari daftar quick chat.`
                        : ''
                }
                confirmLabel="Ya, Hapus"
                variant="destructive"
                processing={processing}
                onConfirm={handleConfirmDelete}
            />
        </Dialog>
    );
}
