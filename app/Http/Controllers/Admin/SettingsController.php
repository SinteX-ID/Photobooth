<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\BrandingStorage;
use App\Support\PublicAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    /**
     * Every key the admin form owns. Also used to clear the cache after a save.
     */
    public const KEYS = [
        'business_name',
        'countdown_seconds',
        'retention_days',
        'video_enabled',
        'video_max_seconds',
        'video_audio',
        'public_base_url',
        'print_copies_default',
        'print_two_up',
        'review_before_print',
        'require_voucher',
        'operator_pin_hash',
        'logo_path',
    ];

    /** Defaults mirror the public API so both views agree. */
    public const DEFAULTS = [
        'business_name' => 'Nama Usaha',
        'countdown_seconds' => 3,
        'retention_days' => 7,
        'video_enabled' => 1,
        'video_max_seconds' => 15,
        'video_audio' => 0,
        'public_base_url' => '',
        'print_copies_default' => 1,
        'print_two_up' => 0,
        'review_before_print' => 0,
        'require_voucher' => 0,
        'operator_pin_hash' => null,
        'logo_path' => null,
    ];

    public function edit(): View
    {
        $values = [];

        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = Setting::get($key, $default);
        }

        // The hash never reaches the view: the form only needs to know whether
        // a PIN is configured.
        $hasPin = is_string($values['operator_pin_hash']) && $values['operator_pin_hash'] !== '';
        unset($values['operator_pin_hash']);

        return view('admin.settings.index', [
            'values' => $values,
            'hasPin' => $hasPin,
            'logoUrl' => PublicAsset::url($values['logo_path']),
        ]);
    }

    public function update(
        UpdateSettingsRequest $request,
        BrandingStorage $branding,
    ): RedirectResponse {
        // Read the current logo from the database, never from the request.
        $previousLogo = Setting::get('logo_path', null);

        $logo = $request->file('logo');
        // A new upload always wins over the "remove" checkbox.
        $removeLogo = $request->boolean('logo_remove') && ! ($logo instanceof UploadedFile);
        $pin = $request->input('operator_pin');
        $removePin = $request->boolean('operator_pin_remove') && ! (is_string($pin) && $pin !== '');

        $storedLogo = $logo instanceof UploadedFile
            ? $branding->store($logo)
            : null;

        try {
            DB::transaction(function () use ($request, $storedLogo, $removeLogo, $pin, $removePin): void {
                Setting::put('business_name', $request->string('business_name')->toString());
                Setting::put('countdown_seconds', $request->integer('countdown_seconds'));
                Setting::put('retention_days', $request->integer('retention_days'));
                Setting::put('video_enabled', $request->boolean('video_enabled'));
                Setting::put('video_max_seconds', $request->integer('video_max_seconds'));
                Setting::put('video_audio', $request->boolean('video_audio'));
                Setting::put('public_base_url', $request->input('public_base_url'));
                Setting::put('print_copies_default', $request->integer('print_copies_default'));
                Setting::put('print_two_up', $request->boolean('print_two_up'));
                Setting::put('review_before_print', $request->boolean('review_before_print'));
                Setting::put('require_voucher', $request->boolean('require_voucher'));

                if ($removePin) {
                    Setting::put('operator_pin_hash', null);
                } elseif (is_string($pin) && $pin !== '') {
                    Setting::put('operator_pin_hash', Hash::make($pin));
                }

                if ($removeLogo) {
                    Setting::put('logo_path', null);
                } elseif ($storedLogo !== null) {
                    Setting::put('logo_path', $storedLogo);
                }
            });
        } catch (Throwable $exception) {
            // Do not leave the freshly written logo behind when the save fails.
            if ($storedLogo !== null) {
                $branding->delete($storedLogo);
            }

            // The writes above may have touched the cache before the rollback.
            Setting::forgetMany(self::KEYS);

            throw $exception;
        }

        // Drop any cached copies so the booth reads the new values immediately.
        Setting::forgetMany(self::KEYS);

        if (is_string($previousLogo) && $previousLogo !== '' && ($storedLogo !== null || $removeLogo)) {
            $branding->delete($previousLogo);
        }

        $messages = ['Pengaturan disimpan.'];

        if ($logo instanceof UploadedFile) {
            $messages[] = 'Logo diperbarui.';
        }

        if ($removeLogo) {
            $messages[] = 'Logo dihapus.';
        }

        if ($removePin) {
            $messages[] = 'PIN operator dihapus.';
        } elseif (is_string($pin) && $pin !== '') {
            $messages[] = 'PIN operator diperbarui.';
        }

        return redirect()
            ->route('admin.settings.index')
            ->with('status', implode(' ', $messages));
    }
}
