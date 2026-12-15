<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Voucher;
use App\Services\VoucherCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminVouchersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_guests_and_non_admins_cannot_reach_vouchers(): void
    {
        $this->get('/admin/vouchers')->assertRedirect(route('admin.login'));

        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/admin/vouchers')->assertForbidden();
        $this->actingAs($user)->post('/admin/vouchers', ['count' => 2])->assertForbidden();
        $this->actingAs($user)->get('/admin/vouchers/print')->assertForbidden();
    }

    public function test_generating_codes_uses_the_printable_alphabet(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/vouchers', ['count' => 5]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $codes = Voucher::query()->pluck('code');

        $this->assertCount(5, $codes);
        $this->assertCount(5, $codes->unique(), 'Codes must be unique');

        foreach ($codes as $code) {
            $this->assertSame(8, strlen($code));
            $this->assertMatchesRegularExpression('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $code);
        }
    }

    public function test_the_generated_batch_is_offered_for_printing(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/vouchers', ['count' => 3]);

        $response->assertRedirect();

        $ids = Voucher::query()->orderBy('id')->pluck('id')->all();

        $response->assertRedirect(
            route('admin.vouchers.index', ['print' => implode(',', $ids)]),
        );
    }

    public function test_the_count_is_validated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/vouchers', ['count' => 0])
            ->assertSessionHasErrors('count');

        $this->actingAs($admin)->post('/admin/vouchers', ['count' => 101])
            ->assertSessionHasErrors('count');

        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_the_index_lists_and_filters_codes(): void
    {
        $admin = $this->admin();
        $unused = Voucher::factory()->create();
        $used = Voucher::factory()->used()->create();

        $all = $this->actingAs($admin)->get('/admin/vouchers');
        $all->assertOk();
        $all->assertSee($unused->code);
        $all->assertSee($used->code);
        $all->assertViewHas('availableCount', 1);
        $all->assertViewHas('usedCount', 1);

        $onlyUnused = $this->actingAs($admin)->get('/admin/vouchers?status=unused');
        $onlyUnused->assertOk();
        $onlyUnused->assertSee($unused->code);
        $onlyUnused->assertDontSee($used->code);

        $this->actingAs($admin)->get('/admin/vouchers?status=nope')
            ->assertSessionHasErrors('status');
    }

    public function test_the_print_sheet_contains_the_requested_codes_and_is_not_cached(): void
    {
        $admin = $this->admin();
        $first = Voucher::factory()->create();
        $second = Voucher::factory()->create();
        $other = Voucher::factory()->create();

        $response = $this->actingAs($admin)->get(
            '/admin/vouchers/print?ids='.$first->id.','.$second->id,
        );

        $response->assertOk();
        $response->assertSee($first->code);
        $response->assertSee($second->code);
        $response->assertDontSee($other->code);
        $response->assertSee('1 sesi foto');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_print_sheet_defaults_to_unused_codes(): void
    {
        $admin = $this->admin();
        $unused = Voucher::factory()->create();
        $used = Voucher::factory()->used()->create();

        $response = $this->actingAs($admin)->get('/admin/vouchers/print');

        $response->assertOk();
        $response->assertSee($unused->code);
        $response->assertDontSee($used->code);
    }

    public function test_an_unused_voucher_can_be_deleted(): void
    {
        $admin = $this->admin();
        $voucher = Voucher::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.vouchers.destroy', $voucher))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('vouchers', ['id' => $voucher->id]);
    }

    public function test_a_used_voucher_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $voucher = Voucher::factory()->used()->create();

        $this->actingAs($admin)
            ->delete(route('admin.vouchers.destroy', $voucher))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id]);
    }

    public function test_bulk_delete_skips_used_vouchers(): void
    {
        $admin = $this->admin();
        $unused = Voucher::factory()->count(2)->create();
        $used = Voucher::factory()->used()->create();

        $ids = [...$unused->modelKeys(), $used->id];

        $response = $this->actingAs($admin)
            ->delete(route('admin.vouchers.destroy-many'), ['ids' => $ids]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertSame(1, Voucher::query()->count());
        $this->assertDatabaseHas('vouchers', ['id' => $used->id]);
    }

    public function test_bulk_delete_rejects_unknown_ids(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->delete(route('admin.vouchers.destroy-many'), ['ids' => [9999]])
            ->assertSessionHasErrors('ids.0');
    }

    public function test_generator_codes_are_always_readable(): void
    {
        $code = VoucherCodeGenerator::makeCode();

        $this->assertSame(VoucherCodeGenerator::LENGTH, strlen($code));
        $this->assertSame(0, preg_match('/[01OI]/', $code));
        $this->assertSame(Str::upper($code), $code);
    }
}
