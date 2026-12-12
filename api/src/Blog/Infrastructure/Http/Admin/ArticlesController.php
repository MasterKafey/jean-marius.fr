<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin;

use App\Blog\Application\ArticleAdminView;
use App\Blog\Application\CreateArticle;
use App\Blog\Application\CreateArticleHandler;
use App\Blog\Application\DeleteArticle;
use App\Blog\Application\DeleteArticleHandler;
use App\Blog\Application\EditArticle;
use App\Blog\Application\EditArticleHandler;
use App\Blog\Application\EditArticleResult;
use App\Blog\Application\GetArticle;
use App\Blog\Application\ListArticles;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Blog\Infrastructure\Http\Admin\Schema\ArticleAdminSummarySchema;
use App\Blog\Infrastructure\Http\Admin\Schema\ArticleAdminViewSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\ArticleContentInputSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\EditArticleRequestSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\EditArticleResultSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\VersionRequestSchema;
use App\Shared\Infrastructure\Http\JsonBody;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\RevisionPendingErrorSchema;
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
 * Articles du blog : liste, création, lecture, modification, suppression.
 * Chaque écriture et ses lignes d'audit (écouteur synchrone) tiennent dans
 * une transaction. Les erreurs du domaine (403, 404, 409, 422) sont
 * traduites par JsonErrorListener.
 */
#[AsController]
final readonly class ArticlesController
{
    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/articles', name: 'api_admin_articles_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listArticles', summary: 'Articles, du plus récent au plus ancien.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\Parameter(name: 'status', description: 'Filtre facultatif par statut.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'in_review', 'published', 'unpublished']))]
    #[OA\Response(response: 200, description: 'Liste des articles.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: ArticleAdminSummarySchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Statut inconnu. Champ possible : status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function list(Request $request, ListArticles $listArticles): JsonResponse
    {
        $value = $request->query->all()['status'] ?? null;
        $status = null;
        if (null !== $value && '' !== $value) {
            $status = \is_string($value) ? PublicationStatus::tryFrom($value) : null;
            if (!$status instanceof PublicationStatus) {
                return JsonResponses::violations([['field' => 'status', 'message' => ArticleInput::INVALID]]);
            }
        }

        return JsonResponses::ok($listArticles($status));
    }

    #[Route('/api/admin/articles', name: 'api_admin_articles_create', methods: ['POST'])]
    #[OA\Post(operationId: 'createArticle', summary: 'Crée un brouillon.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ArticleContentInputSchema::class)))]
    #[OA\Response(response: 201, description: 'Brouillon créé.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Données invalides. Champs possibles : title, seoTitle, slug, description, body, categoryId, coverMediaId, coverAlt.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function create(Request $request, CreateArticleHandler $handler): JsonResponse
    {
        $violations = [];
        $fields = ArticleInput::content(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new CreateArticle($fields, $this->currentActor->get());
        $view = $this->entityManager->wrapInTransaction(static fn(): ArticleAdminView => $handler($command));

        return JsonResponses::ok($view, Response::HTTP_CREATED);
    }

    #[Route('/api/admin/articles/{id}', name: 'api_admin_articles_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getArticle', summary: 'Un article, avec sa révision en attente.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\Response(response: 200, description: 'L\'article.', content: new OA\JsonContent(ref: new Model(type: ArticleAdminViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $id, GetArticle $getArticle): JsonResponse
    {
        return JsonResponses::ok($getArticle($id));
    }

    #[Route('/api/admin/articles/{id}', name: 'api_admin_articles_edit', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'editArticle',
        description: 'Sur un article publié (même programmé), la modification de l\'agent, ou de Jean avec asRevision, devient l\'unique révision en attente : le contenu en ligne ne change pas. Revenir exactement au contenu en ligne retire la révision (outcome unchanged).',
        summary: 'Modifie un article.',
        security: [['bearer' => []]],
        tags: ['Blog'],
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EditArticleRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Modification appliquée, enregistrée comme révision, ou sans effet.', content: new OA\JsonContent(ref: new Model(type: EditArticleResultSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'article a été modifié entre-temps, ou révision déjà en attente quand Jean en propose une (revision_pending, avec son message).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: new Model(type: ErrorSchema::class)), new OA\Schema(ref: new Model(type: RevisionPendingErrorSchema::class))]))]
    #[OA\Response(response: 422, description: 'Données invalides. Champs possibles : version, changes, asRevision, title, seoTitle, slug, description, body, categoryId, coverMediaId, coverAlt.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function edit(string $id, Request $request, EditArticleHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request, 4);
        $violations = [];
        $version = ArticleInput::version($payload, $violations);
        $changes = ArticleInput::content($payload['changes'] ?? null, $violations);
        $asRevision = $payload['asRevision'] ?? false;
        if (!\is_bool($asRevision)) {
            $violations[] = ['field' => 'asRevision', 'message' => ArticleInput::INVALID];
        }
        if ([] !== $violations || !\is_bool($asRevision)) {
            return JsonResponses::violations($violations);
        }

        $command = new EditArticle($id, $version, $changes, $asRevision, $this->currentActor->get());
        $result = $this->entityManager->wrapInTransaction(static fn(): EditArticleResult => $handler($command));

        return JsonResponses::ok($result);
    }

    #[Route('/api/admin/articles/{id}', name: 'api_admin_articles_delete', methods: ['DELETE'])]
    #[OA\Delete(operationId: 'deleteArticle', description: 'Le corps {"version": int} est obligatoire (sans corps : 400 invalid_request ; sans version : 422) : Jean supprime exactement l\'état qu\'il a vu. Un article publié doit d\'abord être dépublié.', summary: 'Supprime un article (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: VersionRequestSchema::class)))]
    #[OA\Response(response: 204, description: 'Article supprimé.')]
    #[OA\Response(response: 400, description: 'Corps absent ou JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Article introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'article a été modifié entre-temps.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Version absente ou article encore publié. Champs possibles : version, status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function delete(string $id, Request $request, DeleteArticleHandler $handler): Response
    {
        $violations = [];
        $version = ArticleInput::version(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new DeleteArticle($id, $version, $this->currentActor->get());
        $this->entityManager->wrapInTransaction(static function () use ($handler, $command): void {
            $handler($command);
        });

        return JsonResponses::noContent();
    }
}
