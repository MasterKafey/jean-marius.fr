<?php

declare(strict_types=1);

namespace App\Tests\Api\Reviews;

use App\Shared\Domain\ActorRole;
use App\Tests\Api\Blog\AdminBlogApi;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminReviewsTest extends WebTestCase
{
    use AdminBlogApi;

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> ReviewView
     */
    private function newReview(array $overrides = [], ActorRole $role = ActorRole::Agent): array
    {
        return $this->ok($role, 'POST', '/reviews', $overrides + ['text' => 'Très bon travail.', 'author' => 'Claire', 'source' => 'malt', 'sourceUrl' => 'https://www.malt.fr/profile/claire'], 201);
    }

    /**
     * @return array<mixed> ReviewView
     */
    private function selectedReview(): array
    {
        $review = $this->newReview(['authorRole' => 'CTO']);

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => $review['version']]);
    }

    public function testCreateReturnsTheReviewView(): void
    {
        $review = $this->newReview([
            'text' => ' Très bon travail. ',
            'authorRole' => 'CTO',
            'source' => 'linkedin',
            'sourceUrl' => 'https://linkedin.com/in/claire',
            'rating' => 5,
            'receivedOn' => '2026-11-02',
        ]);

        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $this->id($review));
        self::assertSame(1, $review['version']);
        self::assertFalse($review['selected']);
        self::assertSame([
            'text' => 'Très bon travail.',
            'author' => 'Claire',
            'authorRole' => 'CTO',
            'source' => 'linkedin',
            'sourceUrl' => 'https://linkedin.com/in/claire',
            'rating' => 5,
            'receivedOn' => '2026-11-02',
        ], $review['content']);
        self::assertIsString($review['createdAt']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+0[12]:00$/', $review['createdAt']);
        self::assertSame($review['createdAt'], $review['updatedAt']);
        self::assertSame([['action' => 'review.created', 'role' => 'agent']], $this->newAuditEntries());
    }

    public function testOwnerSelectsReviewImmediatelyAndItIsAudited(): void
    {
        $review = $this->newReview();
        $this->newAuditEntries();

        $selected = $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => 1]);

        self::assertTrue($selected['selected']);
        self::assertSame(2, $selected['version']);
        self::assertSame([['action' => 'review.selected', 'role' => 'owner']], $this->newAuditEntries());
        $listed = array_values(array_filter($this->ok(ActorRole::Agent, 'GET', '/reviews'), static fn(mixed $r): bool => \is_array($r) && $r['id'] === $review['id']));
        self::assertTrue($this->at($listed, 0, 'selected'));

        // Déjà affiché : sans effet, sans ligne d'audit.
        $again = $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => 2]);
        self::assertSame(2, $again['version']);
        self::assertSame([], $this->newAuditEntries());

        // Retirer ne publie rien : l'agent le peut.
        $unselected = $this->ok(ActorRole::Agent, 'POST', \sprintf('/reviews/%s/unselect', $this->id($review)), ['version' => 2]);
        self::assertFalse($unselected['selected']);
        self::assertSame([['action' => 'review.unselected', 'role' => 'agent']], $this->newAuditEntries());
    }

    public function testAgentCannotSelect(): void
    {
        $review = $this->newReview();
        $this->newAuditEntries();

        $refused = $this->call(ActorRole::Agent, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => 1]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);
        self::assertSame([], $this->newAuditEntries());
        $listed = array_values(array_filter($this->ok(ActorRole::Owner, 'GET', '/reviews'), static fn(mixed $r): bool => \is_array($r) && $r['id'] === $review['id']));
        self::assertFalse($this->at($listed, 0, 'selected'));
        self::assertSame(1, $this->at($listed, 0, 'version'));
    }

    public function testSourceUrlIsRequiredAndMustLeadToTheSource(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/reviews', ['text' => 'Super.', 'author' => 'Claire', 'source' => 'malt']);
        $this->assertViolations([['field' => 'sourceUrl', 'message' => 'Ce champ est obligatoire.']]);

        $this->call(ActorRole::Agent, 'POST', '/reviews', ['text' => 'Super.', 'author' => 'Claire', 'source' => 'malt', 'sourceUrl' => 'https://evilmalt.fr/x']);
        $this->assertViolations([['field' => 'sourceUrl', 'message' => "Le lien doit mener à l'avis sur Malt."]]);

        $this->call(ActorRole::Agent, 'POST', '/reviews', ['text' => 'Super.', 'author' => 'Claire', 'source' => 'google', 'sourceUrl' => 'https://g.co/x']);
        $this->assertViolations([['field' => 'source', 'message' => 'Valeur invalide.']]);

        $review = $this->newReview();
        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['source' => 'codeur']]);
        $this->assertViolations([['field' => 'sourceUrl', 'message' => "Le lien doit mener à l'avis sur Codeur."]]);

        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['sourceUrl' => null]]);
        $this->assertViolations([['field' => 'sourceUrl', 'message' => 'Ce champ est obligatoire.']]);

        $moved = $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['source' => 'linkedin', 'sourceUrl' => 'https://fr.linkedin.com/in/claire']]);
        self::assertSame('linkedin', $this->at($moved, 'content', 'source'));
    }

    public function testAgentCannotEditAnyFieldOfSelectedReview(): void
    {
        $review = $this->selectedReview();
        $this->newAuditEntries();

        $changeSets = [
            ['text' => 'Autre texte.'],
            ['author' => 'Paul'],
            ['authorRole' => null],
            ['source' => 'codeur', 'sourceUrl' => 'https://www.codeur.com/-claire'],
            ['sourceUrl' => 'https://www.malt.fr/profile/autre'],
            ['rating' => 4],
            ['receivedOn' => '2026-11-03'],
        ];
        foreach ($changeSets as $changes) {
            $refused = $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => $review['version'], 'changes' => $changes]);
            self::assertResponseStatusCodeSame(403, implode(', ', array_keys($changes)));
            self::assertSame(['error' => 'forbidden'], $refused);
        }

        self::assertSame([], $this->newAuditEntries());
        $listed = array_values(array_filter($this->ok(ActorRole::Owner, 'GET', '/reviews'), static fn(mixed $r): bool => \is_array($r) && $r['id'] === $review['id']));
        self::assertSame('Très bon travail.', $this->at($listed, 0, 'content', 'text'));
        self::assertSame('CTO', $this->at($listed, 0, 'content', 'authorRole'));
        self::assertSame('malt', $this->at($listed, 0, 'content', 'source'));
        self::assertSame('https://www.malt.fr/profile/claire', $this->at($listed, 0, 'content', 'sourceUrl'));
        self::assertNull($this->at($listed, 0, 'content', 'rating'));
        self::assertSame($review['version'], $this->at($listed, 0, 'version'));
    }

    public function testOwnerCanEditEveryFieldOfSelectedReview(): void
    {
        $review = $this->selectedReview();
        $this->newAuditEntries();

        $owned = $this->ok(ActorRole::Owner, 'PUT', '/reviews/' . $this->id($review), ['version' => $review['version'], 'changes' => ['text' => 'Corrigé par Jean.', 'source' => 'codeur', 'sourceUrl' => 'https://www.codeur.com/-claire', 'rating' => 4]]);

        self::assertSame('Corrigé par Jean.', $this->at($owned, 'content', 'text'));
        self::assertSame('codeur', $this->at($owned, 'content', 'source'));
        self::assertTrue($owned['selected']);
        self::assertSame([['action' => 'review.edited', 'role' => 'owner']], $this->newAuditEntries());
    }

    public function testCrlfResubmitOfASelectedReviewIsUnchangedForTheAgent(): void
    {
        $review = $this->newReview(['text' => "Très bon travail.\nClair et rapide.", 'authorRole' => 'CTO']);
        $review = $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => $review['version']]);
        $this->newAuditEntries();

        // Un formulaire renvoie la zone de texte avec des fins de ligne CRLF.
        $same = $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => $review['version'], 'changes' => [
            'text' => "Très bon travail.\r\nClair et rapide.\r\n",
            'author' => 'Claire',
            'authorRole' => 'CTO',
            'source' => 'malt',
            'sourceUrl' => 'https://www.malt.fr/profile/claire',
            'rating' => null,
            'receivedOn' => null,
        ]]);

        self::assertSame($review['version'], $same['version']);
        self::assertSame("Très bon travail.\nClair et rapide.", $this->at($same, 'content', 'text'));
        self::assertSame([], $this->newAuditEntries());
    }

    public function testSelectAndUnselectCarryTheVersionJeanRead(): void
    {
        $review = $this->newReview();
        $edited = $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['text' => 'Réécrit entre-temps.']]);
        $this->newAuditEntries();

        // Jean a lu la version 1 : l'agent l'a réécrite depuis.
        $refused = $this->call(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => 1]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'conflict'], $refused);

        foreach ([[], ['version' => '2']] as $body) {
            $this->call(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), $body);
            $this->assertViolations([['field' => 'version', 'message' => 'Valeur invalide.']]);
        }
        self::assertSame([], $this->newAuditEntries());

        $selected = $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => $edited['version']]);
        self::assertTrue($selected['selected']);

        $this->call(ActorRole::Agent, 'POST', \sprintf('/reviews/%s/unselect', $this->id($review)), ['version' => $edited['version']]);
        self::assertResponseStatusCodeSame(409);
        $unselected = $this->ok(ActorRole::Agent, 'POST', \sprintf('/reviews/%s/unselect', $this->id($review)), ['version' => $selected['version']]);
        self::assertFalse($unselected['selected']);
    }

    public function testAgentCanEditUnselectedReview(): void
    {
        $review = $this->newReview(['rating' => 5]);
        $this->newAuditEntries();

        $edited = $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['text' => 'Excellent.', 'author' => 'Claire D.', 'rating' => null]]);

        self::assertSame(2, $edited['version']);
        self::assertSame('Excellent.', $this->at($edited, 'content', 'text'));
        self::assertSame('Claire D.', $this->at($edited, 'content', 'author'));
        self::assertNull($this->at($edited, 'content', 'rating'));
        self::assertSame([['action' => 'review.edited', 'role' => 'agent']], $this->newAuditEntries());

        // Sans changement réel : rien n'est écrit, la version ne bouge pas.
        $same = $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 2, 'changes' => ['text' => 'Excellent.']]);
        self::assertSame(2, $same['version']);
        self::assertSame([], $this->newAuditEntries());
    }

    public function testAgentCannotDelete(): void
    {
        $review = $this->newReview();
        $this->newAuditEntries();

        $refused = $this->call(ActorRole::Agent, 'DELETE', '/reviews/' . $this->id($review));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);
        self::assertSame([], $this->newAuditEntries());

        $this->call(ActorRole::Owner, 'DELETE', '/reviews/' . $this->id($review));
        self::assertResponseStatusCodeSame(204);
        self::assertSame([['action' => 'review.deleted', 'role' => 'owner']], $this->newAuditEntries());
        self::assertNotContains($review['id'], array_column($this->ok(ActorRole::Owner, 'GET', '/reviews'), 'id'));
    }

    public function testSelectedOrderIsReceivedOnDesc(): void
    {
        $old = $this->newReview(['author' => 'Ancien', 'receivedOn' => '2025-03-01']);
        $undated = $this->newReview(['author' => 'Sans date']);
        $recent = $this->newReview(['author' => 'Récent', 'receivedOn' => '2026-11-30']);
        $middle = $this->newReview(['author' => 'Moyen', 'receivedOn' => '2026-06-15']);
        foreach ([$old, $undated, $recent] as $review) {
            $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($review)), ['version' => $review['version']]);
        }

        $list = $this->ok(ActorRole::Agent, 'GET', '/reviews');

        self::assertSame(['Récent', 'Moyen', 'Ancien', 'Sans date'], array_map(fn(mixed $r): mixed => \is_array($r) ? $this->at($r, 'content', 'author') : null, $list));
        self::assertSame([true, false, true, true], array_column($list, 'selected'));
        self::assertSame($middle['id'], $this->at($list, 1, 'id'));
    }

    public function testStaleVersion409(): void
    {
        $review = $this->newReview();
        $this->ok(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['rating' => 3]]);

        $refused = $this->call(ActorRole::Owner, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['rating' => 4]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'conflict'], $refused);
    }

    public function testRatingSixGets422(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/reviews', ['text' => 'Super.', 'author' => 'Claire', 'source' => 'malt', 'sourceUrl' => 'https://malt.fr/x', 'rating' => 6]);
        $this->assertViolations([['field' => 'rating', 'message' => 'Valeur invalide.']]);

        $review = $this->newReview();
        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['rating' => 6]]);
        $this->assertViolations([['field' => 'rating', 'message' => 'Valeur invalide.']]);
    }

    public function testDomainRulesGet422(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/reviews', [
            'text' => '',
            'author' => str_repeat('a', 81),
            'source' => 'facebook',
            'sourceUrl' => 'https://?x',
            'receivedOn' => '2999-01-01',
        ]);

        $this->assertViolations([
            ['field' => 'text', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'author', 'message' => '80 caractères maximum.'],
            ['field' => 'source', 'message' => 'Valeur invalide.'],
            ['field' => 'sourceUrl', 'message' => 'Adresse invalide : utilisez une adresse https://.'],
            ['field' => 'receivedOn', 'message' => 'La date ne peut pas être dans le futur.'],
        ]);

        $this->call(ActorRole::Agent, 'POST', '/reviews', ['text' => 'a', 'author' => 'b', 'source' => 'malt', 'sourceUrl' => 'https://malt.fr/x', 'receivedOn' => '2026-02-30']);
        $this->assertViolations([['field' => 'receivedOn', 'message' => 'Date invalide.']]);
    }

    public function testWrongJsonTypesGet422AtTheirPathInsteadOfBeingDropped(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/reviews', [
            'text' => 12,
            'author' => null,
            'authorRole' => false,
            'source' => ['malt'],
            'sourceUrl' => 3,
            'rating' => '5',
            'receivedOn' => 20261102,
            'note' => 5,
        ]);
        $this->assertViolations([
            ['field' => 'text', 'message' => 'Valeur invalide.'],
            ['field' => 'author', 'message' => 'Valeur invalide.'],
            ['field' => 'authorRole', 'message' => 'Valeur invalide.'],
            ['field' => 'source', 'message' => 'Valeur invalide.'],
            ['field' => 'sourceUrl', 'message' => 'Valeur invalide.'],
            ['field' => 'rating', 'message' => 'Valeur invalide.'],
            ['field' => 'receivedOn', 'message' => 'Valeur invalide.'],
            ['field' => 'note', 'message' => 'Valeur invalide.'],
        ]);

        $review = $this->newReview(['rating' => 5]);
        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => 1, 'changes' => ['rating' => 4.5, 'text' => null]]);
        $this->assertViolations([['field' => 'rating', 'message' => 'Valeur invalide.'], ['field' => 'text', 'message' => 'Valeur invalide.']]);

        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), ['version' => '1', 'changes' => 'texte']);
        $this->assertViolations([['field' => 'version', 'message' => 'Valeur invalide.'], ['field' => 'changes', 'message' => 'Valeur invalide.']]);

        $this->call(ActorRole::Agent, 'PUT', '/reviews/' . $this->id($review), []);
        $this->assertViolations([['field' => 'version', 'message' => 'Valeur invalide.'], ['field' => 'changes', 'message' => 'Valeur invalide.']]);

        $this->call(ActorRole::Agent, 'POST', '/reviews', '{');
        self::assertResponseStatusCodeSame(400);
    }

    public function testUnknownReviewGets404(): void
    {
        $unknown = '0190aaaa-0000-7000-8000-000000000000';

        foreach ([['PUT', '', ['version' => 1, 'changes' => []]], ['POST', '/select', ['version' => 1]], ['POST', '/unselect', ['version' => 1]], ['DELETE', '', null]] as [$method, $suffix, $body]) {
            $refused = $this->call(ActorRole::Owner, $method, \sprintf('/reviews/%s%s', $unknown, $suffix), $body);
            self::assertResponseStatusCodeSame(404, $method . $suffix);
            self::assertSame(['error' => 'not_found'], $refused);
        }
    }
}
