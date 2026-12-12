<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin;

use App\Reviews\Application\ChangeReviewSelection;
use App\Reviews\Application\ChangeReviewSelectionHandler;
use App\Reviews\Application\CreateReview;
use App\Reviews\Application\CreateReviewHandler;
use App\Reviews\Application\DeleteReview;
use App\Reviews\Application\DeleteReviewHandler;
use App\Reviews\Application\EditReview;
use App\Reviews\Application\EditReviewHandler;
use App\Reviews\Application\ListReviews;
use App\Reviews\Application\ReviewView;
use App\Reviews\Infrastructure\Http\Admin\Schema\EditReviewRequestSchema;
use App\Reviews\Infrastructure\Http\Admin\Schema\ReviewContentInputSchema;
use App\Reviews\Infrastructure\Http\Admin\Schema\ReviewVersionRequestSchema;
use App\Reviews\Infrastructure\Http\Admin\Schema\ReviewViewSchema;
use App\Shared\Application\RequestShape;
use App\Shared\Infrastructure\Http\JsonBody;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\ViolationsSchema;
use App\Shared\Infrastructure\Security\CurrentActor;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Avis clients : liste, création, modification, sélection pour le site,
 * suppression. Chaque écriture et sa ligne d'audit (écouteur synchrone)
 * tiennent dans une transaction. Les erreurs du domaine (403, 404, 409, 422)
 * sont traduites par JsonErrorListener.
 */
#[AsController]
final readonly class ReviewsController
{
    private const string FIELDS = 'Champs possibles : text, author, authorRole, source, sourceUrl, rating, receivedOn';

    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/reviews', name: 'api_admin_reviews_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listReviews', summary: 'Avis, du plus récemment reçu au plus ancien (sans date à la fin).', security: [['bearer' => []]], tags: ['Avis'])]
    #[OA\Response(response: 200, description: 'Liste des avis, affichés ou non.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: ReviewViewSchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function list(ListReviews $listReviews): JsonResponse
    {
        return JsonResponses::ok($listReviews());
    }

    #[Route('/api/admin/reviews', name: 'api_admin_reviews_create', methods: ['POST'])]
    #[OA\Post(operationId: 'createReview', description: 'Un nouvel avis n\'est pas affiché sur le site : Jean seul l\'y affiche. Sources vérifiables uniquement (Malt, Codeur, LinkedIn), avec le lien vers l\'avis d\'origine.', summary: 'Enregistre un avis client.', security: [['bearer' => []]], tags: ['Avis'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ReviewContentInputSchema::class)))]
    #[OA\Response(response: 201, description: 'Avis enregistré.', content: new OA\JsonContent(ref: new Model(type: ReviewViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Données invalides : valeur mal typée ou clé inconnue (« Valeur invalide. »), ou règle du contenu. ' . self::FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function create(Request $request, CreateReviewHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request);
        $violations = RequestShape::violations($payload, ReviewInput::CONTENT, 'body');
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new CreateReview(ReviewInput::fields($payload), $this->currentActor->get());
        $view = $this->entityManager->wrapInTransaction(static fn(): ReviewView => $handler($command));

        return JsonResponses::ok($view, Response::HTTP_CREATED);
    }

    #[Route('/api/admin/reviews/{id}', name: 'api_admin_reviews_edit', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'editReview',
        description: 'Seuls les champs présents changent. Sur un avis affiché, l\'agent ne peut changer aucun champ (403) : il le retire du site, le modifie, et Jean seul le réaffiche. Changer la plateforme seule revérifie le lien conservé (422 sur sourceUrl). Sans changement réel, rien n\'est écrit et la version ne bouge pas.',
        summary: 'Modifie un avis.',
        security: [['bearer' => []]],
        tags: ['Avis'],
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EditReviewRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Avis modifié, ou inchangé.', content: new OA\JsonContent(ref: new Model(type: ReviewViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean : l\'agent change un champ d\'un avis affiché.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Avis introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'avis a été modifié entre-temps.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Données invalides. Champs possibles : version, changes, text, author, authorRole, source, sourceUrl, rating, receivedOn.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function edit(string $id, Request $request, EditReviewHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request);
        $violations = [];
        $version = ReviewInput::version($payload, $violations);
        $changes = $payload['changes'] ?? null;
        $violations = [...$violations, ...RequestShape::violations($changes, ReviewInput::CONTENT, 'changes')];
        if ([] !== $violations || !\is_array($changes)) {
            return JsonResponses::violations($violations);
        }

        $command = new EditReview($id, $version, ReviewInput::fields($changes), $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): ReviewView => $handler($command)));
    }

    #[Route('/api/admin/reviews/{id}/select', name: 'api_admin_reviews_select', methods: ['POST'])]
    #[OA\Post(operationId: 'selectReview', description: 'Immédiat, sans révision. Réservé à Jean : l\'agent prépare les avis, Jean seul les publie. Porte la version lue : Jean affiche exactement l\'avis qu\'il a relu. Sans effet si l\'avis est déjà affiché.', summary: 'Affiche un avis sur le site (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Avis'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ReviewVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Avis affiché sur le site.', content: new OA\JsonContent(ref: new Model(type: ReviewViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Avis introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'avis a été modifié depuis que Jean l\'a lu.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Version absente ou mal typée. Champ possible : version.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function select(string $id, Request $request, ChangeReviewSelectionHandler $handler): JsonResponse
    {
        return $this->changeSelection($id, true, $request, $handler);
    }

    #[Route('/api/admin/reviews/{id}/unselect', name: 'api_admin_reviews_unselect', methods: ['POST'])]
    #[OA\Post(operationId: 'unselectReview', description: 'Immédiat pour Jean comme pour l\'agent : retirer ne publie rien. Porte la version lue. Sans effet si l\'avis n\'est pas affiché.', summary: 'Retire un avis du site.', security: [['bearer' => []]], tags: ['Avis'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ReviewVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Avis retiré du site.', content: new OA\JsonContent(ref: new Model(type: ReviewViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Avis introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'avis a été modifié entre-temps.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Version absente ou mal typée. Champ possible : version.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function unselect(string $id, Request $request, ChangeReviewSelectionHandler $handler): JsonResponse
    {
        return $this->changeSelection($id, false, $request, $handler);
    }

    #[Route('/api/admin/reviews/{id}', name: 'api_admin_reviews_delete', methods: ['DELETE'])]
    #[OA\Delete(operationId: 'deleteReview', summary: 'Supprime un avis (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Avis'])]
    #[OA\Response(response: 204, description: 'Avis supprimé.')]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Avis introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function delete(string $id, DeleteReviewHandler $handler): Response
    {
        $command = new DeleteReview($id, $this->currentActor->get());
        $this->entityManager->wrapInTransaction(static function () use ($handler, $command): void {
            $handler($command);
        });

        return JsonResponses::noContent();
    }

    /**
     * Lit {"version": int}, puis change la sélection et son audit dans une transaction.
     */
    private function changeSelection(string $id, bool $selected, Request $request, ChangeReviewSelectionHandler $handler): JsonResponse
    {
        $violations = [];
        $version = ReviewInput::version(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new ChangeReviewSelection($id, $selected, $version, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): ReviewView => $handler($command)));
    }
}
