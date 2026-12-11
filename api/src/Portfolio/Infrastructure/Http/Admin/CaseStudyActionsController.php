<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin;

use App\Portfolio\Application\ApproveCaseStudyRevision;
use App\Portfolio\Application\ApproveCaseStudyRevisionHandler;
use App\Portfolio\Application\CaseStudyAdminView;
use App\Portfolio\Application\PublishCaseStudy;
use App\Portfolio\Application\PublishCaseStudyHandler;
use App\Portfolio\Application\RejectCaseStudyRevision;
use App\Portfolio\Application\RejectCaseStudyRevisionHandler;
use App\Portfolio\Application\SendCaseStudyBackToDraft;
use App\Portfolio\Application\SendCaseStudyBackToDraftHandler;
use App\Portfolio\Application\SubmitCaseStudyForReview;
use App\Portfolio\Application\SubmitCaseStudyForReviewHandler;
use App\Portfolio\Application\UnpublishCaseStudy;
use App\Portfolio\Application\UnpublishCaseStudyHandler;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyAdminViewSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\CaseStudyVersionRequestSchema;
use App\Portfolio\Infrastructure\Http\Admin\Schema\PublishCaseStudyRequestSchema;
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
 * Cycle de vie d'une étude de cas et décision sur sa révision, comme pour
 * les articles. Chaque action porte la version que le client a lue : Jean
 * publie, valide ou rejette exactement l'état qu'il a vu (409 sinon).
 */
#[AsController]
final readonly class CaseStudyActionsController
{
    private const string COMPLETENESS_FIELDS = 'title, seoTitle, description, summary, body, coverAlt, figures[i].<champ>, links[i].<champ>';

    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/case-studies/{id}/submit-for-review', name: 'api_admin_case_studies_submit_for_review', methods: ['POST'])]
    #[OA\Post(operationId: 'submitCaseStudyForReview', description: 'Exige une étude de cas complète : titre, description, résumé, contenu, texte alternatif si une couverture est choisie.', summary: 'Envoie un brouillon en relecture.', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Étude de cas en relecture.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Étude de cas incomplète ou pas en brouillon. Champs possibles : version, status, ' . self::COMPLETENESS_FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function submitForReview(string $id, Request $request, SubmitCaseStudyForReviewHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): CaseStudyAdminView => $handler(new SubmitCaseStudyForReview($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/case-studies/{id}/back-to-draft', name: 'api_admin_case_studies_back_to_draft', methods: ['POST'])]
    #[OA\Post(operationId: 'sendCaseStudyBackToDraft', summary: 'Renvoie une étude de cas en relecture vers les brouillons.', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Étude de cas en brouillon.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Étude de cas pas en relecture. Champs possibles : version, status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function backToDraft(string $id, Request $request, SendCaseStudyBackToDraftHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): CaseStudyAdminView => $handler(new SendCaseStudyBackToDraft($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/case-studies/{id}/publish', name: 'api_admin_case_studies_publish', methods: ['POST'])]
    #[OA\Post(
        operationId: 'publishCaseStudy',
        description: 'L\'agent ne publie que si Jean l\'a autorisé (réglage agentCanPublish, le même que pour les articles), et jamais une étude de cas dépubliée. Une date future la programme.',
        summary: 'Publie une étude de cas complète.',
        security: [['bearer' => []]],
        tags: ['Réalisations'],
    )]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: PublishCaseStudyRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Étude de cas publiée ou programmée.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'L\'agent n\'a pas le droit de publier.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Étude de cas incomplète, déjà publiée ou date invalide. Champs possibles : version, publishedAt, status, ' . self::COMPLETENESS_FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function publish(string $id, Request $request, PublishCaseStudyHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request);
        $violations = [];
        $version = CaseStudyInput::version($payload, $violations);
        $publishedAt = CaseStudyInput::publicationDate($payload['publishedAt'] ?? null, $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        $command = new PublishCaseStudy($id, $version, $publishedAt, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): CaseStudyAdminView => $handler($command)));
    }

    #[Route('/api/admin/case-studies/{id}/unpublish', name: 'api_admin_case_studies_unpublish', methods: ['POST'])]
    #[OA\Post(operationId: 'unpublishCaseStudy', summary: 'Dépublie une étude de cas (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Étude de cas dépubliée.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Étude de cas pas publiée. Champs possibles : version, status.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function unpublish(string $id, Request $request, UnpublishCaseStudyHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): CaseStudyAdminView => $handler(new UnpublishCaseStudy($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/case-studies/{id}/revision/approve', name: 'api_admin_case_studies_revision_approve', methods: ['POST'])]
    #[OA\Post(operationId: 'approveCaseStudyRevision', description: 'La révision remplace le contenu en ligne ; un changement de slug garde l\'ancien (redirection 308).', summary: 'Valide la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision validée.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision, ou révision invalide. Champs possibles : version, revision, ' . self::COMPLETENESS_FIELDS . '.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function approveRevision(string $id, Request $request, ApproveCaseStudyRevisionHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): CaseStudyAdminView => $handler(new ApproveCaseStudyRevision($id, $version, $this->currentActor->get())));
    }

    #[Route('/api/admin/case-studies/{id}/revision/reject', name: 'api_admin_case_studies_revision_reject', methods: ['POST'])]
    #[OA\Post(operationId: 'rejectCaseStudyRevision', summary: 'Rejette la révision en attente (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Réalisations'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CaseStudyVersionRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Révision rejetée.', content: new OA\JsonContent(ref: new Model(type: CaseStudyAdminViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Étude de cas introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 409, description: 'Version périmée : la révision a changé depuis que Jean l\'a vue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Aucune révision en attente. Champs possibles : version, revision.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function rejectRevision(string $id, Request $request, RejectCaseStudyRevisionHandler $handler): JsonResponse
    {
        return $this->run($request, fn(int $version): CaseStudyAdminView => $handler(new RejectCaseStudyRevision($id, $version, $this->currentActor->get())));
    }

    /**
     * Lit {"version": int}, puis exécute l'action et son audit dans une transaction.
     *
     * @param \Closure(int): CaseStudyAdminView $action
     */
    private function run(Request $request, \Closure $action): JsonResponse
    {
        $violations = [];
        $version = CaseStudyInput::version(JsonBody::decode($request), $violations);
        if ([] !== $violations) {
            return JsonResponses::violations($violations);
        }

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): CaseStudyAdminView => $action($version)));
    }
}
