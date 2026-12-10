import type { PaginatedData } from '@/types/data-table';

export type AdminReturnStatus =
    | 'requested'
    | 'approved'
    | 'rejected'
    | 'shipped_back'
    | 'refunded'
    | 'exchanged'
    | 'closed';

export type AdminReturnRow = {
    id: number;
    return_number: string;
    order_id: number;
    order_number: string;
    customer_name: string;
    customer_email: string;
    reason_label: string;
    resolution_type: 'refund' | 'exchange';
    resolution_label: string;
    status: AdminReturnStatus;
    status_label: string;
    refund_amount: number;
    primary_item_name: string;
    other_items_count: number;
    created_at_label: string | null;
};

export type PaginatedAdminReturns = PaginatedData<AdminReturnRow>;

export type AdminReturnStats = {
    total: number;
    requested: number;
    in_progress: number;
    resolved: number;
    rejected: number;
};

export type AdminReturnDetail = {
    id: number;
    returnNumber: string;
    status: AdminReturnStatus;
    statusLabel: string;
    reasonCategory: string;
    reasonLabel: string;
    resolutionType: 'refund' | 'exchange';
    resolutionLabel: string;
    customerDescription: string;
    evidenceFiles: Array<{
        url: string;
        originalName: string;
        mimeType: string;
        type: string;
    }>;
    adminDecisionNotes: string | null;
    resolverName: string | null;
    refundAmount: number;
    requiresReturnShipment: boolean;
    returnCourierName: string | null;
    returnTrackingNumber: string | null;
    exchangeCourierName: string | null;
    exchangeTrackingNumber: string | null;
    createdAtLabel: string | null;
    approvedAtLabel: string | null;
    shippedBackAtLabel: string | null;
    resolvedAtLabel: string | null;
    order: {
        id: number;
        orderNumber: string;
        status: string;
        statusLabel: string;
        paymentStatus: string;
        totalAmount: number;
    };
    customer: {
        id: string;
        name: string;
        email: string;
        phone: string;
    };
    items: Array<{
        id: number;
        orderItemId: number;
        productName: string;
        unitLabel: string;
        imageUrl: string | null;
        unitPrice: number;
        quantity: number;
        orderedQuantity: number;
        subtotal: number;
    }>;
    actions: {
        canApprove: boolean;
        canReject: boolean;
        canResolve: boolean;
        canClose: boolean;
    };
};
