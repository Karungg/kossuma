<?php

namespace App\Http\Controllers\ReturnOrder;

use App\Contracts\ReturnOrder\ReturnOrderServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnOrder\StoreReturnRequest;
use App\Http\Requests\ReturnOrder\SubmitReturnShipmentRequest;
use App\Models\Order\Order;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReturnController extends Controller
{
    public function __construct(
        public readonly ReturnOrderServiceInterface $returnService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        return Inertia::render(
            'customer/returns/index',
            $this->returnService->getCustomerReturnsPageData($user),
        );
    }

    public function store(StoreReturnRequest $request, Order $order): RedirectResponse
    {
        $user = $this->requireUser($request);
        Gate::forUser($user)->authorize('requestReturn', $order);

        $validated = $request->validated();
        $rawFiles = $request->file('evidence_files', []);
        $evidenceFiles = is_array($rawFiles) ? array_values($rawFiles) : [];

        $items = [];
        foreach ((array) ($validated['items'] ?? []) as $row) {
            if (is_array($row)) {
                $items[] = [
                    'order_item_id' => (int) ($row['order_item_id'] ?? 0),
                    'quantity' => (int) ($row['quantity'] ?? 0),
                ];
            }
        }

        $created = $this->returnService->submitCustomerReturn(
            user: $user,
            order: $order,
            data: [
                'reason_category' => (string) $validated['reason_category'],
                'resolution_type' => (string) $validated['resolution_type'],
                'customer_description' => (string) $validated['customer_description'],
                'items' => $items,
            ],
            evidenceFiles: $evidenceFiles,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Pengajuan retur {$created->return_number} berhasil dikirim dan sedang ditinjau Head Office.",
        ]);

        return to_route('customer.returns.index');
    }

    public function shipBack(SubmitReturnShipmentRequest $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $user = $this->requireUser($request);
        Gate::forUser($user)->authorize('shipBack', $returnRequest);

        $validated = $request->validated();

        $this->returnService->submitReturnShipment(
            user: $user,
            returnRequest: $returnRequest,
            courierName: (string) $validated['return_courier_name'],
            trackingNumber: (string) $validated['return_tracking_number'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Nomor resi pengembalian untuk {$returnRequest->return_number} berhasil disimpan.",
        ]);

        return back();
    }

    private function requireUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
