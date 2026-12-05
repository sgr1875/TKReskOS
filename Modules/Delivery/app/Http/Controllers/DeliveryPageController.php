<?php

namespace Modules\Delivery\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeliveryPageController extends Controller
{
    /** Staff pages now live in the admin app (sign-in and permissions handled there). */
    public function dispatch(): RedirectResponse
    {
        return redirect('/admin/delivery/dispatch');
    }

    public function drivers(): RedirectResponse
    {
        return redirect('/admin/delivery/drivers');
    }

    public function rider(): View
    {
        return view('delivery::rider', ['branchId' => $this->defaultBranchId()]);
    }

    public function join(): View
    {
        return view('delivery::join', ['branchId' => $this->defaultBranchId()]);
    }

    private function defaultBranchId(): int
    {
        return (int) DB::table('branches')->orderBy('id')->value('id');
    }

    private function branchId(Request $request): int
    {
        $requested = (int) $request->query('branch_id', 0);
        if ($requested > 0 && DB::table('branches')->where('id', $requested)->exists()) {
            return $requested;
        }

        return (int) DB::table('branches')->orderBy('id')->value('id');
    }
}
