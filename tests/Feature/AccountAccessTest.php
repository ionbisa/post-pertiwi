<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_master_admin_can_add_accounts(): void
    {
        $account = [
            'name' => 'Kasir baru',
            'email' => 'new@example.test',
            'role' => 'cashier',
            'password' => 'example-password',
            'password_confirmation' => 'example-password',
        ];

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/akun')->assertForbidden();
        $this->post('/akun', $account)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'master_admin']))
            ->post('/akun', $account)->assertRedirect()->assertSessionHasNoErrors();

        $created = User::where('email', $account['email'])->sole();
        $this->assertSame('cashier', $created->role);
        $this->assertTrue(Hash::check($account['password'], $created->password));
    }

    public function test_cashier_with_active_shift_cannot_manage_catalog_members_or_receive_stock(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'cashier']))
            ->withSession(['cashier_shift' => 'pagi']);
        $this->postJson('/produk')->assertForbidden();
        $this->postJson('/member')->assertForbidden();
        $this->postJson('/transaksi', ['type' => 'receipt'])->assertForbidden();
        $this->postJson('/transaksi', ['type' => 'retail_sale'])->assertUnprocessable();
    }
}
