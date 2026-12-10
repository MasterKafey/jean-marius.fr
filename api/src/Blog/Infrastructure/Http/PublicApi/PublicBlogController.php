<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\PublicApi;

use App\Blog\Application\GetPublishedArticle;
use App\Blog\Application\ListPublishedArticles;
use App\Blog\Application\ListPublishedCategories;
use App\Blog\Infrastructure\Http\Admin\ArticleInput;
use App\Blog\Infrastructure\Http\PublicApi\Schema\PublicArticlePageSchema;
use App\Blog\Infrastructure\Http\PublicApi\Schema\PublicArticleViewSchema;
use App\Blog\Infrastructure\Http\PublicApi\Schema\PublicCategoryViewSchema;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\ViolationsSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Blog public, en lecture seule. Jamais mis en cache (Cache-Control: no-store) :
 * une publication programmée apparaît à la minute exacte. Les erreurs du
 * domaine (404) sont traduites par JsonErrorListener.
 */
#[AsController]
final readonly class PublicBlogController
{
    /** Plus grand numéro de page accepté : au-delà, la valeur est invalide. */
    private const int PAGE_DIGITS_MAX = 9;

    #[Route('/api/articles', name: 'api_articles_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listPublishedArticles', description: 'Articles visibles à l\'instant de la requête, du plus récent au plus ancien, 10 par page. Une page au-delà de la dernière renvoie items vide avec le vrai total.', summary: 'Articles publiés.', tags: ['Blog public'])]
    #[OA\Parameter(name: 'page', description: 'Numéro de page, entier supérieur ou égal à 1 (1 par défaut).', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1, minimum: 1))]
    #[OA\Parameter(name: 'category', description: 'Slug d\'une catégorie.', in: 'query', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Une page d\'articles (Cache-Control: no-store).', content: new OA\JsonContent(ref: new Model(type: PublicArticlePageSchema::class, name: 'PublicArticlePage')))]
    #[OA\Response(response: 404, description: 'Catégorie inconnue.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Page invalide. Champ possible : page.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function list(Request $request, ListPublishedArticles $listArticles): JsonResponse
    {
        $page = $this->page($request->query->all()['page'] ?? null);
        if (null === $page) {
            return JsonResponses::violations([['field' => 'page', 'message' => ArticleInput::INVALID]]);
        }

        $category = $request->query->all()['category'] ?? null;

        return JsonResponses::ok($listArticles($page, \is_string($category) && '' !== $category ? $category : null));
    }

    #[Route('/api/articles/{slug}', name: 'api_articles_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getPublishedArticle', description: 'Le slug peut être un ancien slug : la réponse porte alors le slug courant, et le front redirige. Un slug qui ne respecte pas le motif, un article absent ou non visible : 404.', summary: 'Un article publié.', tags: ['Blog public'])]
    #[OA\Response(response: 200, description: 'L\'article (Cache-Control: no-store).', content: new OA\JsonContent(ref: new Model(type: PublicArticleViewSchema::class, name: 'PublicArticleView')))]
    #[OA\Response(response: 404, description: 'Article introuvable ou pas encore visible.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $slug, GetPublishedArticle $getArticle): JsonResponse
    {
        return JsonResponses::ok($getArticle($slug));
    }

    #[Route('/api/categories', name: 'api_categories_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listPublishedCategories', description: 'Seules les catégories qui ont au moins un article visible figurent dans la liste.', summary: 'Catégories du blog, par ordre alphabétique.', tags: ['Blog public'])]
    #[OA\Response(response: 200, description: 'Catégories (Cache-Control: no-store).', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: PublicCategoryViewSchema::class, name: 'PublicCategoryView'))))]
    public function categories(ListPublishedCategories $listCategories): JsonResponse
    {
        return JsonResponses::ok($listCategories());
    }

    /**
     * @return int<1, max>|null null si la valeur n'est pas un entier de 1 à 999 999 999
     */
    private function page(mixed $value): ?int
    {
        if (null === $value) {
            return 1;
        }
        if (!\is_string($value) || 1 !== preg_match('/^[1-9][0-9]{0,' . (self::PAGE_DIGITS_MAX - 1) . '}$/', $value)) {
            return null;
        }

        return max(1, (int) $value);
    }
}
