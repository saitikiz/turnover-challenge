<?php

namespace Tests\Feature;

use App\Models\BcCasinoTurnover;
use App\Models\BcSportTurnover;
use App\Models\BcTotalTurnover;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::find(1);
    }

    private function userWithRole(int $roleId): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$roleId]);

        return $user;
    }

    public static function resources(): array
    {
        return [
            'permissions' => ['permissions'],
            'roles' => ['roles'],
            'users' => ['users'],
            'departments' => ['departments'],
        ];
    }

    #[DataProvider('resources')]
    public function test_guest_is_redirected_to_login(string $resource): void
    {
        $this->get("/admin/$resource")->assertRedirect(route('login'));
    }

    #[DataProvider('resources')]
    public function test_admin_can_open_every_page(string $resource): void
    {
        $department = Department::create(['name' => 'Head office']);
        $id = $resource === 'departments' ? $department->id : 1;
        $this->actingAs($this->admin());

        foreach (['', '/create', "/$id", "/$id/edit"] as $path) {
            $this->get("/admin/$resource$path")->assertOk();
        }
    }

    public function test_user_role_only_reaches_departments(): void
    {
        Department::create(['name' => 'Head office']);
        $this->actingAs($this->userWithRole(2));

        foreach (['permissions', 'roles', 'users'] as $resource) {
            foreach (['', '/create', '/1', '/1/edit'] as $path) {
                $this->get("/admin/$resource$path")->assertForbidden();
            }
            $this->delete("/admin/$resource/1")->assertForbidden();
            $this->delete("/admin/$resource/destroy", ['ids' => [1]])->assertForbidden();
        }

        $this->post('/admin/users', [])->assertForbidden();
        $this->put('/admin/roles/2', [])->assertForbidden();
        $this->get('/admin/departments')->assertOk();
    }

    public function test_user_without_role_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/departments')->assertForbidden();
    }

    public function test_permission_change_on_role_takes_effect(): void
    {
        $user = $this->userWithRole(2);
        $this->actingAs($user)->get('/admin/users')->assertForbidden();

        Role::find(2)->permissions()->attach(Permission::where('title', 'user_access')->value('id'));

        $this->get('/admin/users')->assertOk();
    }

    public function test_permission_crud(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/permissions', ['title' => 'report_access'])->assertRedirect(route('admin.permissions.index'));
        $permission = Permission::where('title', 'report_access')->firstOrFail();

        $this->put("/admin/permissions/$permission->id", ['title' => 'report_show'])->assertSessionHasNoErrors();
        $this->assertSame('report_show', $permission->fresh()->title);

        $this->delete("/admin/permissions/$permission->id")->assertRedirect();
        $this->assertSoftDeleted($permission);
    }

    public function test_role_crud(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/roles', ['title' => 'Editor', 'permissions' => [17, 21]])->assertRedirect(route('admin.roles.index'));
        $role = Role::where('title', 'Editor')->firstOrFail();
        $this->assertEqualsCanonicalizing([17, 21], $role->permissions->modelKeys());

        $this->put("/admin/roles/$role->id", ['title' => 'Viewer', 'permissions' => [21]])->assertSessionHasNoErrors();
        $this->assertSame([21], $role->fresh()->permissions->modelKeys());

        $this->delete("/admin/roles/$role->id")->assertRedirect();
        $this->assertSoftDeleted($role);
    }

    public function test_user_crud(): void
    {
        $this->actingAs($this->admin());
        $data = ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret-pass', 'roles' => [2]];

        $this->post('/admin/users', $data)->assertRedirect(route('admin.users.index'));
        $user = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-pass', $user->password));
        $this->assertSame([2], $user->roles->modelKeys());
        $this->get('/admin/users/create')->assertDontSee('department_id');
        $this->assertFalse(Schema::hasColumn('users', 'department_id'));

        $this->post('/admin/users', $data)->assertSessionHasErrors('email');

        // An empty password on the edit form keeps the current one.
        $this->put("/admin/users/$user->id", ['name' => 'Ada L', 'password' => '', 'roles' => [1]] + $data)->assertSessionHasNoErrors();
        $user = $user->fresh();
        $this->assertSame('Ada L', $user->name);
        $this->assertTrue(Hash::check('secret-pass', $user->password));
        $this->assertTrue($user->is_admin);

        $this->delete("/admin/users/$user->id")->assertRedirect();
        $this->assertSoftDeleted($user);
    }

    public function test_department_crud(): void
    {
        $this->actingAs($this->admin());
        $root = Department::create(['name' => 'Head office']);

        $this->post('/admin/departments', ['name' => 'Sales', 'parent_id' => $root->id])->assertRedirect(route('admin.departments.index'));
        $child = Department::where('name', 'Sales')->firstOrFail();
        $this->assertTrue($child->parent->is($root));

        $this->put("/admin/departments/$child->id", ['name' => 'Marketing', 'parent_id' => $root->id])->assertSessionHasNoErrors();
        $this->get("/admin/departments/$root->id")->assertOk()->assertSee('Marketing');

        $this->delete("/admin/departments/$child->id")->assertRedirect();
        $this->assertSoftDeleted($child);
    }

    public function test_mass_destroy(): void
    {
        $this->actingAs($this->admin());

        $targets = [
            'permissions' => Permission::create(['title' => 'temporary']),
            'roles' => Role::create(['title' => 'Temporary']),
            'users' => User::factory()->create(),
            'departments' => Department::create(['name' => 'Temporary']),
        ];

        foreach ($targets as $resource => $model) {
            $this->delete("/admin/$resource/destroy", ['ids' => [$model->id]])->assertNoContent();
            $this->assertSoftDeleted($model);
        }
    }

    public function test_turnovers_page_shows_total_casino_and_sport_tabs(): void
    {
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'casinolow', 'turnover' => 5]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 2, 'username' => 'casinohigh', 'turnover' => 1234.5]);
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 3, 'username' => 'sportonly', 'turnover' => 77]);

        $this->actingAs($this->admin())->get('/admin/bc-turnovers')->assertOk()
            ->assertSeeInOrder(['nav-link active" id="tab-total"', 'id="tab-casino"', 'id="tab-sport"'], false)
            ->assertSeeInOrder([
                'id="pane-total"', 'casinohigh', '1,234.50', 'sportonly', 'casinolow',
                'id="pane-casino"', 'casinohigh', 'casinolow',
                'id="pane-sport"', 'sportonly',
            ], false);
    }

    public function test_turnover_tabs_follow_permissions(): void
    {
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'casinouser', 'turnover' => 5]);
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 3, 'username' => 'sportuser', 'turnover' => 77]);

        $user = $this->userWithRole(2);
        $this->actingAs($user)->get('/admin/bc-turnovers')->assertForbidden();

        Role::findOrFail(2)->permissions()->attach(Permission::where('title', 'bc_sport_turnover_access')->value('id'));
        $this->actingAs($user->fresh())->get('/admin/bc-turnovers')->assertOk()
            ->assertSee('nav-link active" id="tab-sport"', false)->assertSee('sportuser')
            ->assertDontSee('casinouser')->assertDontSee('id="tab-total"', false);
    }

    public function test_total_turnovers_list_every_player_once_with_both_sums(): void
    {
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 1, 'username' => 'casinoonly', 'turnover' => 100]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 2, 'username' => 'both', 'turnover' => 60.25]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 3, 'username' => 'sportdeleted', 'turnover' => 7]);
        BcCasinoTurnover::create(['event_id' => 1, 'player_id' => 4, 'username' => 'casinodeleted', 'turnover' => 9])->delete();
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 2, 'turnover' => 50.5]);
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 3, 'turnover' => 500])->delete();
        BcSportTurnover::create(['event_id' => 1, 'player_id' => 5, 'username' => 'sportonly', 'turnover' => 900]);

        $this->assertSame(
            [5 => '900.00', 2 => '110.75', 1 => '100.00', 3 => '7.00'],
            BcTotalTurnover::orderByDesc('turnover')->get()->pluck('turnover', 'player_id')->all(),
        );
        $this->actingAs($this->admin())->get('/admin/bc-turnovers')
            ->assertOk()->assertSeeInOrder(['sportonly', '0.00', '900.00', 'both', '60.25', '50.50', '110.75', 'casinoonly', '100.00']);
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/v1/departments')->assertUnauthorized();
    }
}
