<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Models\Order;

/**
 * Who may open an order's own pages (thank-you, payment, tracking): the holder of its secret key.
 * The key works once in the address; after that this browser's session remembers it, so the key can
 * be taken out of the address bar before any ad pixel reads the page address.
 */
final class OrderPageAccess
{
    private const SESSION = 'hs_order_pages';

    public static function order(string $number, string $key): ?Order
    {
        $order = $number === '' ? null : Order::query()->where('order_number', $number)->first();
        if (! $order) {
            return null;
        }
        $known = array_values(array_filter((array) session(self::SESSION, []), 'is_int'));
        if ($key === '') {
            return in_array($order->id, $known, true) ? $order : null;
        }
        if (! hash_equals((string) $order->tracking_key, $key)) {
            return null;
        }
        if (! in_array($order->id, $known, true)) {
            session()->put(self::SESSION, array_slice([$order->id, ...$known], 0, 20));
        }

        return $order;
    }
}
