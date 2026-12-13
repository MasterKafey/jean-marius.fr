<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * CONTACT_PROXY_SECRET : sans lui, l'API ne voit que l'IP du conteneur web,
     * et la limite de connexion par IP bloquerait tout le monde à la fois.
     */
    private const array REQUIRED_PROD_ENV_VARS = ['APP_SECRET', 'DATABASE_URL', 'CONTACT_PROXY_SECRET'];

    /** Valeur de dev committée dans api/.env : publique, donc jamais en prod. */
    private const string DEV_APP_SECRET = 'change-me-dev-only-not-a-secret';

    public function boot(): void
    {
        if ('prod' === $this->environment) {
            foreach (self::REQUIRED_PROD_ENV_VARS as $name) {
                $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
                if (false === $value || '' === $value) {
                    throw new \LogicException(sprintf('The "%s" environment variable must be injected in production.', $name));
                }
                if ('APP_SECRET' === $name && self::DEV_APP_SECRET === $value) {
                    throw new \LogicException('The "APP_SECRET" environment variable still holds the development value.');
                }
            }
        }

        parent::boot();
    }
}
