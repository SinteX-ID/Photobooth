<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteSessionsRequest;
use App\Http\Requests\DownloadSessionRequest;
use App\Http\Requests\GalleryIndexRequest;
use App\Models\BoothSession;
use App\Services\BoothSessionCleaner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GalleryController extends Controller
{
    /** Sessions per gallery page. */
    private const PER_PAGE = 24;

    public function index(GalleryIndexRequest $request): View
    {
        $from = $request->validated('from');
        $to = $request->validated('to');

        $sessions = BoothSession::query()
            ->with('frame:id,name')
            ->when($from, fn ($query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($to, fn ($query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.gallery.index', [
            'sessions' => $sessions,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function show(BoothSession $session): View
    {
        $disk = Storage::disk('local');

        return view('admin.gallery.show', [
            'session' => $session->load('frame:id,name'),
            'hasPhoto' => $disk->exists($session->photo_path),
            'hasVideo' => $session->video_path !== null && $disk->exists($session->video_path),
            'expired' => $session->expires_at !== null && $session->expires_at->isPast(),
        ]);
    }

    /**
     * Small grid thumbnail generated on the fly. The originals stay private and
     * are never copied into public/.
     */
    public function thumbnail(BoothSession $session): Response
    {
        $disk = Storage::disk('local');

        abort_unless($disk->exists($session->photo_path), 404);

        $contents = $disk->get($session->photo_path);
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        abort_if($source === false, 404);

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $targetWidth = 240;
        $targetHeight = 360;

        // Cover-crop, never stretch.
        $scale = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
        $cropWidth = max(1, (int) round($targetWidth / $scale));
        $cropHeight = max(1, (int) round($targetHeight / $scale));
        $sourceX = max(0, (int) round(($sourceWidth - $cropWidth) / 2));
        $sourceY = max(0, (int) round(($sourceHeight - $cropHeight) / 2));

        $thumb = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($thumb === false) {
            imagedestroy($source);

            abort(404);
        }

        imagecopyresampled(
            $thumb,
            $source,
            0,
            0,
            $sourceX,
            $sourceY,
            $targetWidth,
            $targetHeight,
            $cropWidth,
            $cropHeight,
        );

        ob_start();
        imagejpeg($thumb, null, 75);
        $jpeg = ob_get_clean();

        imagedestroy($source);
        imagedestroy($thumb);

        abort_unless(is_string($jpeg) && $jpeg !== '', 404);

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function photo(BoothSession $session): StreamedResponse
    {
        $disk = Storage::disk('local');

        abort_unless($disk->exists($session->photo_path), 404);

        return $disk->response($session->photo_path, 'photobooth-'.$session->code.'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Inline video with Range support so the operator can seek in the player.
     * Storage::response() cannot send Accept-Ranges, so use BinaryFileResponse.
     */
    public function video(BoothSession $session): BinaryFileResponse|StreamedResponse
    {
        $disk = Storage::disk('local');

        abort_if($session->video_path === null, 404);
        abort_unless($disk->exists($session->video_path), 404);

        $headers = [
            'Content-Type' => $this->videoContentType($session->video_path),
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (method_exists($disk, 'path')) {
            return response()->file($disk->path($session->video_path), $headers);
        }

        return $disk->response($session->video_path, null, $headers);
    }

    /**
     * Operator download of the original file. Unlike the public download page,
     * this never increments the visitor download counters.
     */
    public function download(DownloadSessionRequest $request, BoothSession $session): StreamedResponse
    {
        $disk = Storage::disk('local');

        if ($request->validated('type') === 'video') {
            abort_if($session->video_path === null, 404);
            abort_unless($disk->exists($session->video_path), 404);

            $extension = $this->videoExtension($session->video_path);

            return $disk->download(
                $session->video_path,
                'photobooth-'.$session->code.'.'.$extension,
                [
                    'Content-Type' => $this->videoContentType($session->video_path),
                    'Cache-Control' => 'private, no-store, max-age=0',
                ],
            );
        }

        abort_unless($disk->exists($session->photo_path), 404);

        return $disk->download($session->photo_path, 'photobooth-'.$session->code.'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function destroy(BoothSession $session, BoothSessionCleaner $cleaner): RedirectResponse
    {
        $code = $session->code;
        $result = $cleaner->delete([$session]);

        return $this->backToGallery()->with('status', sprintf(
            'Sesi %s dihapus (%d file).',
            $code,
            $result['files'],
        ));
    }

    public function destroyMany(DeleteSessionsRequest $request, BoothSessionCleaner $cleaner): RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $request->validated('ids'));

        $sessions = BoothSession::query()->whereIn('id', $ids)->get();
        $result = $cleaner->delete($sessions);

        return $this->backToGallery()->with('status', sprintf(
            '%d sesi dihapus (%d file).',
            $result['rows'],
            $result['files'],
        ));
    }

    /**
     * Always land on the gallery: using back() would return to the detail page
     * of the session that no longer exists after a deletion.
     */
    private function backToGallery(): RedirectResponse
    {
        return redirect()->route('admin.gallery.index');
    }

    private function videoExtension(?string $path): string
    {
        $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($extension, ['mp4', 'webm', 'mov'], true) ? $extension : 'mp4';
    }

    private function videoContentType(?string $path): string
    {
        return match ($this->videoExtension($path)) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            default => 'video/mp4',
        };
    }
}
