<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin;

use App\Pages\Application\ApprovePageRevision;
use App\Pages\Application\ApprovePageRevisionHandler;
use App\Pages\Application\EditPage;
use App\Pages\Application\EditPageHandler;
use App\Pages\Application\EditPageResult;
use App\Pages\Application\GetPage;
use App\Pages\Application\ListPages;
use App\Pages\Application\PageAdminView;
use App\Pages\Application\RejectPageRevision;
use App\Pages\Application\RejectPageRevisionHandler;
use App\Pages\Domain\PageKey;
use App\Pages\Infrastructure\Http\Admin\Schema\EditPageRequestSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\EditPageResultSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\PageAdminSummarySchema;
use App\Pages\Infrastructure\Http\Admin\Schema\PageAdminViewSchema;
use App\Pages\Infrastructure\Http\Admin\Schema\PageVersionRequestSchema;
use App\Shared\Application\Json\Shape;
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
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages fixes du site : liste, lecture, modification, décision sur la
 * révision. Une page est toujours en ligne : la modification de l'agent (ou
 * de Jean avec asRevision) devient la révision en attente. Chaque écriture
 * et ses lignes d'audit (écouteur synchrone) tiennent dans une transaction ;
 * les erreurs du domaine (403, 404, 409, 422) sont traduites par JsonErrorListener.
 */
#[AsController]
final readonly class PagesController
{
    private const string BLOCK_FIELDS = 'seoTitle, description, blocks, et blocks[i].<champ> (par exemple blocks[0].primaryCta.href, blocks[2].items[0].title)';

    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/pages', name: 'api_admin_pages_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listPages', summary: 'Les pages fixes, dans l\'ordre de la navigation.', security: [['bearer' => []]], tags: ['Pages'])]
    #[OA\Response(response: 200, description: 'Les 4 pages.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: PageAdminSummarySchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function list(ListPages $listPages): JsonResponse
    {
        return JsonResponses::ok($listPages());
    }

    #[Route('/api/admin/pages/{key}', name: 'api_admin_pages_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getPage', summary: 'Une page, avec sa révision en attente.', security: [['bearer' => []]], tags: ['Pages'])]
    #[OA\Parameter(name: 'key', description: 'Clé de la page.', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: PageKey::class))]
    #[OA\Response(response: 200, description: 'La page.', content: new OA\JsonContent(ref: new Model(type: PageAdminViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Page inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $key, GetPage $getPage): JsonResponse
    {
        return JsonResponses::ok($getPage($key));
    }

    #[Route('/api/admin/pages/{key}', name: 'api_admin_pages_edit', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'editPage',
        description: 'Seuls les champs présents changent ; "blocks" remplace toute la liste. La modification de l\'agent, ou de Jean avec asRevision, devient l\'unique révision en attente : le contenu en ligne ne change pas. Revenir exactement au contenu en ligne retire la révision (outcome unchanged). Toute valeur présente du mauvais type, et tout champ de bloc inconnu, donne « Valeur invalide. » sur son chemin ; null vide un champ facultatif.',
        summary: 'Modifie une page.',
        security: [['bearer' => []]],
        tags: ['Pages'],
    )]
    #[OA\Parameter(name: 'key', description: 'Clé de la page.', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: PageKey::class))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EditPageRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Modification appliquée, enregistrée comme révision, ou sans effet.', content: new OA\JsonContent(ref: new Model(type: EditPageResultSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Page inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la page a été modifiée entre-temps, ou révision déjà en attente quand Jean en propose une (revision_pending, avec son message).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: new Model(type: ErrorSchema::class)), new OA\Schema(ref: new Model(type: RevisionPendingErrorSchema::class))]))]
    #[OA\Response(response: 422, description: 'Données invalides. Champs possibles : version, changes, asRevision, ' . self::BLOCK_FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function edit(string $key, Request $request, EditPageHandler $handler): JsonResponse
    {
        $tree = JsonBody::decodeObject($request, PageInput::DEPTH);
        $payload = JsonBody::decode($request, PageInput::DEPTH);
        $violations = [];
        $version = $payload['version'] ?? null;
        if (!\is_int($version)) {
            $violations[] = ['field' => 'version', 'message' => Shape::INVALID];
        }
        $asRevision = $payload['asRevision'] ?? false;
        if (!\is_bool($asRevision)) {
            $violations[] = ['field' => 'asRevision', 'message' => Shape::INVALID];
        }
        $violations = [...$violations, ...PageInput::changes()->violationsAt($tree->changes ?? null, 'changes', '')];
        $changes = $payload['changes'] ?? null;
        if ([] !== $violations || !\is_int($version) || !\is_bool($asRevision) || !\is_array($changes)) {
            return JsonResponses::violations($violations);
        }

        $command = new EditPage($key, $version, PageInput::fields($changes), $asRevision, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): EditPageResult => $handler($command)));
    }

    #[Route('/api/admin/pages/{key}/revision/approve', name: 'api_admin_pages_revision_approve', methods: ['POST'])]
    #[OA\Post(operationId: 'approvePageRevision', description: 'La révision remplace le contenu en ligne.', summary: 'Valide la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Pages'])]
    #[OA\Parameter(name: 'key', description: 'Clé de la page.', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: PageKey::class))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: PageVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision validée.', content: new OA\JsonContent(ref: new Model(type: PageAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Page inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision, ou révision invalide. Champs possibles : version, revision, ' . self::BLOCK_FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function approveRevision(string $key, Request $request, ApprovePageRevisionHandler $handler): JsonResponse
    {
        return $this->decide($request, fn(int $version): PageAdminView => $handler(new ApprovePageRevision($key, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/pages/{key}/revision/reject', name: 'api_admin_pages_revision_reject', methods: ['POST'])]
    #[OA\Post(operationId: 'rejectPageRevision', summary: 'Rejette la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Pages'])]
    #[OA\Parameter(name: 'key', description: 'Clé de la page.', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: PageKey::class))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: PageVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision rejetée.', content: new OA\JsonContent(ref: new Model(type: PageAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Page inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision en attente. Champs possibles : version, revision.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function rejectRevision(string $key, Request $request, RejectPageRevisionHandler $handler): JsonResponse
    {
        return $this->decide($request, fn(int $version): PageAdminView => $handler(new RejectPageRevision($key, $version, $this->currentActor->get())));
    }

    /**
     * Lit {"version": int}, puis exécute la décision et son audit dans une transaction.
     *
     * @param \Closure(int): PageAdminView $decision
     */
    private function decide(Request $request, \Closure $decision): JsonResponse
    {
        $version = JsonBody::decode($request)['version'] ?? null;
        if (!\is_int($version)) {
            return JsonResponses::violations([['field' => 'version', 'message' => Shape::INVALID]]);
        }

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): PageAdminView => $decision($version)));
    }
}
