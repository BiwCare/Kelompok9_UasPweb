<?php

namespace Tests\Feature;

use App\Models\KonfigurasiSistem;
use App\Models\PembayaranSewa;
use App\Models\Peralatan;
use App\Models\TransaksiSewa;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RentalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_homepage_and_catalog_are_separate_pages(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('catalog'))
            ->assertDontSee('Traktor Roda Dua');

        $this->get(route('catalog'))
            ->assertOk()
            ->assertSee('Traktor Roda Dua')
            ->assertSee('image-placeholder');
    }

    public function test_a_customer_can_update_profile_details_without_changing_their_role(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Pesanan saya')
            ->assertSee('Profil');

        $this->put(route('profile.update'), [
            'name' => 'Petani Sejahtera',
            'email' => 'sejahtera@example.test',
            'phone' => '08123456789',
            'address' => 'Desa Makmur, Kecamatan Tani',
            'role' => 'admin',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'name' => 'Petani Sejahtera',
            'email' => 'sejahtera@example.test',
            'phone' => '08123456789',
            'address' => 'Desa Makmur, Kecamatan Tani',
            'role' => 'customer',
        ]);
    }

    public function test_a_guest_cannot_open_the_profile_page(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_a_customer_cannot_update_their_profile_to_another_users_email(): void
    {
        $customer = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($customer)
            ->put(route('profile.update'), [
                'name' => 'Petani Baru',
                'email' => $otherUser->email,
                'phone' => '08123456789',
                'address' => 'Desa Makmur',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
        ]);
    }

    public function test_a_guest_can_open_an_equipment_detail_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();

        $this->get(route('equipment.show', $equipment->slug))
            ->assertOk()
            ->assertSee('Masuk untuk menyewa')
            ->assertSee('Rp 275.000');
    }

    public function test_missing_seeded_product_images_render_a_placeholder_instead_of_a_broken_image(): void
    {
        $this->seed(DatabaseSeeder::class);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();

        $this->get(route('catalog'))
            ->assertOk()
            ->assertSee('image-placeholder')
            ->assertDontSee('src="'.asset('images/equipment/traktor.jpg').'"', false);

        $this->get(route('equipment.show', $equipment->slug))
            ->assertOk()
            ->assertSee('image-placeholder')
            ->assertDontSee('src="'.asset('images/equipment/traktor.jpg').'"', false);
    }

    public function test_uploaded_equipment_images_use_the_public_storage_url(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $imagePath = 'equipment/traktor-upload.jpg';
        Storage::disk('public')->put($imagePath, 'image-content');
        $equipment->update(['gambar' => $imagePath]);

        $this->get(route('catalog'))
            ->assertOk()
            ->assertSee('src="'.Storage::disk('public')->url($imagePath).'"', false);

        $this->get(route('equipment.show', $equipment->slug))
            ->assertOk()
            ->assertSee('src="'.Storage::disk('public')->url($imagePath).'"', false);
    }

    public function test_a_customer_can_book_available_units_but_cannot_double_book_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $dates = [
            'peralatan_id' => $equipment->id,
            'tanggal_mulai' => now()->addDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(6)->toDateString(),
            'jumlah' => 2,
            'alamat_pengiriman' => 'Desa Makmur, Kecamatan Tani',
        ];

        $this->actingAs($customer)
            ->post(route('bookings.store'), $dates)
            ->assertRedirect(route('dashboard'));

        $rental = TransaksiSewa::firstOrFail();
        $this->assertSame(2, $rental->items()->count());
        $this->assertSame('1700000.00', $rental->total);

        $otherCustomer = User::factory()->create();
        $this->actingAs($otherCustomer)
            ->from(route('equipment.show', $equipment->slug))
            ->post(route('bookings.store'), [...$dates, 'jumlah' => 1])
            ->assertSessionHasErrors('jumlah');

        $this->assertDatabaseCount('transaksi_sewa', 1);
    }

    public function test_an_admin_cannot_place_a_rental_order(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('equipment.show', $equipment->slug))
            ->assertOk()
            ->assertSee('Akun admin tidak dapat mengajukan pemesanan alat.')
            ->assertDontSee('Ajukan pemesanan');

        $this->actingAs($admin)
            ->post(route('bookings.store'), [
                'peralatan_id' => $equipment->id,
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->addDay()->toDateString(),
                'jumlah' => 1,
                'alamat_pengiriman' => 'Desa Makmur, Kecamatan Tani',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('transaksi_sewa', 0);
    }

    public function test_registration_does_not_allow_a_customer_to_assign_themselves_admin_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Petani Baru',
            'email' => 'petani@example.test',
            'phone' => '08123456789',
            'password' => 'sawahkita123',
            'password_confirmation' => 'sawahkita123',
            'role' => 'admin',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', [
            'email' => 'petani@example.test',
            'role' => 'customer',
        ]);
    }

    public function test_customer_cannot_open_admin_dashboard(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_login_always_redirects_to_the_admin_dashboard(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'sawahkita123',
            'role' => 'admin',
        ]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'sawahkita123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_navigation_shows_catalog_and_hides_customer_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Katalog')
            ->assertSee('Dashboard admin')
            ->assertDontSee('Pesanan saya')
            ->assertDontSee('Profil');
    }

    public function test_an_admin_can_download_all_rentals_as_excel_compatible_csv(): void
    {
        $this->freezeTime();
        $this->seed(DatabaseSeeder::class);
        $customer = User::factory()->create([
            'name' => '=HYPERLINK("https://example.test","Click")',
        ]);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $rental = $this->createRental($customer, $equipment);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->get(route('admin.rentals.export'))
            ->assertStreamed()
            ->assertDownload('data-penyewaan-'.now()->format('Ymd').'.csv');

        $content = $response->streamedContent();

        $this->assertStringContainsString("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('"Nomor sewa";"Tanggal pesan";"Nama pelanggan"', $content);
        $this->assertStringContainsString($rental->nomor_sewa, $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString('Traktor Roda Dua', $content);
        $this->assertStringContainsString('Desa Makmur, Kecamatan Tani', $content);
    }

    public function test_a_customer_cannot_download_rental_export(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.rentals.export'))
            ->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_login_from_rental_export(): void
    {
        $this->get(route('admin.rentals.export'))
            ->assertRedirect(route('login'));
    }

    public function test_an_admin_can_verify_a_customer_payment(): void
    {
        $this->seed(DatabaseSeeder::class);
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $rental = $this->createRental($customer, $equipment);

        $this->actingAs($customer)
            ->post(route('payments.store', $rental), [
                'metode' => 'transfer',
                'referensi' => 'BANK-REF-100',
                'bukti_pembayaran' => UploadedFile::fake()->create('bukti-transfer.jpg', 1, 'image/jpeg'),
            ])
            ->assertRedirect();

        $payment = PembayaranSewa::firstOrFail();
        $this->assertSame('menunggu_verifikasi', $payment->status);
        Storage::disk($disk)->assertExists($payment->bukti_pembayaran);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->patch(route('admin.payments.update', $payment), ['status' => 'diterima'])
            ->assertRedirect();

        $this->assertDatabaseHas('transaksi_sewa', [
            'id' => $rental->id,
            'status_pembayaran' => 'lunas',
        ]);
    }

    public function test_a_customer_can_submit_a_qris_payment_with_proof(): void
    {
        $this->seed(DatabaseSeeder::class);
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $rental = $this->createRental($customer, $equipment);

        $this->actingAs($customer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('QRIS')
            ->assertDontSee('Tunai');

        $this->actingAs($customer)
            ->post(route('payments.store', $rental), [
                'metode' => 'qris',
                'referensi' => 'QRIS-REF-100',
                'bukti_pembayaran' => UploadedFile::fake()->create('bukti-qris.jpg', 1, 'image/jpeg'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payment = PembayaranSewa::firstOrFail();
        $this->assertSame('qris', $payment->metode);
        Storage::disk($disk)->assertExists($payment->bukti_pembayaran);
    }

    public function test_an_admin_can_upload_qris_and_customers_can_see_the_image(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'nama_usaha' => 'SawahKita',
                'tagline' => 'Alat tepat, panen lebih hebat.',
                'nomor_whatsapp' => '',
                'alamat_usaha' => '',
                'biaya_keterlambatan_harian' => 50000,
                'gambar_qris' => UploadedFile::fake()->create('merchant-qris.png', 1, 'image/png'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $qrisPath = KonfigurasiSistem::where('kunci', 'gambar_qris')->value('nilai');
        $this->assertIsString($qrisPath);
        Storage::disk('public')->assertExists($qrisPath);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('QRIS yang digunakan pelanggan')
            ->assertSee('src="'.asset('storage/'.$qrisPath).'"', false);

        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $customer = User::factory()->create();
        $rental = $this->createRental($customer, $equipment);

        $this->actingAs($customer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-qris-payment', false)
            ->assertSee('src="'.asset('storage/'.$qrisPath).'"', false);
    }

    public function test_an_admin_cannot_upload_a_non_image_as_the_qris(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->put(route('admin.settings.update'), [
                'nama_usaha' => 'SawahKita',
                'tagline' => 'Alat tepat, panen lebih hebat.',
                'nomor_whatsapp' => '',
                'alamat_usaha' => '',
                'biaya_keterlambatan_harian' => 50000,
                'gambar_qris' => UploadedFile::fake()->create('merchant-qris.txt', 1, 'text/plain'),
            ])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors('gambar_qris');

        $this->assertDatabaseMissing('konfigurasi_sistem', ['kunci' => 'gambar_qris']);
        Storage::disk('public')->assertEmpty();
    }

    public function test_a_customer_cannot_submit_cash_as_a_payment_method(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $rental = $this->createRental($customer, $equipment);

        $this->actingAs($customer)
            ->post(route('payments.store', $rental), [
                'metode' => 'tunai',
            ])
            ->assertSessionHasErrors('metode');

        $this->assertDatabaseCount('pembayaran_sewa', 0);
    }

    public function test_a_duplicate_payment_reference_is_rejected_before_storing_proof(): void
    {
        $this->seed(DatabaseSeeder::class);
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $firstRental = $this->createRental(User::factory()->create(), $equipment);
        $firstRental->pembayaran()->create([
            'metode' => 'transfer',
            'jumlah' => $firstRental->total,
            'referensi' => 'REF-DUPLICATE-100',
            'status' => 'menunggu_verifikasi',
        ]);
        $customer = User::factory()->create();
        $rental = $this->createRental($customer, $equipment);

        $this->actingAs($customer)
            ->post(route('payments.store', $rental), [
                'metode' => 'qris',
                'referensi' => 'REF-DUPLICATE-100',
                'bukti_pembayaran' => UploadedFile::fake()->create('bukti-qris.jpg', 1, 'image/jpeg'),
            ])
            ->assertSessionHasErrors([
                'referensi' => 'Nomor referensi tersebut sudah pernah digunakan.',
            ]);

        $this->assertDatabaseCount('pembayaran_sewa', 1);
        Storage::disk($disk)->assertEmpty();
    }

    public function test_admin_return_inspection_sends_damaged_units_to_service(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();
        $rental = $this->createRental($customer, $equipment);
        $rental->update(['status' => 'sedang_disewa']);

        $this->actingAs($customer)
            ->post(route('returns.store', $rental), ['catatan' => 'Sudah selesai digunakan.'])
            ->assertRedirect();

        $return = $rental->pengembalian()->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->patch(route('admin.returns.complete', $return), [
                'kondisi' => 'rusak',
                'denda' => '',
                'catatan' => 'Perlu diperiksa teknisi.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('unit_peralatan', [
            'id' => $rental->items()->value('unit_peralatan_id'),
            'status' => 'servis',
            'kondisi' => 'rusak',
        ]);
        $this->assertDatabaseHas('inspeksi_unit', [
            'transaksi_sewa_id' => $rental->id,
            'kondisi' => 'rusak',
        ]);
        $this->assertDatabaseHas('servis_unit', [
            'unit_peralatan_id' => $rental->items()->value('unit_peralatan_id'),
            'status' => 'dijadwalkan',
        ]);
    }

    public function test_an_admin_can_open_the_management_dashboard(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kelola')
            ->assertSee('inventaris')
            ->assertSee('Edit alat')
            ->assertSee('Unduh CSV (Excel)');
    }

    public function test_an_admin_can_edit_equipment_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.equipment.update', $equipment), [
                'kategori_peralatan_id' => $equipment->kategori_peralatan_id,
                'nama' => 'Traktor Roda Besar',
                'merek' => 'SawahKita',
                'deskripsi' => 'Traktor pembajak sawah yang telah diperbarui.',
                'harga_per_hari' => 300000,
                'deposit' => 600000,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('peralatan', [
            'id' => $equipment->id,
            'nama' => 'Traktor Roda Besar',
            'slug' => 'traktor-roda-besar',
            'merek' => 'SawahKita',
            'deskripsi' => 'Traktor pembajak sawah yang telah diperbarui.',
            'harga_per_hari' => '300000.00',
            'deposit' => '600000.00',
        ]);
    }

    public function test_an_admin_can_save_website_configuration_and_see_it_on_the_site(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->put(route('admin.settings.update'), [
                'nama_usaha' => 'Tani Makmur',
                'tagline' => 'Sewa mudah, hasil melimpah.',
                'nomor_whatsapp' => '08123456789',
                'alamat_usaha' => 'Jalan Sawah No. 10',
                'biaya_keterlambatan_harian' => 75000,
            ]);

        $response->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success', 'Konfigurasi website berhasil disimpan.');

        $this->assertDatabaseHas('konfigurasi_sistem', [
            'kunci' => 'nama_usaha',
            'nilai' => 'Tani Makmur',
        ]);
        $this->assertDatabaseHas('konfigurasi_sistem', [
            'kunci' => 'tagline',
            'nilai' => 'Sewa mudah, hasil melimpah.',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('aria-label="Tutup notifikasi"', false)
            ->assertSee('Tani Makmur')
            ->assertSee('<small class="brand-tagline" title="Sewa mudah, hasil melimpah.">Sewa mudah, hasil melimpah.</small>', false)
            ->assertSee('Sewa mudah, hasil melimpah.')
            ->assertSee('WhatsApp: 08123456789')
            ->assertSee('Jalan Sawah No. 10');
    }

    public function test_website_configuration_validation_errors_are_shown_to_the_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('admin.dashboard'))
            ->put(route('admin.settings.update'), [
                'nama_usaha' => 'Tani Makmur',
                'tagline' => '',
                'biaya_keterlambatan_harian' => 0,
            ])
            ->assertOk()
            ->assertSee('aria-label="Tutup notifikasi"', false)
            ->assertSee('Periksa kembali data yang diisi.');
    }

    public function test_a_customer_cannot_edit_equipment_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = User::factory()->create();
        $equipment = Peralatan::where('slug', 'traktor-roda-dua')->firstOrFail();

        $this->actingAs($customer)
            ->patch(route('admin.equipment.update', $equipment), [
                'kategori_peralatan_id' => $equipment->kategori_peralatan_id,
                'nama' => 'Traktor Tidak Sah',
                'harga_per_hari' => 100000,
                'deposit' => 100000,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('peralatan', [
            'id' => $equipment->id,
            'nama' => 'Traktor Roda Dua',
        ]);
    }

    private function createRental(User $customer, Peralatan $equipment): TransaksiSewa
    {
        $this->actingAs($customer)
            ->post(route('bookings.store'), [
                'peralatan_id' => $equipment->id,
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->addDay()->toDateString(),
                'jumlah' => 1,
                'alamat_pengiriman' => 'Desa Makmur, Kecamatan Tani',
            ])
            ->assertRedirect(route('dashboard'));

        return TransaksiSewa::latest('id')->firstOrFail();
    }
}
