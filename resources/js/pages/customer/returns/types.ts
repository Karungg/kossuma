export type ReturnStatusValue =
    | 'requested'
    | 'approved'
    | 'rejected'
    | 'shipped_back'
    | 'refunded'
    | 'exchanged'
    | 'closed';

export interface ReturnEvidenceFile {
    url: string;
    originalName: string;
    mimeType: string;
    type: 'image' | 'video' | string;
}

export interface CustomerReturnItem {
    id: number;
    productName: string;
    unitLabel: string;
    imageUrl: string | null;
    unitPrice: number;
    quantity: number;
    subtotal: number;
}

export interface CustomerReturnRequest {
    id: number;
    returnNumber: string;
    orderId: number;
    orderNumber: string;
    status: ReturnStatusValue;
    statusLabel: string;
    reasonCategory: string;
    reasonLabel: string;
    resolutionType: 'refund' | 'exchange';
    resolutionLabel: string;
    customerDescription: string;
    evidenceFiles: ReturnEvidenceFile[];
    adminDecisionNotes: string | null;
    refundAmount: number;
    requiresReturnShipment: boolean;
    returnCourierName: string | null;
    returnTrackingNumber: string | null;
    exchangeCourierName: string | null;
    exchangeTrackingNumber: string | null;
    createdAtLabel: string | null;
    resolvedAtLabel: string | null;
    canSubmitShipment: boolean;
    items: CustomerReturnItem[];
}
