<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class SenoModuleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'pgsql' ||
            config('database.connections.pgsql.database') !== 'cave_test') {
            throw new \RuntimeException('Gunakan database cave_test.');
        }
    }

    public function test_user_role_relationship(): void
    {
        foreach (['owner', 'cashier', 'warehouse', 'customer'] as $role) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();

            $this->assertEquals($role, $user->role->nama);
            $this->assertTrue($user->role->daftarUser->contains($user));
        }
    }

    public function test_password_is_hidden(): void
    {
        $user = User::where('email', 'owner@cave.test')->firstOrFail();

        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_inactive_user_cannot_access_master_data(): void
    {
        $user = User::where('email', 'owner@cave.test')->firstOrFail();
        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->getJson('/data/menu')
            ->assertForbidden();
    }

    public function test_account_seeder_is_idempotent(): void
    {
        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('users', 4);

        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('users', 4);

        foreach (['owner', 'cashier', 'warehouse', 'customer'] as $role) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();

            $this->assertTrue($user->is_active);
            $this->assertEquals($role, $user->role->nama);
            $this->assertTrue(
                \Illuminate\Support\Facades\Hash::check('Cave12345!', $user->password)
            );
        }
    }

    public function test_login_and_logout(): void
    {
        $this->postJson('/data/login', [
            'email' => 'owner@cave.test',
            'password' => 'Cave12345!'
        ])->assertOk()
          ->assertJsonPath('redirect', '/cafe/owner/dashboard');

        $this->assertAuthenticated();
        $this->postJson('/data/logout')->assertOk();
        $this->assertGuest();
    }

    public function test_invalid_login_is_rejected(): void
    {
        $this->postJson('/data/login', [
            'email' => 'invalid-email',
            'password' => 'Cave12345!'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('email');

        $this->postJson('/data/login', [
            'email' => 'owner@cave.test',
            'password' => 'wrongpassword'
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_registration_assigns_customer_role(): void
    {
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();

        $this->postJson('/data/register', [
            'name' => 'Customer Test',
            'email' => 'newcustomer@cave.test',
            'password' => 'Test12345!',
            'confirm' => 'Test12345!',
            'role_id' => $owner->role_id
        ])->assertOk()
          ->assertJsonPath('redirect', '/cafe/customer/home');

        $user = User::where('email', 'newcustomer@cave.test')->firstOrFail();

        $this->assertEquals('customer', $user->role->nama);
        $this->assertAuthenticatedAs($user);
    }

    public function test_role_page_access_matrix(): void
    {
        $pages = [
            'owner' => 'dashboard',
            'warehouse' => 'dashboard',
            'cashier' => 'dashboard',
            'customer' => 'home'
        ];

        foreach ($pages as $role => $page) {
            $this->get('/cafe/'.$role.'/'.$page)
                ->assertRedirect('/cafe/guest/login');
        }

        foreach ($pages as $role => $page) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();
            $this->actingAs($user);

            foreach ($pages as $target => $targetPage) {
                $this->get('/cafe/'.$target.'/'.$targetPage)
                    ->assertStatus($role === $target ? 200 : 403);
            }
        }
    }

    public function test_role_api_access_matrix(): void
    {
        $endpoints = [
            '/data/menu' => 'owner',
            '/data/category' => 'owner',
            '/data/report' => 'owner',
            '/data/ingredient' => 'warehouse',
            '/data/unit' => 'warehouse',
            '/data/vendor' => 'warehouse'
        ];

        foreach ($endpoints as $url => $allowed) {
            $this->getJson($url)->assertUnauthorized();
        }

        foreach (['owner', 'warehouse', 'cashier', 'customer'] as $role) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();
            $this->actingAs($user);

            foreach ($endpoints as $url => $allowed) {
                $this->getJson($url)
                    ->assertStatus($role === $allowed ? 200 : 403);
            }
        }
    }

    public function test_profile_updates_own_account(): void
    {
        $user = User::where('email', 'customer@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();

        $this->actingAs($user)->postJson('/data/profile', [
            'name' => 'Customer Updated',
            'email' => 'updated@cave.test',
            'role_id' => $owner->role_id
        ])->assertOk();

        $this->assertEquals('Customer Updated', $user->fresh()->name);
        $this->assertEquals('updated@cave.test', $user->fresh()->email);
        $this->assertEquals('customer', $user->fresh()->role->nama);
        $this->assertEquals($owner->name, $owner->fresh()->name);
    }

    public function test_duplicate_profile_email_is_rejected(): void
    {
        $user = User::where('email', 'customer@cave.test')->firstOrFail();

        $this->actingAs($user)->postJson('/data/profile', [
            'name' => $user->name,
            'email' => 'owner@cave.test'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('email');

        $this->assertEquals('customer@cave.test', $user->fresh()->email);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::where('email', 'customer@cave.test')->firstOrFail();
        $this->actingAs($user);

        $this->postJson('/data/password', [
            'current' => 'WrongPassword',
            'password' => 'NewPassword123!',
            'confirm' => 'NewPassword123!'
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('current');

        $this->assertEquals($user->password, $user->fresh()->password);

        $this->postJson('/data/password', [
            'current' => 'Cave12345!',
            'password' => 'NewPassword123!',
            'confirm' => 'NewPassword123!'
        ])->assertOk();

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check(
                'NewPassword123!', $user->fresh()->password
            )
        );
    }

    public function test_owner_can_manage_staff_accounts(): void
    {
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();

        $data = [
            'name' => 'Staff Test',
            'email' => 'stafftest@cave.test',
            'role' => 'cashier',
            'active' => '1',
            'password' => 'Staff12345!'
        ];

        $this->actingAs($owner)
            ->postJson('/data/action/staff', $data)
            ->assertOk();

        $staff = User::where('email', $data['email'])->firstOrFail();

        $this->assertTrue($staff->is_active);
        $this->assertEquals('cashier', $staff->role->nama);
        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check(
                $data['password'], $staff->password
            )
        );

        $data['id'] = $staff->id;
        $data['active'] = '0';
        unset($data['password']);

        $this->postJson('/data/action/staff', $data)->assertOk();

        $this->assertFalse($staff->fresh()->is_active);

        $this->actingAs($staff->fresh())
            ->getJson('/data/state')
            ->assertForbidden();
    }

    public function test_staff_management_is_restricted(): void
    {
        $data = [
            'name' => 'Unauthorized Staff',
            'email' => 'unauthorized@cave.test',
            'role' => 'cashier',
            'active' => '1',
            'password' => 'Staff12345!'
        ];

        foreach (['customer', 'cashier', 'warehouse'] as $role) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();

            $this->actingAs($user)
                ->postJson('/data/action/staff', $data)
                ->assertForbidden();
        }

        $this->assertDatabaseMissing('users', [
            'email' => $data['email']
        ]);

        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $data['id'] = $owner->id;
        $data['email'] = $owner->email;

        $this->actingAs($owner)
            ->postJson('/data/action/staff', $data)
            ->assertUnprocessable();

        $this->assertEquals('owner', $owner->fresh()->role->nama);
    }

    public function test_ingredient_model_relationships(): void
    {
        $ingredient = \App\Models\BahanBaku::where(
            'nama', 'Biji kopi'
        )->firstOrFail();

        $this->assertEquals('g', $ingredient->satuan->nama);

        $this->assertTrue(
            $ingredient->satuan->daftarBahanBaku->contains($ingredient)
        );

        $this->assertNotEmpty($ingredient->daftarResepMenu);

        foreach ($ingredient->daftarResepMenu as $recipe) {
            $this->assertTrue($recipe->bahan->is($ingredient));
            $this->assertNotNull($recipe->menu);
            $this->assertGreaterThan(0, $recipe->jumlah);
        }

        $this->assertGreaterThanOrEqual(0, $ingredient->stok_fisik);
        $this->assertGreaterThanOrEqual(0, $ingredient->stok_reservasi);
        $this->assertLessThanOrEqual(
            $ingredient->stok_fisik, $ingredient->stok_reservasi
        );
    }

    public function test_ingredient_reservation_cannot_exceed_stock(): void
    {
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $this->assertEquals('cave_test',
            \Illuminate\Support\Facades\DB::selectOne(
                'SELECT current_database() AS dbname'
            )->dbname
        );

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->expectExceptionCode('23514');

        \Illuminate\Support\Facades\DB::transaction(function () use ($ingredient) {
            $ingredient->update([
                'stok_reservasi' => $ingredient->stok_fisik + 1
            ]);
        });
    }

    public function test_ingredient_crud(): void
    {
        $user = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        $id = $this->postJson('/data/ingredient', [
            'name' => 'Tepung Test',
            'unit' => 'g',
            'min' => 100
        ])->assertOk()->json('id');

        $this->assertDatabaseHas('bahan_baku', [
            'id' => $id,
            'nama' => 'Tepung Test',
            'stok_minimum' => 100
        ]);

        $this->getJson('/data/ingredient/'.$id)
            ->assertOk()
            ->assertJsonPath('nama', 'Tepung Test');

        $this->putJson('/data/ingredient/'.$id, [
            'name' => 'Tepung Premium',
            'min' => 200
        ])->assertOk();

        $this->assertDatabaseHas('bahan_baku', [
            'id' => $id,
            'nama' => 'Tepung Premium',
            'stok_minimum' => 200
        ]);

        $this->deleteJson('/data/ingredient/'.$id)->assertOk();

        $this->assertDatabaseMissing('bahan_baku', [
            'id' => $id
        ]);
    }

    public function test_ingredient_validation(): void
    {
        $user = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        foreach ([
            ['name' => '', 'unit' => 'g', 'min' => 100],
            ['name' => 'biji kopi', 'unit' => 'g', 'min' => 100],
            ['name' => 'Bahan Test', 'unit' => 'invalid', 'min' => 100],
            ['name' => 'Bahan Test', 'unit' => 'g', 'min' => -10],
            ['name' => str_repeat('A', 101), 'unit' => 'g', 'min' => 100]
        ] as $data) {
            $this->postJson('/data/ingredient', $data)
                ->assertUnprocessable();
        }

        $this->assertDatabaseMissing('bahan_baku', [
            'nama' => 'Bahan Test'
        ]);
    }

    public function test_ingredient_with_stock_cannot_be_deleted(): void
    {
        $user = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $ingredient = \App\Models\BahanBaku::where(
            'nama', 'Biji kopi'
        )->firstOrFail();

        $this->assertGreaterThan(0, $ingredient->stok_fisik);

        $this->actingAs($user)
            ->deleteJson('/data/ingredient/'.$ingredient->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('bahan_baku', [
            'id' => $ingredient->id
        ]);
    }

    public function test_ingredient_search_is_case_insensitive(): void
    {
        $user = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        foreach (['biji kopi', 'BIJI KOPI', 'BiJi KoPi'] as $query) {
            $this->getJson('/data/ingredient?q='.urlencode($query))
                ->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('data.0.nama', 'Biji kopi');
        }

        $this->getJson('/data/ingredient?q=TidakDitemukanS10')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('total', 0);
    }

    public function test_ingredient_search_pagination(): void
    {
        $user = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $this->actingAs($user);

        $ids = [];

        for ($i = 1; $i <= 10; $i++) {
            $ids[] = $this->postJson('/data/ingredient', [
                'name' => 'S10 Bahan '.$i,
                'unit' => 'g',
                'min' => 0
            ])->assertOk()->json('id');
        }

        $this->getJson('/data/ingredient?q=S10&page=1')
            ->assertOk()
            ->assertJsonPath('total', 10)
            ->assertJsonPath('per_page', 8)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(8, 'data')
            ->assertJsonPath('data.0.id', $ids[0]);

        $this->getJson('/data/ingredient?q=S10&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('data.0.id', $ids[8]);

        $this->getJson('/data/ingredient?q=S10&page=3')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_ingredient_search_access_restrictions(): void
    {
        $this->getJson('/data/ingredient?q=kopi')
            ->assertUnauthorized();

        foreach (['customer', 'cashier', 'owner'] as $role) {
            $user = User::where('email', $role.'@cave.test')->firstOrFail();

            $this->actingAs($user)
                ->getJson('/data/ingredient?q=kopi')
                ->assertForbidden();
        }
    }

    public function test_procurement_model_relationships(): void
    {
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();

        $po = \App\Models\Pengadaan::create([
            'vendor_id' => $vendor->id,
            'dibuat_oleh' => $warehouse->id,
            'status' => 'Diajukan'
        ]);

        $detail = $po->daftarDetailPengadaan()->create([
            'bahan_baku_id' => $ingredient->id,
            'jumlah' => 1000,
            'harga' => 20
        ]);

        $this->assertTrue($po->vendor->is($vendor));
        $this->assertTrue($po->dibuat_oleh()->first()->is($warehouse));
        $this->assertTrue($vendor->daftarPengadaan->contains($po));
        $this->assertTrue($detail->pengadaan->is($po));
        $this->assertTrue($detail->bahan->is($ingredient));
        $this->assertTrue(
            $ingredient->daftarDetailPengadaan->contains($detail)
        );

        $this->assertCount(1, $po->daftarDetailPengadaan);
        $this->assertEquals('Diajukan', $po->status);
        $this->assertEquals(1000, $detail->jumlah);
        $this->assertEquals(20, $detail->harga);
    }

    public function test_procurement_detail_constraints(): void
    {
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();

        $po = \App\Models\Pengadaan::create([
            'vendor_id' => $vendor->id,
            'dibuat_oleh' => $warehouse->id,
            'status' => 'Diajukan'
        ]);

        $data = [
            'pengadaan_id' => $po->id,
            'bahan_baku_id' => $ingredient->id,
            'jumlah' => 100,
            'harga' => 20
        ];

        \App\Models\DetailPengadaan::create($data);

        $invalidIngredient = \App\Models\BahanBaku::max('id') + 1;

        $cases = [
            [array_replace($data, ['bahan_baku_id' => $invalidIngredient]), '23503'],
            [array_replace($data, ['jumlah' => 0]), '23514'],
            [$data, '23505']
        ];

        foreach ($cases as [$invalid, $code]) {
            try {
                \Illuminate\Support\Facades\DB::transaction(function () use ($invalid) {
                    \App\Models\DetailPengadaan::create($invalid);
                });

                $this->fail('Detail pengadaan tidak valid seharusnya ditolak.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertEquals($code, $e->errorInfo[0]);
            }
        }

        $this->assertCount(1, $po->fresh()->daftarDetailPengadaan);
    }

    public function test_procurement_submission(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredients = \App\Models\BahanBaku::orderBy('id')->take(2)->get();

        $first = $ingredients[0];
        $second = $ingredients[1];

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$first->id => 100,
                'c'.$first->id => 20,
                'q'.$second->id => 200,
                'c'.$second->id => 30
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->assertEquals($vendor->id, $po->vendor_id);
        $this->assertEquals($warehouse->id, $po->dibuat_oleh);
        $this->assertEquals('Diajukan', $po->status);
        $this->assertCount(2, $po->daftarDetailPengadaan);

        $this->assertDatabaseHas('detail_pengadaan', [
            'pengadaan_id' => $po->id,
            'bahan_baku_id' => $first->id,
            'jumlah' => 100,
            'harga' => 20
        ]);

        $this->assertDatabaseHas('detail_pengadaan', [
            'pengadaan_id' => $po->id,
            'bahan_baku_id' => $second->id,
            'jumlah' => 200,
            'harga' => 30
        ]);

        $this->assertEquals($first->stok_fisik, $first->fresh()->stok_fisik);
        $this->assertEquals($second->stok_fisik, $second->fresh()->stok_fisik);
    }

    public function test_invalid_procurement_rolls_back(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredients = \App\Models\BahanBaku::orderBy('id')->take(2)->get();

        $first = $ingredients[0];
        $second = $ingredients[1];

        $headers = \App\Models\Pengadaan::count();
        $details = \App\Models\DetailPengadaan::count();

        $this->actingAs($warehouse);

        $this->postJson('/data/action/purchase', [
            'vendor' => \App\Models\Vendor::max('id') + 1
        ])->assertNotFound();

        $this->postJson('/data/action/purchase', [
            'vendor' => $vendor->id
        ])->assertUnprocessable();

        $this->postJson('/data/action/purchase', [
            'vendor' => $vendor->id,
            'q'.$first->id => 100,
            'c'.$first->id => 20,
            'q'.$second->id => -10,
            'c'.$second->id => 30
        ])->assertUnprocessable();

        $this->postJson('/data/action/purchase', [
            'vendor' => $vendor->id,
            'q'.$first->id => 100,
            'c'.$first->id => -20
        ])->assertUnprocessable();

        $this->assertDatabaseCount('pengadaan', $headers);
        $this->assertDatabaseCount('detail_pengadaan', $details);

        $this->assertEquals($first->stok_fisik, $first->fresh()->stok_fisik);
        $this->assertEquals($second->stok_fisik, $second->fresh()->stok_fisik);
    }

    public function test_procurement_approval_workflow(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$ingredient->id => 1000,
                'c'.$ingredient->id => 20
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->postJson('/data/action/poapprove', [
            'id' => $po->id
        ])->assertForbidden();

        $this->assertEquals('Diajukan', $po->fresh()->status);

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id
            ])->assertOk();

        $this->assertDatabaseHas('pengadaan', [
            'id' => $po->id,
            'status' => 'Disetujui',
            'diputuskan_oleh' => $owner->id
        ]);

        $this->assertNotNull($po->fresh()->diputuskan_at);

        $this->postJson('/data/action/poapprove', [
            'id' => $po->id
        ])->assertUnprocessable();

        $this->postJson('/data/action/poreject', [
            'id' => $po->id,
            'reason' => 'Ditolak'
        ])->assertUnprocessable();

        $this->postJson('/data/action/poclose', [
            'id' => $po->id,
            'reason' => 'Ditutup'
        ])->assertUnprocessable();

        $this->assertEquals('Disetujui', $po->fresh()->status);
        $this->assertEquals($ingredient->stok_fisik, $ingredient->fresh()->stok_fisik);
    }

    public function test_procurement_rejection_requires_reason(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$ingredient->id => 100,
                'c'.$ingredient->id => 20
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/data/action/poreject', [
                'id' => $po->id
            ])->assertUnprocessable();

        $this->assertEquals('Diajukan', $po->fresh()->status);

        $this->postJson('/data/action/poreject', [
            'id' => $po->id,
            'reason' => 'Anggaran tidak mencukupi'
        ])->assertOk();

        $this->assertDatabaseHas('pengadaan', [
            'id' => $po->id,
            'status' => 'Ditolak',
            'diputuskan_oleh' => $owner->id,
            'alasan' => 'Anggaran tidak mencukupi'
        ]);

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$ingredient->id => 100,
                'key' => (string) \Illuminate\Support\Str::uuid()
            ])->assertUnprocessable();

        $this->assertDatabaseMissing('penerimaan', [
            'pengadaan_id' => $po->id
        ]);
    }

    public function test_partial_procurement_can_be_closed(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $this->actingAs($warehouse)
            ->postJson('/data/action/purchase', [
                'vendor' => $vendor->id,
                'q'.$ingredient->id => 1000,
                'c'.$ingredient->id => 20
            ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id
            ])->assertOk();

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$ingredient->id => 600,
                'key' => (string) \Illuminate\Support\Str::uuid()
            ])->assertOk();

        $this->assertEquals('Diterima sebagian', $po->fresh()->status);

        $this->actingAs($owner)
            ->postJson('/data/action/poclose', [
                'id' => $po->id,
                'reason' => 'Sisa barang tidak tersedia'
            ])->assertOk();

        $this->assertEquals('Ditutup sebagian', $po->fresh()->status);

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', [
                'id' => $po->id,
                'q'.$ingredient->id => 400,
                'key' => (string) \Illuminate\Support\Str::uuid()
            ])->assertUnprocessable();

        $this->assertEquals(
            $ingredient->stok_fisik + 600,
            $ingredient->fresh()->stok_fisik
        );

        $this->assertCount(1, $po->fresh()->daftarPenerimaan);
    }


    private function s15ReceiptFixture(): array
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();

        $po = \App\Models\Pengadaan::create([
            'vendor_id' => $vendor->id,
            'dibuat_oleh' => $warehouse->id,
            'status' => 'Disetujui',
        ]);

        $line = $po->daftarDetailPengadaan()->create([
            'bahan_baku_id' => $ingredient->id,
            'jumlah' => 1000,
            'harga' => 20,
        ]);

        $receipt = $po->daftarPenerimaan()->create([
            'diterima_oleh' => $warehouse->id,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $detail = $receipt->daftarDetailPenerimaan()->create([
            'detail_pengadaan_id' => $line->id,
            'jumlah' => 600,
            'harga' => 20,
        ]);

        return [$warehouse, $po, $line, $receipt, $detail];
    }

    public function test_s15_receipt_model_relationships(): void
    {
        [$warehouse, $po, $line, $receipt, $detail] =
            $this->s15ReceiptFixture();

        $this->assertTrue($receipt->pengadaan->is($po));

        $this->assertTrue(
            $receipt->diterima_oleh()->first()->is($warehouse)
        );

        $this->assertTrue(
            $po->daftarPenerimaan->contains($receipt)
        );

        $this->assertTrue(
            $detail->penerimaan->is($receipt)
        );

        $this->assertTrue(
            $detail->detail_pengadaan()->first()->is($line)
        );

        $this->assertTrue(
            $line->daftarDetailPenerimaan->contains($detail)
        );

        $this->assertCount(
            1,
            $receipt->daftarDetailPenerimaan
        );

        $retur = $receipt->daftarRetur()->create([
            'dibuat_oleh' => $warehouse->id,
            'status' => 'Diajukan',
        ]);

        $returLine = $retur->daftarDetailRetur()->create([
            'detail_penerimaan_id' => $detail->id,
            'jumlah' => 100,
            'alasan' => 'Fixture pengujian relasi S15',
            'nilai_klaim' => 2000,
        ]);

        $replacement = $po->daftarPenerimaan()->create([
            'diterima_oleh' => $warehouse->id,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $replacementLine = $replacement->daftarDetailPenerimaan()->create([
            'detail_pengadaan_id' => $line->id,
            'detail_retur_id' => $returLine->id,
            'jumlah' => 100,
            'harga' => 20,
        ]);

        $this->assertTrue(
            $retur->penerimaan->is($receipt)
        );

        $this->assertTrue(
            $receipt->daftarRetur->contains($retur)
        );

        $this->assertTrue(
            $returLine->detail_penerimaan()->first()->is($detail)
        );

        $this->assertTrue(
            $detail->daftarDetailRetur->contains($returLine)
        );

        $this->assertNull($detail->returAsal);

        $this->assertTrue(
            $replacementLine->returAsal->is($returLine)
        );

        $this->assertCount(
            2,
            $po->fresh()->daftarPenerimaan
        );

        $this->assertCount(
            2,
            $line->fresh()->daftarDetailPenerimaan
        );
    }

    public function test_s15_receipt_database_constraints(): void
    {
        [$warehouse, $po, $line, $receipt, $detail] =
            $this->s15ReceiptFixture();

        $header = [
            'pengadaan_id' => $po->id,
            'diterima_oleh' => $warehouse->id,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        $row = [
            'penerimaan_id' => $receipt->id,
            'detail_pengadaan_id' => $line->id,
            'jumlah' => 600,
            'harga' => 20,
        ];

        $secondReceipt = $po->daftarPenerimaan()->create([
            'diterima_oleh' => $warehouse->id,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $newRow = array_replace($row, [
            'penerimaan_id' => $secondReceipt->id,
        ]);

        $cases = [
            [
                \App\Models\Penerimaan::class,
                array_replace($header, [
                    'pengadaan_id' => \App\Models\Pengadaan::max('id') + 1,
                ]),
                '23503'
            ],
            [
                \App\Models\Penerimaan::class,
                array_replace($header, [
                    'diterima_oleh' => User::max('id') + 1,
                ]),
                '23503'
            ],
            [
                \App\Models\Penerimaan::class,
                array_replace($header, [
                    'request_key' => $receipt->request_key,
                ]),
                '23505'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                array_replace($row, [
                    'penerimaan_id' => \App\Models\Penerimaan::max('id') + 1,
                ]),
                '23503'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                array_replace($row, [
                    'detail_pengadaan_id' => \App\Models\DetailPengadaan::max('id') + 1,
                ]),
                '23503'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                array_replace($newRow, [
                    'detail_retur_id' => ((int) \App\Models\DetailRetur::max('id')) + 1,
                ]),
                '23503'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                array_replace($newRow, [
                    'jumlah' => 0,
                ]),
                '23514'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                array_replace($newRow, [
                    'harga' => -1,
                ]),
                '23514'
            ],
            [
                \App\Models\DetailPenerimaan::class,
                $row,
                '23505'
            ],
        ];

        foreach ($cases as [$model, $data, $code]) {
            try {
                \Illuminate\Support\Facades\DB::transaction(
                    function () use ($model, $data) {
                        $model::create($data);
                    }
                );

                $this->fail(
                    'Data penerimaan tidak valid seharusnya ditolak.'
                );

            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertEquals($code, $e->errorInfo[0]);
            }
        }

        $this->assertCount(
            2,
            $po->fresh()->daftarPenerimaan
        );

        $this->assertCount(
            1,
            $receipt->fresh()->daftarDetailPenerimaan
        );

        $this->assertCount(
            0,
            $secondReceipt->fresh()->daftarDetailPenerimaan
        );
    }


    public function test_s16_receipt_stock_and_idempotency(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $vendor = \App\Models\Vendor::firstOrFail();
        $bahan = \App\Models\BahanBaku::firstOrFail();

        $this->actingAs($warehouse)->postJson('/data/action/purchase', [
            'vendor' => $vendor->id,
            'q'.$bahan->id => 1000,
            'c'.$bahan->id => 20,
        ])->assertOk();

        $po = \App\Models\Pengadaan::latest('id')->firstOrFail();
        $line = $po->daftarDetailPengadaan()->firstOrFail();
        $initial = $bahan->fresh();

        $ledger = \App\Models\KartuStok::where(
            'bahan_baku_id', $bahan->id
        );

        $initialCount = (clone $ledger)->count();

        $snapshot = function () use ($bahan, $po, $line, $ledger) {
            return [
                $bahan->fresh()->only([
                    'stok_fisik',
                    'stok_reservasi',
                    'nilai_persediaan',
                    'versi_stok'
                ]),
                $po->fresh()->status,
                $po->daftarPenerimaan()->count(),
                $line->daftarDetailPenerimaan()->count(),
                (clone $ledger)->count(),
            ];
        };

        $first = [
            'id' => $po->id,
            'q'.$bahan->id => 600,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        $before = $snapshot();

        // Penerimaan sebelum persetujuan harus ditolak.
        $this->postJson('/data/action/receive', $first)
            ->assertUnprocessable();

        $this->assertSame($before, $snapshot());

        $this->actingAs($owner)
            ->postJson('/data/action/poapprove', [
                'id' => $po->id,
            ])->assertOk();

        // Owner tidak boleh melakukan penerimaan.
        $this->postJson('/data/action/receive', $first)
            ->assertForbidden();

        // Penerimaan pertama sebanyak 600.
        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', $first)
            ->assertOk();

        $this->assertEquals(
            'Diterima sebagian',
            $po->fresh()->status
        );

        $this->assertEquals(
            600,
            $line->daftarDetailPenerimaan()->sum('jumlah')
        );

        $this->assertEquals(
            $initial->stok_fisik + 600,
            $bahan->fresh()->stok_fisik
        );

        $this->assertEquals(
            $initial->nilai_persediaan + 12000,
            $bahan->fresh()->nilai_persediaan
        );

        $this->assertEquals(
            $initialCount + 1,
            (clone $ledger)->count()
        );

        $detail = $line->daftarDetailPenerimaan()->firstOrFail();

        $this->assertDatabaseHas('kartu_stok', [
            'detail_penerimaan_id' => $detail->id,
            'bahan_baku_id' => $bahan->id,
            'dicatat_oleh' => $warehouse->id,
            'jenis' => 'Penerimaan',
            'perubahan' => 600,
            'saldo' => $initial->stok_fisik + 600,
            'perubahan_nilai' => 12000,
        ]);

        // Request yang sama tidak boleh menambah stok dua kali.
        $partial = $snapshot();

        $this->postJson('/data/action/receive', $first)
            ->assertOk();

        $this->assertSame($partial, $snapshot());

        // Penerimaan melebihi sisa harus ditolak.
        $this->postJson('/data/action/receive', [
            'id' => $po->id,
            'q'.$bahan->id => 401,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();

        $this->assertSame($partial, $snapshot());

        // Penerimaan sisa sebanyak 400.
        $last = [
            'id' => $po->id,
            'q'.$bahan->id => 400,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        $this->postJson('/data/action/receive', $last)
            ->assertOk();

        $this->assertEquals(
            'Selesai',
            $po->fresh()->status
        );

        $this->assertEquals(
            2,
            $po->daftarPenerimaan()->count()
        );

        $this->assertEquals(
            1000,
            $line->daftarDetailPenerimaan()->sum('jumlah')
        );

        $this->assertEquals(
            $initial->stok_fisik + 1000,
            $bahan->fresh()->stok_fisik
        );

        $this->assertEquals(
            $initial->nilai_persediaan + 20000,
            $bahan->fresh()->nilai_persediaan
        );

        $this->assertEquals(
            $initial->stok_reservasi,
            $bahan->fresh()->stok_reservasi
        );

        $this->assertEquals(
            $initial->versi_stok + 2,
            $bahan->fresh()->versi_stok
        );

        $this->assertEquals(
            $initialCount + 2,
            (clone $ledger)->count()
        );

        // Pengulangan penerimaan terakhir tetap tidak mengubah stok.
        $complete = $snapshot();

        $this->postJson('/data/action/receive', $last)
            ->assertOk();

        $this->assertSame($complete, $snapshot());
    }


    public function test_s18_vendor_procurement_and_receipt_integrity(): void
    {
        $warehouse = User::where('email', 'warehouse@cave.test')->firstOrFail();
        $owner = User::where('email', 'owner@cave.test')->firstOrFail();
        $ingredient = \App\Models\BahanBaku::firstOrFail();
        $initial = $ingredient->fresh();

        $data = [
            'name' => 'Vendor Integrasi S18',
            'contact' => 'Kontak Demo',
            'phone' => '0800000000',
        ];

        // Hak akses vendor.
        $this->actingAs($owner)->postJson('/data/vendor', $data)
            ->assertForbidden();

        $this->actingAs($warehouse);

        $id = $this->postJson('/data/vendor', $data)
            ->assertOk()->json('id');

        // Nama vendor tidak boleh duplikat.
        $this->postJson('/data/vendor', array_replace($data, [
            'name' => strtolower($data['name']),
        ]))->assertUnprocessable();

        // Validasi kontak dan nomor telepon.
        foreach ([
            ['contact' => str_repeat('A', 101)],
            ['phone' => str_repeat('1', 31)],
        ] as $invalid) {
            $this->putJson('/data/vendor/'.$id, array_replace($data, $invalid))
                ->assertUnprocessable();
        }

        $this->assertDatabaseHas('vendor', [
            'id' => $id,
            'nama' => $data['name'],
            'kontak' => $data['contact'],
            'telepon' => $data['phone'],
        ]);

        // Integrasi vendor dengan pengadaan.
        $this->postJson('/data/action/purchase', [
            'vendor' => $id,
            'q'.$ingredient->id => 10,
            'c'.$ingredient->id => 20,
        ])->assertOk();

        $vendor = \App\Models\Vendor::findOrFail($id);
        $po = $vendor->daftarPengadaan()->firstOrFail();

        $this->putJson('/data/vendor/'.$id, array_replace($data, [
            'name' => 'Vendor Integrasi S18 Baru',
        ]))->assertOk();

        // Vendor yang telah digunakan tidak boleh dihapus.
        $this->deleteJson('/data/vendor/'.$id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('vendor', [
            'id' => $id,
            'nama' => 'Vendor Integrasi S18 Baru',
        ]);

        $this->assertDatabaseHas('pengadaan', [
            'id' => $po->id,
            'vendor_id' => $id,
            'status' => 'Diajukan',
        ]);

        // Gudang tidak boleh menyetujui pengadaan.
        $this->postJson('/data/action/poapprove', [
            'id' => $po->id,
        ])->assertForbidden();

        $this->actingAs($owner)->postJson('/data/action/poapprove', [
            'id' => $po->id,
        ])->assertOk();

        $receipt = [
            'id' => $po->id,
            'q'.$ingredient->id => 10,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        // Owner tidak boleh membukukan penerimaan.
        $this->postJson('/data/action/receive', $receipt)
            ->assertForbidden();

        $this->actingAs($warehouse)
            ->postJson('/data/action/receive', $receipt)
            ->assertOk();

        // Pengulangan request tidak menambah stok dua kali.
        $this->postJson('/data/action/receive', $receipt)
            ->assertOk();

        $this->assertEquals(
            'Selesai',
            $po->fresh()->status
        );

        $this->assertEquals(
            $initial->stok_fisik + 10,
            $ingredient->fresh()->stok_fisik
        );

        $this->assertEquals(
            $initial->nilai_persediaan + 200,
            $ingredient->fresh()->nilai_persediaan
        );

        $this->assertCount(
            1,
            $po->fresh()->daftarPenerimaan
        );

        $line = $po->daftarDetailPengadaan()
            ->firstOrFail()
            ->daftarDetailPenerimaan()
            ->firstOrFail();

        $this->assertDatabaseHas('kartu_stok', [
            'detail_penerimaan_id' => $line->id,
            'bahan_baku_id' => $ingredient->id,
            'jenis' => 'Penerimaan',
            'perubahan' => 10,
            'perubahan_nilai' => 200,
        ]);

        // Riwayat vendor harus tetap tersedia.
        $this->deleteJson('/data/vendor/'.$id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('pengadaan', [
            'id' => $po->id,
            'vendor_id' => $id,
            'status' => 'Selesai',
        ]);
    }
}
