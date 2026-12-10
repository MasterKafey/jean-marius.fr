<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const array REQUIRED_PROD_ENV_VARS = ['APP_SECRET', 'DATABASE_URL'];

    public function boot(): void
    {
        if ('prod' === $this->environment) {
            foreach (self::REQUIRED_PROD_ENV_VARS as $name) {
                $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
                if (false === $value || '' === $value) {
                    throw new \LogicException(sprintf('The "%s" environment variable must be injected in production.', $name));
                }
            }
        }

        parent::boot();
    }
}
