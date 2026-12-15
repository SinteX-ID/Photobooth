<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteVouchersRequest;
use App\Http\Requests\StoreVouchersRequest;
use App\Http\Requests\VoucherIndexRequest;
use App\Models\Setting;
use App\Models\Voucher;
use App\Services\VoucherCodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class VoucherController extends Controller
{
    /** Vouchers per admin page. */
    private const PER_PAGE = 50;

    /** Hard cap for a single printable sheet. */
    private const PRINT_LIMIT = 200;

    public function index(VoucherIndexRequest $request): View
    {
        $status = (string) ($request->validated('status') ?? 'all');

        $vouchers = Voucher::query()
            ->when($status === 'unused', fn ($query) => $query->whereNull('used_at'))
            ->when($status === 'used', fn ($query) => $query->whereNotNull('used_at'))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.vouchers.index', [
            'vouchers' => $vouchers,
            'status' => $status,
            'availableCount' => Voucher::query()->whereNull('used_at')->count(),
            'usedCount' => Voucher::query()->whereNotNull('used_at')->count(),
            'usedTodayCount' => Voucher::query()->whereDate('used_at', today())->count(),
            // Codes from the generation redirect, offered as "Cetak N kode baru".
            'printIds' => $this->parseIds($request->query('print')),
        ]);
    }

    public function store(StoreVouchersRequest $request, VoucherCodeGenerator $generator): RedirectResponse
    {
        $count = (int) $request->validated('count');
        $vouchers = $generator->generate($count);
        $ids = $vouchers->modelKeys();

        return redirect()
            ->route('admin.vouchers.index', ['print' => implode(',', $ids)])
            ->with('status', $count.' kode voucher baru dibuat. Cetak lembarnya lalu bagikan ke pengunjung.');
    }

    /**
     * Printable sheet. Opens with the given ids (the freshly generated batch by
     * default), otherwise every unused code, capped at PRINT_LIMIT.
     */
    public function print(VoucherIndexRequest $request): Response
    {
        $ids = $this->parseIds($request->query('ids'));

        if ($ids !== []) {
            $vouchers = Voucher::query()->whereKey($ids)->orderBy('id')->get();
        } else {
            $vouchers = Voucher::query()
                ->whereNull('used_at')
                ->orderBy('id')
                ->limit(self::PRINT_LIMIT)
                ->get();
        }

        return response()
            ->view('admin.vouchers.print', [
                'vouchers' => $vouchers,
                'businessName' => (string) Setting::get('business_name', 'Nama Usaha'),
            ])
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    public function destroy(Voucher $voucher): RedirectResponse
    {
        if ($voucher->used_at !== null) {
            return back()->with('error', 'Voucher yang sudah dipakai tidak bisa dihapus.');
        }

        $voucher->delete();

        return back()->with('status', 'Voucher dihapus.');
    }

    public function destroyMany(DeleteVouchersRequest $request): RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $request->validated('ids'));

        $used = Voucher::query()->whereKey($ids)->whereNotNull('used_at')->count();
        $deleted = Voucher::query()->whereKey($ids)->whereNull('used_at')->delete();

        $message = $deleted.' voucher dihapus.';

        if ($used > 0) {
            $message .= ' '.$used.' voucher terpakai dilewati.';
        }

        return back()->with('status', $message);
    }

    /**
     * Parse a comma separated id list from the query string, capped and deduped.
     *
     * @return list<int>
     */
    private function parseIds(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $ids = [];

        foreach (explode(',', $raw) as $value) {
            $value = trim($value);

            if ($value !== '' && ctype_digit($value)) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique(array_slice($ids, 0, self::PRINT_LIMIT)));
    }
}
