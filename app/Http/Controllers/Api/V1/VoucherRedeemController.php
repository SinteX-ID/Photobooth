<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\RedeemVoucherRequest;
use App\Services\VoucherService;
use App\Support\ApiResponse;
use App\Support\SessionToken;
use Illuminate\Http\JsonResponse;

class VoucherRedeemController
{
    /**
     * Reserve a voucher code and hand the kiosk a short-lived token. The upload
     * endpoint requires that token, so a code cannot be reused.
     */
    public function store(RedeemVoucherRequest $request, VoucherService $vouchers): JsonResponse
    {
        $voucher = $vouchers->redeem($request->validated('code'));

        return ApiResponse::ok([
            'purpose' => SessionToken::PURPOSE_VOUCHER,
            'token' => SessionToken::issue(
                SessionToken::PURPOSE_VOUCHER,
                ['vid' => (int) $voucher->id],
                SessionToken::TTL_VOUCHER,
            ),
            'expires_in' => SessionToken::TTL_VOUCHER,
        ]);
    }
}
