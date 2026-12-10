<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin;

use App\Blog\Application\ApproveRevision;
use App\Blog\Application\ApproveRevisionHandler;
use App\Blog\Application\ArticleAdminView;
use App\Blog\Application\PublishArticle;
use App\Blog\Application\PublishArticleHandler;
use App\Blog\Application\RejectRevision;
use App\Blog\Application\RejectRevisionHandler;
use App\Blog\Application\SendArticleBackToDraft;
use App\Blog\Application\SendArticleBackToDraftHandler;
use App\Blog\Application\SubmitArticleForReview;
use App\Blog\Application\SubmitArticleForReviewHandler;
use App\Blog\Application\UnpublishArticle;
use App\Blog\Application\UnpublishArticleHandler;
use App\Blog\Infrastructure\Http\Admin\Schema\ArticleAdminViewSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\PublishArticleRequestSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\VersionRequestSchema;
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
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Cycle de vie d'un article et décision sur sa révision. Chaque action
 * porte la version que le client a lue : Jean publie, valide ou rejette
 * exactement l'état qu'il a vu (409 sinon).
 */
#[AsController]
final readonly class ArticleActionsController
{
    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/articles/{id}/submit-for-review', name: 'api_admin_articles_submit_for_review', methods: ['POST'])]
    #[OA\Post(operationId: 'submitArticleForReview', description: 'Exige un article complet : titre, slug, description, contenu, catégorie, texte alternatif si une couverture est choisie.', summary: 'Envoie un brouillon en relecture.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Article en relecture.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Article incomplet ou pas en brouillon. Champs possibles : version, status, title, seoTitle, description, body, categoryId, coverAlt.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function submitForReview(string $id, Request $request, SubmitArticleForReviewHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): ArticleAdminView => $handler(new SubmitArticleForReview($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/articles/{id}/back-to-draft', name: 'api_admin_articles_back_to_draft', methods: ['POST'])]
    #[OA\Post(operationId: 'sendArticleBackToDraft', summary: 'Renvoie un article en relecture vers les brouillons.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Article en brouillon.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Article pas en relecture. Champs possibles : version, status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function backToDraft(string $id, Request $request, SendArticleBackToDraftHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): ArticleAdminView => $handler(new SendArticleBackToDraft($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/articles/{id}/publish', name: 'api_admin_articles_publish', methods: ['POST'])]
    #[OA\Post(
        operationId: 'publishArticle',
        description: 'L\'agent ne publie que si Jean l\'a autorisé (réglage agentCanPublish), et jamais un article dépublié. Une date future programme l\'article.',
        summary: 'Publie un article complet.',
        security: [['bearer' => []]],
        tags: ['Blog'],
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: PublishArticleRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Article publié ou programmé.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'L\'agent n\'a pas le droit de publier.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Article incomplet, déjà publié ou date invalide. Champs possibles : version, publishedAt, status, title, seoTitle, description, body, categoryId, coverAlt.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function publish(string $id, Request $request, PublishArticleHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request);
        $violations = [];
        $version = ArticleInput::version($payload, $violations);
        $publishedAt = ArticleInput::publicationDate($payload['publishedAt'] ?? null, $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new PublishArticle($id, $version, $publishedAt, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): ArticleAdminView => $handler($command)));
    }

    #[Route('/api/admin/articles/{id}/unpublish', name: 'api_admin_articles_unpublish', methods: ['POST'])]
    #[OA\Post(operationId: 'unpublishArticle', summary: 'Dépublie un article (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Article dépublié.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Article pas publié. Champs possibles : version, status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function unpublish(string $id, Request $request, UnpublishArticleHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): ArticleAdminView => $handler(new UnpublishArticle($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/articles/{id}/revision/approve', name: 'api_admin_articles_revision_approve', methods: ['POST'])]
    #[OA\Post(operationId: 'approveRevision', description: 'La révision remplace le contenu en ligne ; un changement de slug garde l\'ancien (redirection 308).', summary: 'Valide la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision validée.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision, ou révision invalide. Champs possibles : version, revision, title, seoTitle, description, body, categoryId, coverAlt.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function approveRevision(string $id, Request $request, ApproveRevisionHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): ArticleAdminView => $handler(new ApproveRevision($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/articles/{id}/revision/reject', name: 'api_admin_articles_revision_reject', methods: ['POST'])]
    #[OA\Post(operationId: 'rejectRevision', summary: 'Rejette la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision rejetée.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision en attente. Champs possibles : version, revision.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function rejectRevision(string $id, Request $request, RejectRevisionHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): ArticleAdminView => $handler(new RejectRevision($id, $version, $this->currentActor->get())));
    }

    /**
     * Lit {"version": int}, puis exécute l'action et son audit dans une transaction.
     *
     * @param \Closure(int): ArticleAdminView $action
     */
    private function run(Request $request, \Closure $action): JsonResponse
    {
        $violations = [];
        $version = ArticleInput::version(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): ArticleAdminView => $action($version)));
    }
}
