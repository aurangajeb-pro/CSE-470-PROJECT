<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\User;
use Tests\TestCase;

class FoundationRegressionTest extends TestCase
{
    public function test_registration_login_and_logout_still_reach_the_dashboard(): void
    {
        $this->withoutVite();
        $credentials = ['email' => 'foundation-buyer@example.test', 'password' => 'test-password'];

        $this->get(route('register'))->assertOk();
        $this->post(route('register.submit'), $credentials + [
            'name' => 'Foundation Buyer',
            'password_confirmation' => $credentials['password'],
            'roles' => [RoleName::BulkBuyer->value],
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', $credentials['email'])->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole(RoleName::BulkBuyer));
        $this->get(route('dashboard'))->assertOk()->assertSee('Welcome, Foundation Buyer');
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk();
        $this->post(route('login.submit'), $credentials)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_cannot_assign_the_admin_role(): void
    {
        $this->from(route('register'))->post(route('register.submit'), [
            'name' => 'New User',
            'email' => 'foundation-admin@example.test',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
            'roles' => [RoleName::Admin->value],
        ])->assertRedirect(route('register'))->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['email' => 'foundation-admin@example.test']);
        $this->assertGuest();
    }
}
