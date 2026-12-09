<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\RegisterShift;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private Tenant $suspendedTenant;
    private Supplier $supplierA;
    private Supplier $supplierB;
    private Product $productA;
    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'id' => 'tenant_a',
            'name' => 'Tenant A Store',
            'subscription_tier' => 'premium',
            'status' => 'active',
            'tax_rate' => 8.0,
        ]);

        $this->tenantB = Tenant::create([
            'id' => 'tenant_b',
            'name' => 'Tenant B Store',
            'subscription_tier' => 'premium',
            'status' => 'active',
            'tax_rate' => 12.0,
        ]);

        $this->suspendedTenant = Tenant::create([
            'id' => 'tenant_suspended',
            'name' => 'Suspended Store',
            'subscription_tier' => 'premium',
            'status' => 'suspended',
        ]);

        $tm = app(TenantManager::class);
        $tm->setTenantId('tenant_a');
        $this->supplierA = Supplier::create(['name' => 'Supplier A', 'email' => 'a@example.com']);
        $this->productA = Product::create([
            'sku' => 'SKU-A-001',
            'name' => 'Product A',
            'category' => 'Grains',
            'price' => 10.00,
            'current_stock' => 50,
            'safety_stock' => 10,
            'max_stock' => 100,
            'reorder_qty' => 25,
            'lead_time_days' => 3,
            'supplier_id' => $this->supplierA->id,
        ]);

        $tm->setTenantId('tenant_b');
        $this->supplierB = Supplier::create(['name' => 'Supplier B', 'email' => 'b@example.com']);
        $this->productB = Product::create([
            'sku' => 'SKU-B-001',
            'name' => 'Product B',
            'category' => 'Grains',
            'price' => 20.00,
            'current_stock' => 60,
            'safety_stock' => 15,
            'max_stock' => 150,
            'reorder_qty' => 30,
            'lead_time_days' => 4,
            'supplier_id' => $this->supplierB->id,
        ]);

        $tm->clear();
    }

    public function test_unauthenticated_api_requests_return_401(): void
    {
        $this->getJson('/api/products')->assertStatus(401);
        $this->getJson('/api/tenants')->assertStatus(401);
        $this->withHeaders(['X-Tenant-ID' => 'tenant_a'])->getJson('/api/products')->assertStatus(401);
    }

    public function test_tenant_operator_cannot_access_saas_admin_endpoints(): void
    {
        $this->withSession([
            'tenant_id' => 'tenant_a',
            'user_id' => 1,
            'user_role' => 'owner',
        ])->getJson('/api/tenants')->assertStatus(403);
    }

    public function test_cashier_cannot_access_owner_only_endpoints_but_can_use_pos(): void
    {
        $session = [
            'tenant_id' => 'tenant_a',
            'user_id' => 2,
            'user_role' => 'cashier',
        ];

        $this->withSession($session)
            ->putJson("/api/products/{$this->productA->id}/price", ['price' => 1.00])
            ->assertStatus(403);

        $this->withSession($session)
            ->postJson('/api/suppliers', ['name' => 'Rogue Supplier'])
            ->assertStatus(403);

        $this->withSession($session)
            ->postJson('/api/purchase-orders', [
                'product_id' => $this->productA->id,
                'supplier_id' => $this->supplierA->id,
                'quantity' => 10,
                'message_body' => 'test',
            ])
            ->assertStatus(403);

        // Cashier CAN access POS endpoints
        $this->withSession($session)->getJson('/api/products')->assertStatus(200);
        $this->withSession($session)
            ->postJson('/api/shifts/open', ['opening_float' => 100])
            ->assertStatus(200);
        $this->withSession($session)
            ->postJson('/api/products/ingest', [
                'transactions' => [[
                    'sku' => 'SKU-A-001',
                    'quantity' => 1,
                    'price_sold' => 10.00,
                    'transaction_date' => '2026-07-10 10:00:00',
                ]],
            ])
            ->assertStatus(200);
    }

    public function test_cross_tenant_header_mismatch_returns_403(): void
    {
        $this->withSession([
            'tenant_id' => 'tenant_a',
            'user_id' => 1,
            'user_role' => 'owner',
        ])->withHeaders(['X-Tenant-ID' => 'tenant_b'])
            ->getJson('/api/products')
            ->assertStatus(403);
    }

    public function test_suspended_tenant_is_blocked(): void
    {
        $this->withSession([
            'tenant_id' => 'tenant_suspended',
            'user_id' => 1,
            'user_role' => 'owner',
        ])->getJson('/api/products')
            ->assertStatus(403);
    }

    public function test_cross_tenant_idor_foreign_references_are_blocked(): void
    {
        $tm = app(TenantManager::class);
        $tm->setTenantId('tenant_b');
        $shiftB = RegisterShift::create([
            'id' => (string) Str::uuid(),
            'opened_at' => now(),
            'opening_float' => 100,
            'status' => 'open',
        ]);
        $tm->clear();

        $ownerA = [
            'tenant_id' => 'tenant_a',
            'user_id' => 1,
            'user_role' => 'owner',
        ];

        // Foreign supplier_id on product creation
        $this->withSession($ownerA)->postJson('/api/products', [
            'sku' => 'SKU-CROSS-1',
            'name' => 'Cross Tenant Item',
            'category' => 'Grains',
            'price' => 10.00,
            'current_stock' => 10,
            'safety_stock' => 5,
            'max_stock' => 50,
            'reorder_qty' => 10,
            'lead_time_days' => 2,
            'supplier_id' => $this->supplierB->id,
        ])->assertStatus(422);

        // Foreign product_id / supplier_id on PO dispatch
        $this->withSession($ownerA)->postJson('/api/purchase-orders', [
            'product_id' => $this->productB->id,
            'supplier_id' => $this->supplierA->id,
            'quantity' => 10,
            'message_body' => 'Cross-tenant PO attempt',
        ])->assertStatus(422);

        $this->withSession($ownerA)->postJson('/api/purchase-orders', [
            'product_id' => $this->productA->id,
            'supplier_id' => $this->supplierB->id,
            'quantity' => 10,
            'message_body' => 'Cross-tenant PO attempt',
        ])->assertStatus(422);

        // Foreign shift_id on POS ingest
        $this->withSession($ownerA)->postJson('/api/products/ingest', [
            'shift_id' => $shiftB->id,
            'transactions' => [[
                'sku' => 'SKU-A-001',
                'quantity' => 1,
                'price_sold' => 10.00,
                'transaction_date' => '2026-07-10 10:00:00',
            ]],
        ])->assertStatus(422);

        // Foreign product ID on price update returns 404 due to TenantScope
        $this->withSession($ownerA)
            ->putJson("/api/products/{$this->productB->id}/price", ['price' => 1.00])
            ->assertStatus(404);
    }

    public function test_belongs_to_tenant_forces_active_tenant_and_blocks_reassignment(): void
    {
        $tm = app(TenantManager::class);
        $tm->setTenantId('tenant_a');

        $product = Product::create([
            'tenant_id' => 'tenant_b', // Attempted mass-assignment spoof
            'sku' => 'SKU-SPOOF-1',
            'name' => 'Spoof Test',
            'category' => 'Grains',
            'price' => 5.00,
            'current_stock' => 10,
            'safety_stock' => 2,
            'max_stock' => 50,
            'reorder_qty' => 10,
            'lead_time_days' => 2,
            'supplier_id' => $this->supplierA->id,
        ]);

        $this->assertEquals('tenant_a', $product->tenant_id);

        $this->expectException(\LogicException::class);
        $product->update(['tenant_id' => 'tenant_b']);
    }

    public function test_current_tenant_settings_endpoint_returns_active_tenant_only(): void
    {
        $response = $this->withSession([
            'tenant_id' => 'tenant_a',
            'user_id' => 1,
            'user_role' => 'cashier',
        ])->getJson('/api/tenant/settings');

        $response->assertStatus(200)
            ->assertJsonPath('data.id', 'tenant_a')
            ->assertJsonPath('data.tax_rate', 8);
    }

    public function test_sku_validation_rejects_xss_payloads(): void
    {
        $this->withSession([
            'tenant_id' => 'tenant_a',
            'user_id' => 1,
            'user_role' => 'owner',
        ])->postJson('/api/products', [
            'sku' => '<script>alert(1)</script>',
            'name' => 'XSS Product',
            'category' => 'Grains',
            'price' => 10.00,
            'current_stock' => 10,
            'safety_stock' => 5,
            'max_stock' => 50,
            'reorder_qty' => 10,
            'lead_time_days' => 2,
            'supplier_id' => $this->supplierA->id,
        ])->assertStatus(422);
    }

    public function test_saas_admin_login_verifies_configured_hash_and_throttles(): void
    {
        Config::set('auth.admin.username', 'superadmin');
        Config::set('auth.admin.password_hash', Hash::make('Str0ng!Pass#2026'));

        // Default credentials must fail without leaking credential hints
        $fail = $this->post('/saas-admin/login', [
            'username' => 'admin',
            'password' => 'admin123',
        ]);
        $fail->assertSessionHasErrors('username');

        // Valid configured credentials succeed
        $ok = $this->post('/saas-admin/login', [
            'username' => 'superadmin',
            'password' => 'Str0ng!Pass#2026',
        ]);
        $ok->assertRedirect('/saas-admin');
        $this->assertTrue(session('admin_logged_in'));

        // POST logout works and GET logout is disallowed
        $this->get('/logout')->assertStatus(405);
        $this->post('/saas-admin/logout')->assertRedirect('/saas-admin/login');
        $this->assertNull(session('admin_logged_in'));

        // Rate limit triggers after 5 failed attempts
        for ($i = 0; $i < 5; $i++) {
            $this->post('/saas-admin/login', [
                'username' => 'brute_user',
                'password' => 'wrong',
            ])->assertStatus(302);
        }

        $this->post('/saas-admin/login', [
            'username' => 'brute_user',
            'password' => 'wrong',
        ])->assertStatus(429);
    }

    public function test_security_headers_are_present_on_responses(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_queue_hooks_propagate_and_clear_tenant_context(): void
    {
        $tm = app(TenantManager::class);
        $tm->setTenantId('tenant_a');

        $mockJob = new class {
            public function payload(): array
            {
                return ['tenant_id' => 'tenant_b'];
            }
        };

        event(new JobProcessing('sync', $mockJob));
        $this->assertEquals('tenant_b', $tm->getTenantId());

        $tm->clear();
        $this->assertFalse($tm->hasTenant());
    }
}
