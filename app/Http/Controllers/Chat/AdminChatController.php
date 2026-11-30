<?php

namespace App\Http\Controllers\Chat;

use App\Contracts\Chat\ChatServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\SendAdminMessageRequest;
use App\Http\Requests\Chat\StoreChatQuickReplyRequest;
use App\Http\Requests\Chat\UpdateChatQuickReplyRequest;
use App\Models\Chat\ChatQuickReply;
use App\Models\Chat\Conversation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminChatController extends Controller
{
    public function __construct(
        public readonly ChatServiceInterface $chatService,
    ) {}

    public function index(Request $request): Response
    {
        $activeConversationId = $request->filled('conversation') && is_numeric($request->query('conversation'))
            ? (int) $request->query('conversation')
            : null;
        $search = trim((string) $request->query('search', ''));

        return Inertia::render(
            'admin/chat/index',
            $this->chatService->getAdminInboxPayload($activeConversationId, $search),
        );
    }

    public function storeMessage(SendAdminMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('reply', $conversation);

        /** @var User $admin */
        $admin = $request->user();

        $this->chatService->sendMessage(
            conversation: $conversation,
            sender: $admin,
            data: $request->validated(),
            attachment: $request->file('attachment'),
        );

        return redirect()->route('admin.chat.index', [
            'conversation' => $conversation->id,
        ]);
    }

    public function storeQuickReply(StoreChatQuickReplyRequest $request): RedirectResponse
    {
        $this->chatService->createQuickReply($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Template quick chat berhasil ditambahkan.',
        ]);

        return back();
    }

    public function updateQuickReply(UpdateChatQuickReplyRequest $request, ChatQuickReply $quickReply): RedirectResponse
    {
        $this->chatService->updateQuickReply($quickReply, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Template quick chat berhasil diperbarui.',
        ]);

        return back();
    }

    public function destroyQuickReply(ChatQuickReply $quickReply): RedirectResponse
    {
        $this->chatService->deleteQuickReply($quickReply);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Template quick chat berhasil dihapus.',
        ]);

        return back();
    }
}
