<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        //
       /* $this->call([
            RoleSeeder::class,
            CompanySeeder::class,
            UserSeeder::class,
        ]);*/
        $this->call([
            PermissionSeeder::class,
            PlanSeeder::class,
            AiProviderSeeder::class,
            StorageAddonRateSeeder::class,
            // Contoh checklist AC & Mobil untuk perusahaan paket Enterprise (tidak menduplikasi).
            ChecklistTemplateSeeder::class,
            // Akun backoffice pertama dari BACKOFFICE_ADMIN_* di .env (dilewati bila email kosong).
            BackofficeAdminSeeder::class,
        ]);
    }
}
