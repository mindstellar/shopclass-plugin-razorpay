<?php
/*
 * This file is part of the Razorpay Payment plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The pay and return pages for a guest order and for an account order, against core's real
 * billing layer and a scratch database, with Razorpay faked. On a core before guest orders only
 * the account part runs.
 *
 * Needs core's scratch MySQL (see core's tests/lib/scratchdb.php). Usage:
 *   SHOPCLASS_CORE=/path/to/core php tests/integration/guest.php
 */

$core = rtrim(getenv('SHOPCLASS_CORE') ?: dirname(__DIR__, 3) . '/shopclass', '/');
require_once $core . '/tests/lib/boot.php';
require_once $core . '/tests/lib/harness.php';
require_once $core . '/tests/lib/api-admin-kit.php';

$admin = api_admin_boot('osc_razorpay_guest');

if (!function_exists('osc_route_url')) {
    function osc_route_url($id, $args = array())
    {
        return WEB_PATH . 'index.php?page=route&route=' . $id . ($args === array() ? '' : '&' . http_build_query($args));
    }
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'mindstellar\\razorpay\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        require __DIR__ . '/../../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});
require_once __DIR__ . '/../lib/fakes.php';

use mindstellar\billing\Billing;
use mindstellar\billing\Order;
use mindstellar\billing\OrderStore;
use mindstellar\billing\PaymentGatewayRegistry;
use mindstellar\razorpay\CoreOrderStore;
use mindstellar\razorpay\Plugin;
use mindstellar\razorpay\RazorpayGateway;
use mindstellar\razorpay\Signature;

seed_locale($admin);
seed_currency($admin, 'INR');
foreach (array('enabled_users' => '1', 'language' => 'en_US', 'currency' => 'INR', 'billing_currency' => 'INR', 'rewriteEnabled' => '0') as $k => $v) {
    osc_set_preference($k, $v, 'osclass', 'STRING');
}
osc_set_preference(Billing::PREF_ENABLED, '1', Billing::PREF_GROUP, 'BOOLEAN');
scratchdb_forget_cache();
osc_reset_preferences();

$http    = new FakeHttp();
$store   = new CoreOrderStore();
$gateway = new RazorpayGateway(fake_config(), $http, $store, static fn (): array => array('', ''), null, static function (string $id): void {
});
PaymentGatewayRegistry::getInstance()->register($gateway);

$tom = seed_user($admin, 'tom', 'tom@example.test');
$ann = seed_user($admin, 'ann', 'ann@example.test');

$guests = function_exists('osc_billing_can_view_order');
$goods  = static fn (int $userId): Order => OrderStore::create($userId, RazorpayGateway::ID, 499_000_000, 'INR', 0, array(
    '_kind'  => 'goods',
    '_label' => 'Linen tee',
    '_buyer' => $userId === 0 ? array('email' => 'gail@example.test', 'name' => 'Gail Guest', 'phone' => '') : array('email' => 'tom@example.test', 'name' => '', 'phone' => ''),
));
$status = static fn (Order $order): string => OrderStore::find($order->getId())->getStatus();
/** Sign in as $userId (0: signed out) and send `key` as a request parameter. */
$visit = static function (int $userId, string $key = ''): void {
    test_sign_in_user($userId > 0 ? User::getInstance()->findByPrimaryKey($userId) : null);
    $_GET     = $key === '' ? array() : array('key' => $key);
    $_REQUEST = $_GET;
    Params::init();
};
/** Start checkout as the buyer would, and give back the pay page URL. */
$checkout = static function (Order $order) use ($gateway, $http): string {
    if ($order->getUserId() === 0) {
        // The request that places a guest order may hand its key to the gateway.
        \mindstellar\billing\OrderLink::grant($order);
    }
    $http->on('POST', 'orders', 200, array('id' => 'order_Test' . $order->getId(), 'entity' => 'order', 'amount' => 49900, 'currency' => 'INR', 'status' => 'created'));
    $url = (string) $gateway->createCheckout($order)->getPayload();
    $http->on('GET', 'payments/pay_Test' . $order->getId(), 200, payment($order));

    return $url;
};
$keyOf = static function (string $url): string {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    return (string) ($q['key'] ?? '');
};
$pay  = static fn (Order $order): ?array => Plugin::payView($gateway, $store, $order->getId(), (int) osc_logged_user_id());
$back = static fn (Order $order): string => Plugin::returnTarget(
    $gateway,
    $store,
    $order->getId(),
    'order_Test' . $order->getId(),
    'pay_Test' . $order->getId(),
    Signature::signCheckout('order_Test' . $order->getId(), 'pay_Test' . $order->getId(), KEY_SECRET)
);
$asked = static fn (): int => count(array_filter($http->requests, static fn (array $r): bool => $r['method'] === 'GET'));

harness_section('a guest order');

if (!$guests) {
    check('skipped: this core has no guest orders', true);
} else {
    $order = $goods(0);
    $other = $goods(0);
    $url   = $checkout($order);
    $key   = $keyOf($url);
    check('the pay page URL carries the order\'s key', $key !== '' && hash_equals(osc_billing_order_key($order->getId()), $key), $url);
    pin('the gateway is offered to guests', true, $gateway instanceof \mindstellar\billing\GuestGateway);

    $visit(0, \mindstellar\billing\OrderLink::key($other));
    pin('the pay page refuses another guest order\'s key', null, $pay($order));
    $visit(0);
    pin('and a visitor with no key', null, $pay($order));
    $visit($ann);
    pin('and a signed-in user who is not the buyer', null, $pay($order));
    $visit(0, $key);
    $view = $pay($order);
    pin('the buyer with the key gets it', 'order_Test' . $order->getId(), $view['options']['order_id'] ?? null);
    pin('Razorpay is given the e-mail and name from checkout', array('name' => 'Gail Guest', 'email' => 'gail@example.test'), $view['options']['prefill'] ?? null);
    pin('the page posts back with the key', $key, $keyOf((string) ($view['returnUrl'] ?? '')));

    $calls = $asked();
    $visit(0);
    pin('a return with no key is sent to sign in', osc_user_login_url(), $back($order));
    $visit(0, \mindstellar\billing\OrderLink::key($other));
    pin('another guest order\'s key is refused', osc_billing_orders_url(), $back($order));
    $visit(0, substr($key, 0, -2) . (substr($key, -2) === 'AA' ? 'BB' : 'AA'));
    pin('a changed key is refused', osc_billing_orders_url(), $back($order));
    $visit($ann);
    pin('a signed-in user who is not the buyer is refused', osc_billing_orders_url(), $back($order));
    pin('none of them asked Razorpay or settled it', array($calls, Order::STATUS_PENDING), array($asked(), $status($order)));

    $visit(0, $key);
    $to = $back($order);
    pin('the buyer with the key pays', Order::STATUS_PAID, $status($order));
    pin('and goes back to the order\'s own page', osc_billing_order_return_url($order->getId()), $to);
    $visit(0, $keyOf($to));
    check('which opens with the key it carries', osc_billing_can_view_order($order->getId()));
}

harness_section('an account order');

$mine = $goods($tom);
$url  = $checkout($mine);
pin('the pay page URL carries no key', '', $keyOf($url));
$visit($ann);
pin('another user cannot open its pay page', null, $pay($mine));
$visit($tom);
$view = $pay($mine);
pin('the owner can, with the e-mail filled in as before', array('email' => 'tom@example.test'), $view['options']['prefill'] ?? null);
pin('and posts back with no key', '', $keyOf((string) ($view['returnUrl'] ?? '')));
$calls = $asked();
$visit(0);
pin('signed out, the buyer is sent to sign in', osc_user_login_url(), $back($mine));
$visit($ann);
pin('another user is refused', osc_billing_orders_url(), $back($mine));
if ($guests) {
    $guest = $goods(0);
    $visit($ann, \mindstellar\billing\OrderLink::key($guest));
    pin('so is another user holding a guest order\'s key', osc_billing_orders_url(), $back($mine));
}
pin('none of them asked Razorpay', array($calls, Order::STATUS_PENDING), array($asked(), $status($mine)));
$visit($tom);
$to = $back($mine);
pin('the owner pays', Order::STATUS_PAID, $status($mine));
pin('and goes back as before', osc_billing_order_return_url($mine->getId()), $to);
pin('with no key on the way', '', $keyOf($to));

exit(harness_result());
