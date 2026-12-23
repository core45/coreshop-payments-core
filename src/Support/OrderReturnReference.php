<?php

declare(strict_types=1);

namespace Core45\Payments\Support;

use App\Models\Order;
use Illuminate\Http\Request;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Identifies the order a customer returns from a payment gateway with, without the session.
 *
 * The checkout success page used to find the order only through session('order_session_id').
 * A customer who pays in a bank app, with BLIK on another device, or whose session cookie
 * expired came back with no session and landed on the homepage. Each gateway now carries
 * this reference in its browser return URL, and the return handlers forward it to the
 * checkout success/failed pages.
 *
 * The reference is the order uuid plus an HMAC of it. The uuid is printed and shared, so
 * it proves nothing; the signature proves that the shop gave this link to the customer, and
 * a host may show the customer's data for it. So never sign the reference of an order that
 * was found only by a uuid from the request. It signs only the uuid, not the whole URL, so
 * it survives the query parameters gateways append and the locale redirects of the
 * localized route group.
 */
final class OrderReturnReference
{
    public const string ORDER_PARAMETER = 'order';

    public const string SIGNATURE_PARAMETER = 'order_signature';

    /**
     * @return array{order: string, order_signature: string}
     */
    public static function parametersFor(Order $order): array
    {
        return [
            self::ORDER_PARAMETER => (string) $order->uuid,
            self::SIGNATURE_PARAMETER => self::sign((string) $order->uuid),
        ];
    }

    /**
     * Append the reference to an existing URL, keeping any query string it already has.
     */
    public static function appendTo(string $url, Order $order): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.http_build_query(self::parametersFor($order));
    }

    /**
     * URL of a named route carrying the reference, in the language the order was placed in.
     *
     * Without the locale, a customer who lost the session would be redirected by the
     * localized route group to the default locale instead of the one they shopped in.
     */
    public static function localizedRoute(string $routeName, Order $order): string
    {
        $url = route($routeName, self::parametersFor($order));
        $locale = $order->locale ?? null;

        if (!is_string($locale) || !array_key_exists($locale, LaravelLocalization::getSupportedLocales())) {
            return $url;
        }

        $localizedUrl = LaravelLocalization::getLocalizedURL($locale, $url);

        return is_string($localizedUrl) ? $localizedUrl : $url;
    }

    /**
     * The order a valid reference in the request points to, or null.
     */
    public static function resolve(Request $request): ?Order
    {
        $uuid = $request->query(self::ORDER_PARAMETER);
        $signature = $request->query(self::SIGNATURE_PARAMETER);

        if (!is_string($uuid) || $uuid === '' || !is_string($signature)) {
            return null;
        }

        if (!hash_equals(self::sign($uuid), $signature)) {
            return null;
        }

        return Order::whereUuid($uuid)->first();
    }

    private static function sign(string $uuid): string
    {
        return hash_hmac('sha256', 'order-return|'.$uuid, (string) config('app.key'));
    }
}
