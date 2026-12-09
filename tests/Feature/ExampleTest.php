<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_cashier_login(): void
    {
        $response = $this->get('/');
        $response->assertRedirect('/login');
    }

    public function test_guests_cannot_bypass_login_via_tenant_query_param(): void
    {
        Tenant::create([
            'id' => 'tenant_001',
            'name' => 'Global Goods',
            'subscription_tier' => 'premium',
            'status' => 'active',
        ]);

        $response = $this->get('/?tenant_id=tenant_001');
        $response->assertRedirect('/login');
    }

    public function test_cashier_login_page_renders_successfully(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_authenticated_cashier_can_access_dashboard(): void
    {
        Tenant::create([
            'id' => 'tenant_001',
            'name' => 'Global Goods',
            'subscription_tier' => 'premium',
            'status' => 'active',
        ]);

        $response = $this->withSession([
            'tenant_id' => 'tenant_001',
            'user_id' => 1,
            'user_role' => 'cashier',
        ])->get('/');
        $response->assertStatus(200);
    }

    public function test_guests_are_redirected_to_admin_login(): void
    {
        $response = $this->get('/saas-admin');
        $response->assertRedirect('/saas-admin/login');
    }

    public function test_admin_login_page_renders_successfully(): void
    {
        $response = $this->get('/saas-admin/login');
        $response->assertStatus(200);
    }

    public function test_authenticated_admin_can_access_console(): void
    {
        $response = $this->withSession(['admin_logged_in' => true])->get('/saas-admin');
        $response->assertStatus(200);
    }
}
