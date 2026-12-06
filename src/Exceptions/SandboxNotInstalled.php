<?php

namespace SextaNet\LaravelWebpay\Exceptions;

class SandboxNotInstalled extends Exception
{
    public function message()
    {
        return 'Install sextanet/transbank-sandbox as a dev dependency to use fakeSandbox().';
    }
}
