<?php

namespace App\Contracts\ReturnOrder;

use App\Models\Order\Order;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface ReturnOrderServiceInterface
{
    public function canOrderRequestReturn(Order $order): bool;

    /**
     * @param  array{
     *     reason_category: string,
     *     resolution_type: string,
     *     customer_description: string,
     *     items: list<array{order_item_id: int, quantity: int}>
     * }  $data
     * @param  list<UploadedFile>  $evidenceFiles
     */
    public function submitCustomerReturn(
        User $user,
        Order $order,
        array $data,
        array $evidenceFiles,
    ): ReturnRequest;

    public function submitReturnShipment(
        User $user,
        ReturnRequest $returnRequest,
        string $courierName,
        string $trackingNumber,
    ): ReturnRequest;

    public function approveReturn(
        User $admin,
        ReturnRequest $returnRequest,
        bool $requiresReturnShipment,
        ?int $refundAmount = null,
        ?string $notes = null,
    ): ReturnRequest;

    public function rejectReturn(
        User $admin,
        ReturnRequest $returnRequest,
        string $notes,
    ): ReturnRequest;

    /**
     * @param  array{
     *     refund_amount?: int|null,
     *     exchange_courier_name?: string|null,
     *     exchange_tracking_number?: string|null,
     *     notes?: string|null
     * }  $data
     */
    public function resolveReturn(
        User $admin,
        ReturnRequest $returnRequest,
        array $data,
    ): ReturnRequest;

    public function closeReturn(
        User $admin,
        ReturnRequest $returnRequest,
        ?string $notes = null,
    ): ReturnRequest;

    /**
     * @return array<string, mixed>
     */
    public function getCustomerReturnsPageData(User $user): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAdminReturnsPageData(array $filters = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getAdminReturnDetail(ReturnRequest $returnRequest): array;
}
