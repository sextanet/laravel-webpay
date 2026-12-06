<?php

use SextaNet\LaravelWebpay\Facades\LaravelWebpay;
use SextaNet\LaravelWebpay\LaravelWebpay as Webpay;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\SandboxRequestService;
use SextaNet\TransbankSandbox\TransbankSandbox;
use SextaNet\TransbankSandbox\WebpaySandbox;
use Transbank\Webpay\Options;

it('sends the transactions to the Transbank sandbox', function () {
    $sandbox = LaravelWebpay::fakeSandbox();

    $created = Webpay::instance()->create('order-1', 'session-1', 9990, 'http://localhost/webpay/response');

    expect($created->getUrl())->toBe(route('transbank-sandbox.webpay'))
        ->and($sandbox)->toBeInstanceOf(WebpaySandbox::class)
        ->and($sandbox->sandbox())->toBe(TransbankSandbox::instance());

    $sandbox->resolve($created->getToken(), Outcome::Approved);

    expect(Webpay::instance()->commit($created->getToken())->isApproved())->toBeTrue();

    $sandbox->assertPaid('order-1', 9990);
});

it('decides the next transactions before they are created', function () {
    $sandbox = LaravelWebpay::fakeSandbox();

    $sandbox->approvedTransaction($sandbox->approvedCard())->rejectedTransaction($sandbox->rejectedCard());

    $approved = Webpay::instance()->create('order-1', 'session-1', 9990, 'http://localhost/webpay/response')->getToken();
    $rejected = Webpay::instance()->create('order-2', 'session-2', 9990, 'http://localhost/webpay/response')->getToken();

    expect(Webpay::instance()->commit($approved)->isApproved())->toBeTrue()
        ->and(Webpay::instance()->commit($rejected)->isApproved())->toBeFalse();
});

it('goes back to Transbank when the sandbox is disabled', function () {
    LaravelWebpay::fakeSandbox();

    TransbankSandbox::disable();

    expect(Webpay::instance()->getOptions()->getIntegrationType())->toBe(Options::ENVIRONMENT_INTEGRATION)
        ->and(Webpay::instance()->getRequestService())->not->toBeInstanceOf(SandboxRequestService::class);
});
