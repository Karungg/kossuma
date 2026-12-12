<?php

namespace App\Http\Controllers\Chat;

use App\Contracts\Chat\ChatServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\SendCustomerMessageRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerChatController extends Controller
{
    public function __construct(
        public readonly ChatServiceInterface $chatService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $conversation = $this->chatService->getOrCreateCustomerConversation($user);
        Gate::authorize('view', $conversation);

        $contextOrderId = $request->filled('order') && is_numeric($request->query('order'))
            ? (int) $request->query('order')
            : null;
        $contextProductId = $request->filled('product') && is_numeric($request->query('product'))
            ? (int) $request->query('product')
            : null;

        return Inertia::render(
            'customer/chat/index',
            $this->chatService->getCustomerChatPayload(
                customer: $user,
                contextOrderId: $contextOrderId,
                contextProductId: $contextProductId,
                markAsRead: true,
            ),
        );
    }

    public function widget(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $conversation = $this->chatService->getOrCreateCustomerConversation($user);
        Gate::authorize('view', $conversation);

        $contextOrderId = $request->filled('order') && is_numeric($request->query('order'))
            ? (int) $request->query('order')
            : null;
        $contextProductId = $request->filled('product') && is_numeric($request->query('product'))
            ? (int) $request->query('product')
            : null;
        $markAsRead = $request->boolean('mark_read', true);

        return response()->json(
            $this->chatService->getCustomerChatPayload(
                customer: $user,
                contextOrderId: $contextOrderId,
                contextProductId: $contextProductId,
                markAsRead: $markAsRead,
            ),
        );
    }

    public function storeMessage(SendCustomerMessageRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $conversation = $this->chatService->getOrCreateCustomerConversation($user);
        Gate::authorize('reply', $conversation);

        $this->chatService->sendMessage(
            conversation: $conversation,
            sender: $user,
            data: $request->validated(),
            attachment: $request->file('attachment'),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(
                $this->chatService->getCustomerChatPayload($user, null, null, markAsRead: true),
                201,
            );
        }

        return redirect()->route('customer.chat.index');
    }
}
