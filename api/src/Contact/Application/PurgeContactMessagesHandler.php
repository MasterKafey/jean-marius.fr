<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageRepository;
use Psr\Clock\ClockInterface;

final readonly class PurgeContactMessagesHandler
{
    public function __construct(
        private ContactMessageRepository $messages,
        private ClockInterface $clock,
    ) {}

    /**
     * @return int nombre de messages effacés
     */
    public function __invoke(PurgeContactMessages $command): int
    {
        $now = $this->clock->now();

        return $this->messages->deleteReceivedBefore($now->modify($command->retention))
            + $this->messages->deleteSpamReceivedBefore($now->modify($command->spamRetention));
    }
}
