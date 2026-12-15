<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderFramesRequest;
use App\Http\Requests\StoreFrameRequest;
use App\Http\Requests\UpdateFrameActiveRequest;
use App\Models\Frame;
use App\Services\FrameOverlayStorage;
use App\Support\FrameLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class FrameController extends Controller
{
    public function index(): View
    {
        $frames = Frame::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.frames.index', [
            'frames' => $frames,
            'slots' => FrameLayout::default()['slots'],
            'activeCount' => $frames->where('is_active', true)->count(),
        ]);
    }

    /**
     * New frames start inactive: the operator checks the slot alignment in the
     * admin panel and activates the frame only after that.
     */
    public function store(StoreFrameRequest $request, FrameOverlayStorage $storage): RedirectResponse
    {
        $name = $request->string('name')->toString();
        $path = $storage->store($request->file('overlay'), $name);

        try {
            $frame = Frame::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'overlay_path' => $path,
                'thumb_path' => null,
                'layout_json' => FrameLayout::default(),
                'photo_mode' => $request->string('photo_mode')->toString(),
                'sort_order' => ((int) Frame::query()->max('sort_order')) + 1,
                'is_active' => false,
            ]);
        } catch (Throwable $exception) {
            // Never leave an orphan image behind when the insert fails.
            $storage->delete($path);

            throw $exception;
        }

        return redirect()
            ->route('admin.frames.index')
            ->with('status', "Frame \"{$frame->name}\" ditambahkan sebagai nonaktif. Periksa posisi slot, lalu aktifkan.");
    }

    public function updateActive(UpdateFrameActiveRequest $request, Frame $frame): RedirectResponse
    {
        $active = $request->boolean('is_active');

        if (! $active && $frame->is_active && $this->activeFrameCount() <= 1) {
            return back()->with('error', 'Minimal satu frame harus aktif agar booth bisa dipakai.');
        }

        if ($active && ! Storage::disk('public')->exists($frame->overlay_path)) {
            return back()->with('error', 'File overlay frame ini tidak ditemukan. Unggah ulang sebelum mengaktifkan.');
        }

        $frame->is_active = $active;
        $frame->save();

        return back()->with('status', $active ? 'Frame diaktifkan.' : 'Frame dinonaktifkan.');
    }

    public function reorder(ReorderFramesRequest $request): JsonResponse|RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $request->input('ids'));

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                Frame::query()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'data' => ['ids' => $ids]]);
        }

        return back()->with('status', 'Urutan frame disimpan.');
    }

    public function destroy(Frame $frame, FrameOverlayStorage $storage): RedirectResponse
    {
        if ($frame->is_active && $this->activeFrameCount() <= 1) {
            return back()->with('error', 'Frame aktif terakhir tidak bisa dihapus. Aktifkan frame lain dulu.');
        }

        // Files first: the filesystem has no transaction.
        $storage->delete($frame->overlay_path);
        $frame->delete();

        return back()->with('status', 'Frame dihapus.');
    }

    private function activeFrameCount(): int
    {
        return Frame::query()->where('is_active', true)->count();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'frame';
        $slug = $base;
        $suffix = 2;

        while (Frame::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
