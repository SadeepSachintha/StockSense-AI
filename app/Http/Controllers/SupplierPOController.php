<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SupplierPOController extends Controller
{
    /**
     * List all purchase orders scoped by active tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $orders = PurchaseOrder::with(['product', 'supplier'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $orders,
        ]);
    }

    /**
     * Log and dispatch a Purchase Order to a supplier.
     */
    public function dispatch(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantIdOrFail();

        $validated = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)],
            'quantity' => 'required|integer|min:1',
            'message_body' => 'required|string|max:2000',
        ]);

        $po = PurchaseOrder::create([
            'tenant_id' => $tenantId,
            'product_id' => $validated['product_id'],
            'supplier_id' => $validated['supplier_id'],
            'quantity' => $validated['quantity'],
            'status' => 'dispatched',
            'message_body' => $validated['message_body'],
        ]);

        $supplier = $po->supplier;
        $channel = $supplier ? $supplier->alert_channel : 'Email';
        $safeSupplierName = str_replace(["\r", "\n"], ' ', (string) ($supplier?->name ?? 'Unknown'));
        $safeSupplierEmail = str_replace(["\r", "\n"], ' ', (string) ($supplier?->email ?? ''));

        Log::info('STOCKSENSE DISPATCH: Sent restock PO', [
            'po_id' => $po->id,
            'tenant_id' => $tenantId,
            'supplier_name' => $safeSupplierName,
            'supplier_email' => $safeSupplierEmail,
            'channel' => $channel,
            'quantity' => $validated['quantity'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Purchase Order #{$po->id} successfully dispatched to {$safeSupplierName}.",
            'data' => $po->load(['product', 'supplier']),
        ], 201);
    }

    /**
     * Mark a PO as received and increment the inventory levels.
     */
    public function receive(Request $request, string $id): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($id) {
                $po = PurchaseOrder::whereKey($id)->lockForUpdate()->firstOrFail();

                if ($po->status === 'received') {
                    return ['already_received' => true, 'po' => $po];
                }

                $po->update(['status' => 'received']);

                if ($po->product) {
                    $po->product->increment('current_stock', $po->quantity);
                }

                return ['already_received' => false, 'po' => $po];
            });

            if ($result['already_received']) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This purchase order has already been marked as received.',
                ], 400);
            }

            $po = $result['po'];

            return response()->json([
                'status' => 'success',
                'message' => "Purchase Order #{$po->id} marked as received. Stock incremented by {$po->quantity} units.",
                'data' => $po->load(['product', 'supplier']),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Failed to receive purchase order', [
                'po_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to receive purchase order.',
            ], 500);
        }
    }
}
