<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\HttpsUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpsUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function valid(): iterable
    {
        yield 'hôte seul' => ['https://archilan.fr'];
        yield 'hôte et barre finale' => ['https://archilan.fr/'];
        yield 'chemin, requête et ancre' => ['https://archilan.fr/stats?x=1&y=2#haut'];
        yield 'requête sans chemin' => ['https://archilan.fr?x=1'];
        yield 'ancre sans chemin' => ['https://archilan.fr#haut'];
        yield 'sous-domaines et tiret' => ['https://www.mon-site.example.fr/a'];
        yield 'port' => ['https://archilan.fr:8443/a'];
        yield 'majuscules' => ['HTTPS://ArchiLAN.fr'];
        yield 'nom de domaine accentué' => ['https://café.fr'];
        yield 'adresse IPv4' => ['https://192.168.1.10/x'];
        yield 'adresse IPv6' => ['https://[2001:db8::1]:443/x'];
        yield 'hôte d\'une lettre' => ['https://a'];
        yield 'chiffres' => ['https://1.fr'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalid(): iterable
    {
        yield 'vide' => [''];
        yield 'http' => ['http://archilan.fr'];
        yield 'sans schéma' => ['archilan.fr'];
        yield 'protocole relatif' => ['//archilan.fr'];
        yield 'chemin du site' => ['/realisations'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'ftp' => ['ftp://archilan.fr'];
        yield 'schéma seul' => ['https://'];
        yield 'chemin sans hôte' => ['https:///chemin'];
        yield 'requête sans hôte' => ['https://?x'];
        yield 'ancre sans hôte' => ['https://#x'];
        yield 'port sans hôte' => ['https://:'];
        yield 'port vide' => ['https://archilan.fr:'];
        yield 'port non numérique' => ['https://archilan.fr:abc'];
        yield 'port trop long' => ['https://archilan.fr:123456'];
        yield 'identifiants' => ['https://user:pass@archilan.fr'];
        yield 'espace dans l\'hôte' => ['https://a b'];
        yield 'espace dans le chemin' => ['https://a.fr/a b'];
        yield 'antislash' => ['https://\\archilan.fr'];
        yield 'antislash dans le chemin' => ['https://a.fr/a\\b'];
        yield 'caractère de contrôle' => ["https://a.fr/\x01"];
        yield 'retour à la ligne final' => ["https://a.fr\n"];
        yield 'tiret en tête de label' => ['https://-a.fr'];
        yield 'tiret en fin de label' => ['https://a-.fr'];
        yield 'point en tête' => ['https://.a.fr'];
        yield 'deux points de suite' => ['https://a..fr'];
        yield 'point final' => ['https://a.fr.'];
        yield 'crochets vides' => ['https://[]'];
        yield 'préfixe ailleurs' => ['xhttps://a.fr'];
    }

    #[DataProvider('valid')]
    public function testAcceptsHttpsAddressWithHost(string $url): void
    {
        self::assertTrue(HttpsUrl::isValid($url), $url);
    }

    #[DataProvider('invalid')]
    public function testRefusesAnythingElse(string $url): void
    {
        self::assertFalse(HttpsUrl::isValid($url), $url);
    }
}
