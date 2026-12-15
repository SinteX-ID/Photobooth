<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\Frame;
use App\Models\User;
use App\Support\FrameLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminFramesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /**
     * Build a real 1200x1800 PNG with an opaque border and transparent slot
     * holes, exactly what a correct overlay looks like.
     */
    private function overlayPng(int $width = 1200, int $height = 1800, bool $fillSlotOne = false): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, $width, $height, $transparent);

        imagealphablending($image, true);
        $white = imagecolorallocate($image, 255, 255, 255);
        // Border so the file is a real overlay rather than a blank canvas.
        imagefilledrectangle($image, 0, 0, $width, 20, $white);
        imagefilledrectangle($image, 0, $height - 20, $width, $height, $white);

        if ($fillSlotOne) {
            $slot = FrameLayout::default()['slots'][0];
            imagefilledrectangle(
                $image,
                $slot['x'],
                $slot['y'],
                $slot['x'] + $slot['width'],
                $slot['y'] + $slot['height'],
                $white,
            );
        }

        imagealphablending($image, false);

        $path = tempnam(sys_get_temp_dir(), 'overlay').'.png';
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'overlay.png', 'image/png', null, true);
    }

    public function test_guests_and_non_admins_cannot_reach_frame_management(): void
    {
        $this->get('/admin/frames')->assertRedirect(route('admin.login'));

        $user = User::factory()->create(['is_admin' => false]);
        $frame = Frame::factory()->create();

        $this->actingAs($user)->get('/admin/frames')->assertForbidden();
        $this->actingAs($user)
            ->post('/admin/frames', [
                'name' => 'Nope',
                'photo_mode' => 'both',
                'overlay' => $this->overlayPng(),
            ])
            ->assertForbidden();
        $this->actingAs($user)
            ->patch(route('admin.frames.active', $frame), ['is_active' => '0'])
            ->assertForbidden();
        $this->actingAs($user)->delete(route('admin.frames.destroy', $frame))->assertForbidden();
    }

    public function test_index_lists_frames_in_sort_order(): void
    {
        $admin = $this->admin();
        Frame::factory()->create(['name' => 'Second Frame', 'sort_order' => 2]);
        Frame::factory()->create(['name' => 'First Frame', 'sort_order' => 1]);

        $response = $this->actingAs($admin)->get('/admin/frames');

        $response->assertOk();
        $response->assertSeeInOrder(['First Frame', 'Second Frame']);
    }

    public function test_valid_overlay_is_stored_and_starts_inactive(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/frames', [
            'name' => 'Frame Baru',
            'photo_mode' => '8',
            'overlay' => $this->overlayPng(),
        ]);

        $response->assertRedirect(route('admin.frames.index'));
        $response->assertSessionHas('status');

        $frame = Frame::query()->where('name', 'Frame Baru')->firstOrFail();

        $this->assertFalse($frame->is_active);
        $this->assertEquals('8', $frame->photo_mode);
        $this->assertStringStartsWith('frames/frame-baru-', $frame->overlay_path);
        $this->assertSame(FrameLayout::default()['slots'], $frame->layout_json['slots']);
        Storage::disk('public')->assertExists($frame->overlay_path);
    }

    public function test_overlay_with_an_opaque_slot_centre_is_rejected(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/frames', [
            'name' => 'Rusak',
            'photo_mode' => 'both',
            'overlay' => $this->overlayPng(1200, 1800, true),
        ]);

        $response->assertSessionHasErrors('overlay');
        $this->assertStringContainsString('slot 1', (string) session('errors')->first('overlay'));
        $this->assertDatabaseMissing('frames', ['name' => 'Rusak']);
        $this->assertCount(0, Storage::disk('public')->allFiles('frames'));
    }

    public function test_overlay_with_wrong_dimensions_is_rejected(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/frames', [
            'name' => 'Kecil',
            'photo_mode' => 'both',
            'overlay' => $this->overlayPng(600, 900),
        ]);

        $response->assertSessionHasErrors('overlay');
        $this->assertStringContainsString('600x900', (string) session('errors')->first('overlay'));
        $this->assertDatabaseMissing('frames', ['name' => 'Kecil']);
    }

    public function test_non_png_overlay_is_rejected(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/frames', [
            'name' => 'Bukan PNG',
            'photo_mode' => 'both',
            'overlay' => UploadedFile::fake()->image('overlay.jpg', 1200, 1800),
        ]);

        $response->assertSessionHasErrors('overlay');
        $this->assertDatabaseMissing('frames', ['name' => 'Bukan PNG']);
    }

    public function test_overlay_larger_than_four_megabytes_is_rejected(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/frames', [
            'name' => 'Besar',
            'photo_mode' => 'both',
            'overlay' => UploadedFile::fake()->create('overlay.png', 5000, 'image/png'),
        ]);

        $response->assertSessionHasErrors('overlay');
        $this->assertDatabaseMissing('frames', ['name' => 'Besar']);
    }

    public function test_activation_is_persisted(): void
    {
        $admin = $this->admin();
        $frame = Frame::factory()->create(['is_active' => false]);
        Storage::disk('public')->put($frame->overlay_path, 'png');

        $this->actingAs($admin)
            ->patch(route('admin.frames.active', $frame), ['is_active' => '1'])
            ->assertSessionHas('status');

        $this->assertTrue($frame->fresh()->is_active);
    }

    public function test_last_active_frame_cannot_be_deactivated_or_deleted(): void
    {
        $admin = $this->admin();
        $frame = Frame::factory()->create(['is_active' => true]);
        Storage::disk('public')->put($frame->overlay_path, 'png');

        $this->actingAs($admin)
            ->patch(route('admin.frames.active', $frame), ['is_active' => '0'])
            ->assertSessionHas('error');

        $this->assertTrue($frame->fresh()->is_active);

        $this->actingAs($admin)
            ->delete(route('admin.frames.destroy', $frame))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('frames', ['id' => $frame->id]);
    }

    public function test_reorder_persists_the_new_sort_order(): void
    {
        $admin = $this->admin();
        $first = Frame::factory()->create(['sort_order' => 1]);
        $second = Frame::factory()->create(['sort_order' => 2]);
        $third = Frame::factory()->create(['sort_order' => 3]);

        $this->actingAs($admin)
            ->postJson(route('admin.frames.reorder'), ['ids' => [$third->id, $first->id, $second->id]])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(1, $third->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
        $this->assertSame(3, $second->fresh()->sort_order);
    }

    public function test_reorder_rejects_unknown_ids(): void
    {
        $admin = $this->admin();
        Frame::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.frames.reorder'), ['ids' => [9999]])
            ->assertStatus(422);
    }

    public function test_delete_removes_the_file_then_the_row_and_keeps_sessions(): void
    {
        $admin = $this->admin();
        $frame = Frame::factory()->create(['is_active' => false]);
        Storage::disk('public')->put($frame->overlay_path, 'png');

        $session = BoothSession::factory()->create(['frame_id' => $frame->id]);

        $this->actingAs($admin)
            ->delete(route('admin.frames.destroy', $frame))
            ->assertSessionHas('status');

        Storage::disk('public')->assertMissing($frame->overlay_path);
        $this->assertDatabaseMissing('frames', ['id' => $frame->id]);
        $this->assertNull($session->fresh()->frame_id);
    }
}
