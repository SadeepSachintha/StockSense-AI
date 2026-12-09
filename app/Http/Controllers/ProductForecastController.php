<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ProductForecastController extends Controller
{
    /**
     * List all products scoped by the active tenant.
     */
    public function index(): JsonResponse
    {
        $products = Product::with('supplier')->get();
        return response()->json([
            'status' => 'success',
            'data' => $products,
        ]);
    }

    /**
     * Retrieve forecast data for a product.
     * Integrates with Python FastAPI forecasting microservice.
     */
    public function showForecast(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'price_change_percent' => 'nullable|numeric|between:-50,100',
        ]);

        $product = Product::findOrFail($id);

        // Aggregate daily transactions for the last 30 days
        $history = $product->posTransactions()
            ->select(DB::raw('DATE(transaction_date) as date'), DB::raw('SUM(quantity) as total_qty'))
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->limit(30)
            ->get()
            ->pluck('total_qty')
            ->reverse()
            ->values()
            ->toArray();

        // Fallback baseline history if data is sparse (e.g., new product)
        if (count($history) < 14) {
            $history = array_merge(array_fill(0, 30 - count($history), 20), $history);
        }

        // Target API URL from config
        $apiUrl = rtrim((string) config('services.predictor.url', 'http://127.0.0.1:8000'), '/') . '/predict';
        $apiKey = (string) config('services.predictor.api_key', '');

        try {
            $http = Http::timeout(35);
            if ($apiKey !== '') {
                $http = $http->withHeaders(['X-Internal-API-Key' => $apiKey]);
            }

            // Call FastAPI prediction engine (increased timeout to 35 seconds to accommodate free tier cold-starts)
            $response = $http->post($apiUrl, [
                'sku_id' => $product->sku,
                'sales_history' => array_map('floatval', $history),
                'price' => (float) $product->price,
                'elasticity' => (float) $product->elasticity,
                'price_change_percent' => (float) ($validated['price_change_percent'] ?? 0.0),
                'lead_time_days' => (int) $product->lead_time_days,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                // Update product stats with latest ML calculations
                $product->update([
                    'safety_stock' => (int) $data['safety_stock'],
                    'wmape' => (float) $data['wmape'],
                ]);

                return response()->json([
                    'status' => 'success',
                    'product' => $product,
                    'forecast' => $data['forecast'],
                    'safety_stock' => $data['safety_stock'],
                    'reorder_point' => $data['reorder_point'],
                    'wmape' => $data['wmape'],
                    'message' => 'Forecast retrieved from LightGBM engine.',
                ]);
            }

            Log::warning('Forecast predictor returned non-success status', [
                'product_id' => $product->id,
                'status' => $response->status(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to resolve forecast from prediction engine.',
            ], 502);
        } catch (\Exception $e) {
            Log::error('Forecast prediction service exception', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Forecasting service is temporarily unavailable.',
            ], 503);
        }
    }

    /**
     * Store a new product in the system.
     */
    public function store(Request $request): JsonResponse
    {
        $tenantId = app(TenantManager::class)->getTenantIdOrFail();
        $scopedSupplierRule = Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId);

        // Check if bulk array is provided
        if ($request->has('products') && is_array($request->input('products'))) {
            $validated = $request->validate([
                'products' => 'required|array|min:1|max:500',
                'products.*.sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-\/\s]+$/'],
                'products.*.name' => 'required|string|max:255',
                'products.*.category' => 'required|string|max:100',
                'products.*.price' => 'required|numeric|min:0.01',
                'products.*.current_stock' => 'required|integer|min:0',
                'products.*.safety_stock' => 'required|integer|min:0',
                'products.*.max_stock' => 'required|integer|min:1',
                'products.*.reorder_qty' => 'required|integer|min:1',
                'products.*.lead_time_days' => 'required|integer|min:1|max:365',
                'products.*.supplier_id' => ['required', $scopedSupplierRule],
                'products.*.elasticity' => 'nullable|numeric|between:-20,20',
            ]);

            $created = [];

            DB::beginTransaction();
            try {
                foreach ($validated['products'] as $prod) {
                    if (!isset($prod['elasticity'])) {
                        $prod['elasticity'] = -1.2;
                    }
                    $prod['tenant_id'] = $tenantId;

                    // Query existing product by SKU inside tenant scope
                    $existing = Product::where('sku', $prod['sku'])->first();
                    if ($existing) {
                        $existing->increment('current_stock', $prod['current_stock']);
                        $existing->update([
                            'name' => $prod['name'],
                            'category' => $prod['category'],
                            'price' => $prod['price'],
                            'safety_stock' => $prod['safety_stock'],
                            'max_stock' => $prod['max_stock'],
                            'reorder_qty' => $prod['reorder_qty'],
                            'lead_time_days' => $prod['lead_time_days'],
                            'supplier_id' => $prod['supplier_id'],
                            'elasticity' => $prod['elasticity'],
                        ]);
                        $created[] = $existing->load('supplier');
                    } else {
                        $product = Product::create($prod);
                        $created[] = $product->load('supplier');
                    }
                }
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Batch product creation failed', [
                    'tenant_id' => $tenantId,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Batch creation failed.',
                ], 500);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Batch product list registered successfully.',
                'data' => $created,
            ], 201);
        }

        // Single product logic
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-\/\s]+$/'],
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'price' => 'required|numeric|min:0.01',
            'current_stock' => 'required|integer|min:0',
            'safety_stock' => 'required|integer|min:0',
            'max_stock' => 'required|integer|min:1',
            'reorder_qty' => 'required|integer|min:1',
            'lead_time_days' => 'required|integer|min:1|max:365',
            'supplier_id' => ['required', $scopedSupplierRule],
            'elasticity' => 'nullable|numeric|between:-20,20',
        ]);

        if (!isset($validated['elasticity'])) {
            $validated['elasticity'] = -1.2;
        }

        $validated['tenant_id'] = $tenantId;

        // Query existing product by SKU inside tenant scope
        $existing = Product::where('sku', $validated['sku'])->first();
        if ($existing) {
            $existing->increment('current_stock', $validated['current_stock']);
            $existing->update([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'price' => $validated['price'],
                'safety_stock' => $validated['safety_stock'],
                'max_stock' => $validated['max_stock'],
                'reorder_qty' => $validated['reorder_qty'],
                'lead_time_days' => $validated['lead_time_days'],
                'supplier_id' => $validated['supplier_id'],
                'elasticity' => $validated['elasticity'],
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Product stock replenished and catalog details updated.',
                'data' => $existing->load('supplier'),
            ], 200);
        }

        $product = Product::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Product added to POS catalog successfully.',
            'data' => $product->load('supplier'),
        ], 201);
    }

    /**
     * Replenish/Restock an existing product.
     */
    public function replenish(Request $request, string $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $product->increment('current_stock', $validated['quantity']);

        return response()->json([
            'status' => 'success',
            'message' => 'Product stock replenished successfully.',
            'data' => $product->load('supplier'),
        ]);
    }

    /**
     * Update product retail price.
     */
    public function updatePrice(Request $request, string $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'price' => 'required|numeric|min:0.01',
        ]);

        $product->update([
            'price' => $validated['price'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Product price updated successfully.',
            'data' => $product,
        ]);
    }

    /**
     * Update product safety stock threshold.
     */
    public function updateSafetyStock(Request $request, string $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'safety_stock' => 'required|integer|min:0',
        ]);

        $product->update([
            'safety_stock' => $validated['safety_stock'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Product safety stock threshold updated successfully.',
            'data' => $product,
        ]);
    }
}
