<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Orders\OrderPageAccess;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * Order confirmation page. Requires the secret tracking key from the
     * redirect link (or a browser that already opened it: OrderPageAccess), so
     * order numbers alone never reveal someone's order.
     */
    public function thanks(Request $request, string $order): View
    {
        $model = OrderPageAccess::order($order, (string) $request->query('key', ''));
        abort_unless($model !== null, 404);
        $model->load('items', 'zone');

        return view('storefront.thanks', ['order' => $model]);
    }
}
