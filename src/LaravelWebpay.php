<?php

namespace SextaNet\LaravelWebpay;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use SextaNet\LaravelWebpay\Exceptions\MissingProductionKeys;
use SextaNet\LaravelWebpay\Exceptions\SandboxNotInstalled;
use SextaNet\LaravelWebpay\Models\WebpayOrder;
use SextaNet\LaravelWebpay\Traits\StoreDB;
use SextaNet\TransbankSandbox\TransbankSandbox;
use SextaNet\TransbankSandbox\WebpaySandbox;
use Transbank\Contracts\RequestService;
use Transbank\Webpay\Options;
use Transbank\Webpay\WebpayPlus\Transaction;

class LaravelWebpay
{
    protected static string $api_key = '579B532A7440BB0C9079DED94D31EA1615BACEB56610332264630D42D0A36B1C';

    protected static string $commerce_code = '597055555532';

    protected const REQUEST_SERVICE = 'laravel-webpay.request-service';

    use StoreDB;

    public static function useRequestService(?RequestService $service): void
    {
        $service
            ? app()->instance(static::REQUEST_SERVICE, $service)
            : app()->forgetInstance(static::REQUEST_SERVICE);
    }

    public static function fakeSandbox(): WebpaySandbox
    {
        if (! class_exists(TransbankSandbox::class)) {
            throw new SandboxNotInstalled;
        }

        $sandbox = TransbankSandbox::enable();

        if (! app()->bound(static::REQUEST_SERVICE)) {
            static::useRequestService($sandbox->requestService());

            $sandbox->whenDisabled(fn () => static::useRequestService(null));
        }

        return new WebpaySandbox($sandbox);
    }

    public static function instance(): Transaction
    {
        if (app()->bound(static::REQUEST_SERVICE)) {
            return new Transaction(new Options(static::$api_key, static::$commerce_code, Options::ENVIRONMENT_INTEGRATION), app(static::REQUEST_SERVICE));
        }

        return config('webpay.in_production')
            ? static::createTransactionForProduction()
            : static::createTransactionForIntegration();
    }

    protected static function createTransactionForIntegration(): Transaction
    {
        return Transaction::buildForIntegration(static::$api_key, static::$commerce_code);
    }

    protected static function createTransactionForProduction(): Transaction
    {
        static::checkProductionKeys();

        return Transaction::buildForProduction(config('webpay.secret_key'), config('webpay.commerce_code'));
    }

    protected static function hasKeys(): bool
    {
        return config('webpay.commerce_code') && config('webpay.secret_key');
    }

    public static function checkProductionKeys(): ?MissingProductionKeys
    {
        if (! static::hasKeys()) {
            throw new MissingProductionKeys;
        }

        return null;
    }

    public static function create(Model $orderClass): View
    {
        $order = static::storeOrder($orderClass);

        $response = static::instance()->create(
            $orderClass->buy_order,
            $orderClass->session_id,
            $orderClass->amount,
            route('webpay.response'),
        );

        $token = $response->getToken();
        $url = $response->getUrl();

        $order->addTokenWithUrl($token, $url);

        return view('webpay::helpers.redirect', compact('order'));
    }

    public static function commit(string $token)
    {
        $commit = static::instance()
            ->commit($token);

        $store = static::storeResponse($commit);

        if ($commit->isApproved()) {
            static::forgetUrls();

            return static::responseApproved($store);
        }

        return static::responseRejected();
    }

    public static function responseApproved($store)
    {
        return $store->order->orderable->markAsPaidWithWebpay();
    }

    public static function responseCancelled()
    {
        $token = request('TBK_TOKEN');
        $order = WebpayOrder::findByToken($token)->first();

        return self::getCancelledUrl()
            ?? $order->orderable->showDefaultCancelledView();

        // $session = request('TBK_ID_SESION');

        // return view('webpay::responses.cancelled', compact('order', 'session'));
    }

    public static function responseRejected()
    {
        $token = request('token_ws');
        $order = WebpayOrder::findByToken($token)->first();

        return self::getRejectedUrl()
            ?? $order->orderable->showDefaultRejectedView();
    }

    public static function setUrlByType(string $type, string $url): void
    {
        session()->put($type, $url);
    }

    public static function getUrlByType(string $type): ?RedirectResponse
    {
        $url = session()->pull($type);

        static::forgetUrls();

        return $url ? redirect($url) : null;
    }

    public static function forgetUrls(): void
    {
        session()->forget([
            config('webpay.sessions.cancelled_url'),
            config('webpay.sessions.rejected_url'),
        ]);
    }

    public static function setCancelledUrl(string $url): void
    {
        self::setUrlByType(config('webpay.sessions.cancelled_url'), $url);
    }

    public static function getCancelledUrl(): ?RedirectResponse
    {
        return self::getUrlByType(config('webpay.sessions.cancelled_url'));
    }

    public static function setRejectedUrl(string $url): void
    {
        self::setUrlByType(config('webpay.sessions.rejected_url'), $url);
    }

    public static function getRejectedUrl(): ?RedirectResponse
    {
        return self::getUrlByType(config('webpay.sessions.rejected_url'));
    }
}
