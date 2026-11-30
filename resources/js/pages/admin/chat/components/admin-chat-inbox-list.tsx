import { Search, User } from 'lucide-react';
import type { AdminChatConversationItem } from '@/components/chat/types';

interface AdminChatInboxListProps {
    conversations: AdminChatConversationItem[];
    activeConversationId: number | null;
    searchQuery: string;
    onSearchChange: (value: string) => void;
    onSelectConversation: (conversationId: number) => void;
}

export function AdminChatInboxList({
    conversations,
    activeConversationId,
    searchQuery,
    onSearchChange,
    onSelectConversation,
}: AdminChatInboxListProps) {
    return (
        <aside className="flex h-full flex-col border-b border-gray-100 bg-white lg:border-r lg:border-b-0">
            <div className="border-b border-gray-100 p-4">
                <div className="relative flex items-center">
                    <Search className="pointer-events-none absolute left-3 h-4 w-4 text-gray-400" />
                    <input
                        type="text"
                        value={searchQuery}
                        onChange={(e) => onSearchChange(e.target.value)}
                        placeholder="Cari nama pelanggan atau nomor pesanan..."
                        aria-label="Cari percakapan pelanggan"
                        className="h-10 w-full rounded-xl border border-gray-200 bg-[#F8F9FB] pr-3 pl-9 text-xs text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:bg-white focus:outline-none"
                    />
                </div>
            </div>

            {conversations.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center">
                    <p className="text-sm font-semibold text-gray-700">
                        Belum ada percakapan
                    </p>
                    <p className="text-xs text-gray-500">
                        Pesan dari pelanggan Kossuma Bogor akan muncul di sini.
                    </p>
                </div>
            ) : (
                <ul className="flex-1 divide-y divide-gray-100 overflow-y-auto">
                    {conversations.map((item) => {
                        const isActive = item.id === activeConversationId;

                        return (
                            <li key={item.id}>
                                <button
                                    type="button"
                                    data-test={`admin-chat-conversation-${item.id}`}
                                    onClick={() =>
                                        onSelectConversation(item.id)
                                    }
                                    className={`flex w-full cursor-pointer items-start gap-3 px-4 py-3.5 text-left ${
                                        isActive
                                            ? 'bg-[#F9F5FB]'
                                            : 'bg-white'
                                    }`}
                                >
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#F0E6F5] text-[#7D3394]">
                                        {item.customer.avatarUrl ? (
                                            <img
                                                src={item.customer.avatarUrl}
                                                alt={item.customer.name}
                                                className="h-full w-full object-cover"
                                            />
                                        ) : (
                                            <User className="h-5 w-5" />
                                        )}
                                    </div>

                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center justify-between gap-2">
                                            <span
                                                className={`truncate text-sm ${
                                                    isActive ||
                                                    item.unreadCount > 0
                                                        ? 'font-bold text-gray-900'
                                                        : 'font-medium text-gray-900'
                                                }`}
                                            >
                                                {item.customer.name}
                                            </span>
                                            <span className="shrink-0 text-[11px] font-normal text-gray-400">
                                                {item.lastMessageAtLabel}
                                            </span>
                                        </div>

                                        <div className="mt-0.5 flex items-center justify-between gap-2">
                                            <p className="truncate text-xs font-normal text-gray-500">
                                                {item.lastMessagePreview}
                                            </p>
                                            {item.unreadCount > 0 && (
                                                <span className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-[#DC2626] px-1.5 text-[10px] font-bold text-white">
                                                    {item.unreadCount}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </aside>
    );
}
