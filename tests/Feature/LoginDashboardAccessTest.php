<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginDashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function accounts(): array
    {
        return [
            'master admin main branch' => ['master_admin', 1],
            'admin main branch' => ['admin', 1],
            'cashier main branch' => ['cashier', 1],
            'master admin other branch' => ['master_admin', 2],
            'admin other branch' => ['admin', 2],
            'cashier other branch' => ['cashier', 2],
        ];
    }

    #[DataProvider('accounts')]
    public function test_login_opens_dashboard_for_each_account_and_branch(string $role, int $branchId): void
    {
        $this->withoutVite();
        DB::table('branches')->insert(['id' => 2, 'name' => 'Cabang Kedua']);
        $user = User::factory()->create(['role' => $role, 'branch_id' => $branchId]);

        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user.role', $role)
            ->where('auth.user.branch_id', $branchId)
            ->where('auth.user.branch', $branchId === 1 ? 'Cabang Utama' : 'Cabang Kedua')
            ->has('auth.user.branches', $role === 'master_admin' ? 2 : 0));

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
