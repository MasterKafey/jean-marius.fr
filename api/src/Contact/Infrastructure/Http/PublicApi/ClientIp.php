<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * IP du visiteur pour la limite de débit. La Server Action du front appelle
 * l'API de serveur à serveur : elle transmet l'IP du visiteur dans
 * X-Client-Ip, avec le secret partagé dans X-Contact-Proxy-Key. Sans ce
 * secret exact (ou s'il n'est pas configuré), ou si la valeur n'est pas une
 * IP, l'en-tête est ignoré et l'IP de la requête fait foi.
 */
final readonly class ClientIp
{
    public function __construct(
        #[Autowire(env: 'CONTACT_PROXY_SECRET')]
        private string $proxySecret,
    ) {}

    public function of(Request $request): ?string
    {
        $requestIp = $request->getClientIp();
        if ('' === $this->proxySecret) {
            return $requestIp;
        }
        $key = $request->headers->get('X-Contact-Proxy-Key');
        if (null === $key || !hash_equals($this->proxySecret, $key)) {
            return $requestIp;
        }
        $clientIp = $request->headers->get('X-Client-Ip');

        return null !== $clientIp && false !== filter_var($clientIp, \FILTER_VALIDATE_IP) ? $clientIp : $requestIp;
    }
}
