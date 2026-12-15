<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\VerifyOperatorRequest;
use App\Models\Setting;
use App\Support\ApiResponse;
use App\Support\SessionToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class OperatorVerifyController
{
    /**
     * Check the operator PIN and return a token that lets the kiosk start
     * voucher-free sessions for the operator token lifetime.
     */
    public function store(VerifyOperatorRequest $request): JsonResponse
    {
        $hash = (string) Setting::get('operator_pin_hash', '');

        if (trim($hash) === '') {
            return ApiResponse::error(
                'operator_unavailable',
                'PIN operator belum diatur. Atur PIN di panel admin terlebih dahulu.',
                403,
            );
        }

        $pin = (string) $request->validated('pin');

        if (! Hash::check($pin, $hash)) {
            // Same shape as a validation error so the keypad can show the
            // message next to the PIN dots.
            return ApiResponse::error('invalid_pin', 'PIN salah. Coba lagi.', 422, [
                'pin' => ['PIN salah. Coba lagi.'],
            ]);
        }

        return ApiResponse::ok([
            'purpose' => SessionToken::PURPOSE_OPERATOR,
            'token' => SessionToken::issue(SessionToken::PURPOSE_OPERATOR, [], SessionToken::TTL_OPERATOR),
            'expires_in' => SessionToken::TTL_OPERATOR,
        ]);
    }
}
