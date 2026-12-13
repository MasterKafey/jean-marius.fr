<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\PasswordHasher;

/**
 * Empreintes lisibles : "hash:<mdp>" (paramètres actuels) ou "legacy:<mdp>"
 * (anciens paramètres, à rehacher).
 */
final class RecordingHasher implements PasswordHasher
{
    /** @var list<array{string, string}> */
    public array $verified = [];

    #[\Override]
    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return 'hash:' . $plainPassword;
    }

    #[\Override]
    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool
    {
        $this->verified[] = [$hash, $plainPassword];

        return $hash === 'hash:' . $plainPassword || $hash === 'legacy:' . $plainPassword;
    }

    #[\Override]
    public function needsRehash(string $hash): bool
    {
        return str_starts_with($hash, 'legacy:');
    }

    #[\Override]
    public function dummyHash(): string
    {
        return 'dummy-hash';
    }
}
