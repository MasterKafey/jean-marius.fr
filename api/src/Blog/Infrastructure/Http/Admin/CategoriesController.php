<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin;

use App\Blog\Application\CategoryView;
use App\Blog\Application\CreateCategory;
use App\Blog\Application\CreateCategoryHandler;
use App\Blog\Application\DeleteCategory;
use App\Blog\Application\DeleteCategoryHandler;
use App\Blog\Application\ListCategories;
use App\Blog\Application\RenameCategory;
use App\Blog\Application\RenameCategoryHandler;
use App\Blog\Infrastructure\Http\Admin\Schema\CategoryNameRequestSchema;
use App\Blog\Infrastructure\Http\Admin\Schema\CategoryViewSchema;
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
 * Catégories du blog. Chaque écriture et sa ligne d'audit tiennent dans une transaction.
 */
#[AsController]
final readonly class CategoriesController
{
    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/categories', name: 'api_admin_categories_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listCategories', summary: 'Catégories, par ordre alphabétique.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\Response(response: 200, description: 'Liste des catégories.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: CategoryViewSchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function list(ListCategories $listCategories): JsonResponse
    {
        return JsonResponses::ok($listCategories());
    }

    #[Route('/api/admin/categories', name: 'api_admin_categories_create', methods: ['POST'])]
    #[OA\Post(operationId: 'createCategory', summary: 'Crée une catégorie.', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CategoryNameRequestSchema::class)))]
    #[OA\Response(response: 201, description: 'Catégorie créée.', content: new OA\JsonContent(ref: new Model(type: CategoryViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Nom invalide ou déjà pris. Champ possible : name.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function create(Request $request, CreateCategoryHandler $handler): JsonResponse
    {
        $name = $this->name($request);
        if (null === $name) {
            return $this->invalidName();
        }

        $command = new CreateCategory($name, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): CategoryView => $handler($command)), Response::HTTP_CREATED);
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_rename', methods: ['PUT'])]
    #[OA\Put(operationId: 'renameCategory', description: 'Le slug ne change pas : les URLs restent stables. Le libellé change sur les articles publiés sans validation : réservé à Jean.', summary: 'Renomme une catégorie (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CategoryNameRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Catégorie renommée.', content: new OA\JsonContent(ref: new Model(type: CategoryViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Catégorie introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Nom invalide ou déjà pris. Champ possible : name.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function rename(string $id, Request $request, RenameCategoryHandler $handler): JsonResponse
    {
        $name = $this->name($request);
        if (null === $name) {
            return $this->invalidName();
        }

        $command = new RenameCategory($id, $name, $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): CategoryView => $handler($command)));
    }

    #[Route('/api/admin/categories/{id}', name: 'api_admin_categories_delete', methods: ['DELETE'])]
    #[OA\Delete(operationId: 'deleteCategory', summary: 'Supprime une catégorie vide (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Blog'])]
    #[OA\Response(response: 204, description: 'Catégorie supprimée.')]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Action réservée au compte de Jean.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Catégorie introuvable.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'La catégorie contient des articles (en ligne ou en révision), y compris si un article vient d\'y être classé. Champ possible : name.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function delete(string $id, DeleteCategoryHandler $handler): Response
    {
        $command = new DeleteCategory($id, $this->currentActor->get());
        $this->entityManager->wrapInTransaction(static function () use ($handler, $command): void {
            $handler($command);
        });

        return JsonResponses::noContent();
    }

    private function name(Request $request): ?string
    {
        $name = JsonBody::decode($request)['name'] ?? null;

        return \is_string($name) ? $name : null;
    }

    private function invalidName(): JsonResponse
    {
        return JsonResponses::violations([['field' => 'name', 'message' => ArticleInput::INVALID]]);
    }
}
