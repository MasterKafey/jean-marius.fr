<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use AltchaOrg\Altcha\V1\Altcha;
use AltchaOrg\Altcha\V1\ChallengeOptions;
use AltchaOrg\Altcha\V1\Hasher\Algorithm;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Preuve de travail ALTCHA (protocole v1 du widget npm « altcha », via
 * altcha-org/altcha) : le défi est sha256(sel . n), n tiré entre 0 et
 * maxnumber, signé en HMAC-SHA256. Le sel porte « ?expires=<unix>& », couvert
 * par la signature : le défi vaut 20 minutes, selon l'horloge injectée (la
 * bibliothèque lirait l'heure murale, son contrôle d'expiration est donc
 * désactivé). La clé HMAC est dérivée de kernel.secret, jamais le secret brut.
 *
 * Une solution ne sert qu'une fois : sa signature est consommée dans le pool
 * de cache « contact.altcha_replay » pour 21 minutes : la durée de validité
 * de tout défi encore acceptable, plus une minute de marge. Ce cache est
 * local : la protection suppose une seule instance de l'API.
 */
final readonly class ProofOfWork
{
    public const int VALIDITY = 20 * 60;

    /** Durée de conservation d'une signature consommée : la validité plus une minute de marge. */
    public const int REPLAY_TTL = self::VALIDITY + 60;

    /** Une vraie charge utile fait moins de 400 caractères : au-delà, refusée sans décoder. */
    public const int MAX_PAYLOAD_LENGTH = 1024;

    private const string KEY_CONTEXT = 'contact-altcha';

    private Altcha $altcha;

    /**
     * @param int $maxNumber difficulté : CONTACT_ALTCHA_MAX_NUMBER (valeur par défaut dans services.yaml, seule source)
     */
    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        string $secret,
        private ClockInterface $clock,
        #[Autowire(service: 'contact.altcha_replay')]
        private CacheInterface $consumed,
        private int $maxNumber,
    ) {
        $this->altcha = new Altcha(hash_hmac('sha256', self::KEY_CONTEXT, $secret));
    }

    /**
     * @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string}
     */
    public function challenge(): array
    {
        $expires = $this->clock->now()->modify(\sprintf('+%d seconds', self::VALIDITY));
        $challenge = $this->altcha->createChallenge(new ChallengeOptions(Algorithm::SHA256, $this->maxNumber, $expires));

        return [
            'algorithm' => $challenge->algorithm,
            'challenge' => $challenge->challenge,
            'maxnumber' => $challenge->maxNumber,
            'salt' => $challenge->salt,
            'signature' => $challenge->signature,
        ];
    }

    /**
     * Faux si la preuve est absente, mal formée, mal signée, expirée ou déjà
     * vue. Vraie, elle est consommée : la même charge utile ne repasse plus.
     */
    public function verify(?string $payload): bool
    {
        $fields = $this->decode($payload);
        if (null === $fields
            || Algorithm::SHA256->value !== ($fields['algorithm'] ?? null)
            || !\is_int($fields['number'] ?? null) || $fields['number'] < 0
            || !\is_string($fields['salt'] ?? null)
            || !\is_string($fields['signature'] ?? null)
        ) {
            return false;
        }
        $expires = $this->expiresAt($fields['salt']);
        if (null === $expires || $this->clock->now()->getTimestamp() > $expires) {
            return false;
        }
        if (!$this->altcha->verifySolution($fields, checkExpires: false)) {
            return false;
        }

        return $this->consume($fields['signature']);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(?string $payload): ?array
    {
        if (null === $payload || \strlen($payload) > self::MAX_PAYLOAD_LENGTH) {
            return null;
        }
        $json = base64_decode($payload, true);
        if (false === $json) {
            return null;
        }
        try {
            $fields = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($fields) ? $fields : null;
    }

    /**
     * Instant d'expiration lu dans le sel (« <aléa>?expires=<unix>& »), ou null
     * s'il manque : tout défi émis ici en porte un.
     */
    private function expiresAt(string $salt): ?int
    {
        $query = strstr($salt, '?');
        if (false === $query) {
            return null;
        }
        parse_str(substr($query, 1), $params);
        $expires = $params['expires'] ?? null;

        return \is_string($expires) && 1 === preg_match('/^\d{1,12}$/D', $expires) ? (int) $expires : null;
    }

    /**
     * Vrai à la première consommation de cette signature, faux ensuite. Le
     * callback de get() ne s'exécute que si la clé est absente, et Symfony
     * Cache le verrouille par clé (LockRegistry, adaptateurs de fichiers) :
     * la course de deux envois simultanés de la même solution est réduite.
     */
    private function consume(string $signature): bool
    {
        $first = false;
        // Une minute de marge : consommée à l'émission, la preuve est encore
        // valable à la seconde « expires » ; l'entrée doit lui survivre. beta 0 :
        // pas d'expiration anticipée probabiliste.
        $this->consumed->get($signature, static function (ItemInterface $item) use (&$first): bool {
            $item->expiresAfter(self::REPLAY_TTL);
            $first = true;

            return true;
        }, 0.0);

        return $first;
    }
}
