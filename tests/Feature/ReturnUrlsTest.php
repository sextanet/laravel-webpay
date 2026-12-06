<?php

use Illuminate\Support\Facades\Route;
use SextaNet\LaravelWebpay\LaravelWebpay;
use SextaNet\LaravelWebpay\Models\WebpayOrder;

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/start', function () {
            LaravelWebpay::setCancelledUrl('/cancelled');
            LaravelWebpay::setRejectedUrl('/rejected');

            return 'started';
        });

        Route::get('/another-request', fn () => 'ok');

        Route::get('/read/{type}', function (string $type) {
            $redirect = $type === 'cancelled' ? LaravelWebpay::getCancelledUrl() : LaravelWebpay::getRejectedUrl();

            return $redirect?->getTargetUrl() ?? 'none';
        });
    });
});

it('keeps the return urls when another request happens before Transbank returns', function () {
    $this->get('/start');
    $this->get('/another-request');
    $this->get('/another-request');

    $this->get('/read/cancelled')->assertSee('http://localhost/cancelled');
});

it('uses the return urls once and forgets both of them', function () {
    $this->get('/start');

    $this->get('/read/rejected')->assertSee('http://localhost/rejected');
    $this->get('/read/rejected')->assertSee('none');
    $this->get('/read/cancelled')->assertSee('none');
});

it('sends a cancelled purchase to the cancelled url after other requests', function () {
    WebpayOrder::factory()->create(['token' => 'abc']);

    $this->get('/start');
    $this->get('/another-request');

    $this->get(route('webpay.response', ['TBK_TOKEN' => 'abc']))->assertRedirect('/cancelled');
});
