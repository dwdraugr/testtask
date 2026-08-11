<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    // The skeleton ships a getAllowedEnvs() override here to whitelist
    // prod/dev/test. It is dropped on purpose: it overrides a *private* trait
    // method, which static analysis cannot see being called, and the only thing
    // it buys is a typo guard on APP_ENV. Every entry point in this project
    // (Makefile, docker-compose, phpunit.dist.xml) passes the environment
    // explicitly, so the guard is not worth a permanent analyser exception.
}
