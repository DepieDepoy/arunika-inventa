<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tabel Users (DataTables server side): pencarian & pengurutan nama / NIK. */
class UserTableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->withoutMiddleware([\App\Http\Middleware\CheckSubscriptionAccess::class, \App\Http\Middleware\CheckSubscriptionActive::class]);

        $code = 'TUT' . Str::upper(Str::random(6));
        $companyId = DB::table('companies')->insertGetId(['company_name' => 'PT ' . $code, 'company_code' => $code, 'status' => 1, 'subscription_plan' => 'free', 'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('roles')->insertGetId(['company_id' => $companyId, 'role_name' => 'Administrator', 'role_code' => 'administrator', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $make = fn (string $name, string $nik) => User::factory()->create(['company_id' => $companyId, 'role_id' => $roleId, 'name' => $name, 'nik' => $nik, 'phone' => '0812' . random_int(1000000, 9999999)]);
        $this->admin = $make('Zaki Admin', '300');
        $make('Andi Pratama', '200');
        $make('Budi Santoso', '100');
    }

    private function fetch(array $params): array
    {
        $columns = [];
        foreach (['DT_RowIndex', 'name', 'nik', 'email', 'phone', 'company_name', 'role_name', 'status', 'action'] as $i => $data) {
            $name = ['name' => 'users.name', 'nik' => 'users.nik', 'email' => 'users.email', 'phone' => 'users.phone', 'company_name' => 'companies.company_name', 'role_name' => 'roles.role_name'][$data] ?? $data;
            $columns[] = ['data' => $data, 'name' => $name, 'searchable' => in_array($data, ['DT_RowIndex', 'action'], true) ? 'false' : 'true', 'orderable' => in_array($data, ['DT_RowIndex', 'status', 'action'], true) ? 'false' : 'true', 'search' => ['value' => '', 'regex' => 'false']];
        }

        return $this->actingAs($this->admin)->getJson(route('users.data', $params + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false']]))
            ->assertOk()->json();
    }

    private function names(array $json): array
    {
        return array_map(fn ($row) => trim(strip_tags($row['name'])), $json['data']);
    }

    public function test_search_does_not_error(): void
    {
        $json = $this->fetch(['search' => ['value' => 'budi', 'regex' => 'false']]);
        $this->assertSame(['Budi Santoso'], $this->names($json));

        // Cari nama role / perusahaan juga aman.
        $this->assertCount(3, $this->fetch(['search' => ['value' => 'Administrator', 'regex' => 'false']])['data']);
    }

    public function test_sort_by_name_and_nik(): void
    {
        $this->assertSame(['Andi Pratama', 'Budi Santoso', 'Zaki Admin'], $this->names($this->fetch(['order' => [['column' => 1, 'dir' => 'asc']]])));
        $this->assertSame(['Zaki Admin', 'Budi Santoso', 'Andi Pratama'], $this->names($this->fetch(['order' => [['column' => 1, 'dir' => 'desc']]])));
        $this->assertSame(['Budi Santoso', 'Andi Pratama', 'Zaki Admin'], $this->names($this->fetch(['order' => [['column' => 2, 'dir' => 'asc']]])));
    }
}
