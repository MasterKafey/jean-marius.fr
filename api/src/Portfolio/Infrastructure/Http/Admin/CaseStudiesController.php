<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin;

use App\Portfolio\Application\CaseStudyAdminView;
use App\Portfolio\Application\CreateCaseStudy;
use App\Portfolio\Application\CreateCaseStudyHandler;
use App\Portfolio\Application\DeleteCaseStudy;
use App\Portfolio\Application\DeleteCaseStudyHandler;
use App\Portfolio\Application\EditCaseStudy;
use App\Portfolio\Application\EditCaseStudyHandler;
use App\Portfolio\Application\EditCaseStudyResult;
use App\Portfolio\Application\GetCaseStudy;
use App\Portfolio\Application\ListCaseStudies;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyAdminSummarySchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyAdminViewSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyContentInputSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyVersionRequestSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\EditCaseStudyRequestSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\EditCaseStudyResultSchema;
use App\Shared\Application\Json\Shape;
use App\Shared\Domain\Publication\PublicationStatus;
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
 * Études de cas : liste, création, lecture, modification, suppression, sur
 * le modèle des articles. Chaque écriture et ses lignes d'audit (écouteur
 * synchrone) tiennent dans une transaction. Les erreurs du domaine (403,
 * 404, 409, 422) sont traduites par JsonErrorListener.
 */
#[AsController]
final readonly class CaseStudiesController
{
    public const string FIELDS = 'title, seoTitle, slug, description, client, period, role, summary, body, stack, stack[i], figures, figures[i].<champ>, coverMediaId, coverAlt, links, links[i].<champ>';

    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/case-studies', name: 'api_admin_case_studies_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listCaseStudies', summary: 'Études de cas, de la plus récente à la plus ancienne.', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\Parameter(name: 'status', description: 'Filtre facultatif par statut.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'in_review', 'published', 'unpublished']))]
    #[OA\Response(response: 200, description: 'Liste des études de cas.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: CaseStudyAdminSummarySchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Statut inconnu. Champ possible : status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function list(Request $request, ListCaseStudies $listCaseStudies): JsonResponse
    {
        $value = $request->query->all()['status'] ?? null;
        $status = null;
        if (null !== $value && '' !== $value) {
            $status = \is_string($value) ? PublicationStatus::tryFrom($value) : null;
            if (!$status instanceof PublicationStatus) {
                return JsonResponses::violations([['field' => 'status', 'message' => Shape::INVALID]]);
            }
        }

        return JsonResponses::ok($listCaseStudies($status));
    }

    #[Route('/api/admin/case-studies', name: 'api_admin_case_studies_create', methods: ['POST'])]
    #[OA\Post(operationId: 'createCaseStudy', summary: 'Crée une étude de cas en brouillon.', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyContentInputSchema::class)))]
    #[OA\Response(response: 201, description: 'Brouillon créé.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Données invalides : valeur mal typée ou clé inconnue (« Valeur invalide. »), ou règle du contenu. Champs possibles : ' . self::FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function create(Request $request, CreateCaseStudyHandler $handler): JsonResponse
    {
        $tree = JsonBody::decodeObject($request, CaseStudyInput::DEPTH);
        $payload = JsonBody::decode($request, CaseStudyInput::DEPTH);
        $violations = CaseStudyInput::content()->violationsAt($tree, 'body', '');
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new CreateCaseStudy(CaseStudyInput::fields($payload), $this->currentActor->get());
        $view = $this->entityManager->wrapInTransaction(static fn(): CaseStudyAdminView => $handler($command));

        return JsonResponses::ok($view, Response::HTTP_CREATED);
    }

    #[Route('/api/admin/case-studies/{id}', name: 'api_admin_case_studies_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getCaseStudy', summary: 'Une étude de cas, avec sa révision en attente.', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\Response(response: 200, description: 'L\'étude de cas.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $id, GetCaseStudy $getCaseStudy): JsonResponse
    {
        return JsonResponses::ok($getCaseStudy($id));
    }

    #[Route('/api/admin/case-studies/{id}', name: 'api_admin_case_studies_edit', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'editCaseStudy',
        description: 'Seuls les champs présents changent ; une liste (stack, figures, links) est remplacée entière. Sur une étude de cas publiée (même programmée), la modification de l\'agent, ou de Jean avec asRevision, devient l\'unique révision en attente : le contenu en ligne ne change pas. Revenir exactement au contenu en ligne retire la révision (outcome unchanged).',
        summary: 'Modifie une étude de cas.',
        security: [['bearer' => []]],
        tags: ['Réalisations'],
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: EditCaseStudyRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Modification appliquée, enregistrée comme révision, ou sans effet.', content: new OA\JsonContent(ref: new Model(type: EditCaseStudyResultSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'étude de cas a été modifiée entre-temps, ou révision déjà en attente quand Jean en propose une (revision_pending, avec son message).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: new Model(type: ErrorSchema::class)), new OA\Schema(ref: new Model(type: RevisionPendingErrorSchema::class))]))]
    #[OA\Response(response: 422, description: 'Données invalides. Champs possibles : version, changes, asRevision, ' . self::FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function edit(string $id, Request $request, EditCaseStudyHandler $handler): JsonResponse
    {
        $tree = JsonBody::decodeObject($request, CaseStudyInput::DEPTH);
        $payload = JsonBody::decode($request, CaseStudyInput::DEPTH);
        $violations = [];
        $version = CaseStudyInput::version($payload, $violations);
        $asRevision = $payload['asRevision'] ?? false;
        if (!\is_bool($asRevision)) {
            $violations[] = ['field' => 'asRevision', 'message' => Shape::INVALID];
        }
        $violations = [...$violations, ...CaseStudyInput::content()->violationsAt($tree->changes ?? null, 'changes', '')];
        $changes = $payload['changes'] ?? null;
        if ([] !== $violations || !\is_bool($asRevision) || !\is_array($changes)) {
            return JsonResponses::violations($violations);
        }

        $command = new EditCaseStudy($id, $version, CaseStudyInput::fields($changes), $asRevision, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): EditCaseStudyResult => $handler($command)));
    }

    #[Route('/api/admin/case-studies/{id}', name: 'api_admin_case_studies_delete', methods: ['DELETE'])]
    #[OA\Delete(operationId: 'deleteCaseStudy', description: 'Le corps {"version": int} est obligatoire : Jean supprime exactement l\'état qu\'il a vu. Une étude de cas publiée doit d\'abord être dépubliée ; une étude de cas citée par une page (en ligne ou dans une révision en attente) ne peut pas être supprimée.', summary: 'Supprime une étude de cas (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 204, description: 'Étude de cas supprimée.')]
    #[OA\Response(response: 400, description: 'Corps absent ou JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : l\'étude de cas a été modifiée entre-temps.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Version absente, étude de cas encore publiée, ou utilisée sur une page (« Cette étude de cas est utilisée sur une page. »). Champs possibles : version, status, id.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function delete(string $id, Request $request, DeleteCaseStudyHandler $handler): Response
    {
        $violations = [];
        $version = CaseStudyInput::version(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new DeleteCaseStudy($id, $version, $this->currentActor->get());
        $this->entityManager->wrapInTransaction(static function () use ($handler, $command): void {
            $handler($command);
        });

        return JsonResponses::noContent();
    }
}
