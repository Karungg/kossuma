<?php

namespace App\Http\Controllers\ReturnOrder;

use App\Contracts\ReturnOrder\ReturnOrderServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnOrder\ApproveReturnRequest;
use App\Http\Requests\ReturnOrder\RejectReturnRequest;
use App\Http\Requests\ReturnOrder\ResolveReturnRequest;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminReturnController extends Controller
{
    public function __construct(
        public readonly ReturnOrderServiceInterface $returnService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ReturnRequest::class);

        $filters = $request->only(['search', 'status', 'resolution_type']);

        return Inertia::render(
            'admin/returns/index',
            $this->returnService->getAdminReturnsPageData($filters),
        );
    }

    public function show(ReturnRequest $returnRequest): Response
    {
        Gate::authorize('viewAdmin', $returnRequest);

        return Inertia::render('admin/returns/show', [
            'returnRequest' => $this->returnService->getAdminReturnDetail($returnRequest),
        ]);
    }

    public function approve(ApproveReturnRequest $request, ReturnRequest $returnRequest): RedirectResponse
    {
        Gate::authorize('manage', $returnRequest);
        $admin = $this->requireUser($request);
        $validated = $request->validated();

        $this->returnService->approveReturn(
            admin: $admin,
            returnRequest: $returnRequest,
            requiresReturnShipment: (bool) $validated['requires_return_shipment'],
            refundAmount: isset($validated['refund_amount']) && is_numeric($validated['refund_amount'])
                ? (int) $validated['refund_amount']
                : null,
            notes: isset($validated['admin_decision_notes']) ? (string) $validated['admin_decision_notes'] : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Pengajuan retur {$returnRequest->return_number} berhasil disetujui.",
        ]);

        return back();
    }

    public function reject(RejectReturnRequest $request, ReturnRequest $returnRequest): RedirectResponse
    {
        Gate::authorize('manage', $returnRequest);
        $admin = $this->requireUser($request);
        $validated = $request->validated();

        $this->returnService->rejectReturn(
            admin: $admin,
            returnRequest: $returnRequest,
            notes: (string) $validated['admin_decision_notes'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Pengajuan retur {$returnRequest->return_number} telah ditolak.",
        ]);

        return back();
    }

    public function resolve(ResolveReturnRequest $request, ReturnRequest $returnRequest): RedirectResponse
    {
        Gate::authorize('manage', $returnRequest);
        $admin = $this->requireUser($request);
        $validated = $request->validated();

        $this->returnService->resolveReturn(
            admin: $admin,
            returnRequest: $returnRequest,
            data: [
                'refund_amount' => isset($validated['refund_amount']) && is_numeric($validated['refund_amount'])
                    ? (int) $validated['refund_amount']
                    : null,
                'exchange_courier_name' => isset($validated['exchange_courier_name']) ? (string) $validated['exchange_courier_name'] : null,
                'exchange_tracking_number' => isset($validated['exchange_tracking_number']) ? (string) $validated['exchange_tracking_number'] : null,
                'notes' => isset($validated['admin_decision_notes']) ? (string) $validated['admin_decision_notes'] : null,
            ],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Penyelesaian retur {$returnRequest->return_number} berhasil disimpan.",
        ]);

        return back();
    }

    public function close(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        Gate::authorize('manage', $returnRequest);
        $admin = $this->requireUser($request);
        $notes = $request->input('admin_decision_notes');

        $this->returnService->closeReturn(
            admin: $admin,
            returnRequest: $returnRequest,
            notes: is_string($notes) ? $notes : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Kasus retur {$returnRequest->return_number} berhasil ditutup.",
        ]);

        return back();
    }

    private function requireUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
