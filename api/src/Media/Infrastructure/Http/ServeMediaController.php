<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Http;

use App\Media\Domain\Media;
use App\Media\Domain\MediaStorage;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ServeMediaController
{
    public function __construct(private MediaStorage $storage) {}

    #[Route('/api/media/{file}', name: 'api_media_serve', methods: ['GET'])]
    #[OA\Get(operationId: 'getMedia', description: 'Le nom du fichier doit respecter ^[a-f0-9]{32}\.(jpg|png|webp)$. L\'image ne change jamais sous un même nom : cache immuable.', summary: 'Une image téléversée.', tags: ['Médias'])]
    #[OA\Parameter(name: 'file', in: 'path', required: true, schema: new OA\Schema(type: 'string', pattern: '^[a-f0-9]{32}\.(jpg|png|webp)$'), example: '0123456789abcdef0123456789abcdef.png')]
    #[OA\Response(
        response: 200,
        description: 'L\'image (Cache-Control: public, max-age=31536000, immutable ; X-Content-Type-Options: nosniff ; ETag).',
        content: [
            new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary')),
            new OA\MediaType(mediaType: 'image/png', schema: new OA\Schema(type: 'string', format: 'binary')),
            new OA\MediaType(mediaType: 'image/webp', schema: new OA\Schema(type: 'string', format: 'binary')),
        ],
    )]
    #[OA\Response(response: 304, description: 'Image inchangée (If-None-Match).')]
    #[OA\Response(response: 404, description: 'Nom invalide ou fichier absent.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function __invoke(Request $request, string $file): BinaryFileResponse
    {
        // Le nom est validé avant tout accès au disque (voir aussi LocalMediaStorage::pathOf).
        $mimeType = Media::mimeTypeOfFile($file);
        $path = null === $mimeType ? null : $this->storage->pathOf($file);
        if (null === $mimeType || null === $path) {
            throw new NotFoundHttpException('Média introuvable.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Une image ouverte directement ne peut ni exécuter de script ni charger quoi que ce soit.
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->setPublic();
        $response->setMaxAge(31_536_000);
        $response->headers->addCacheControlDirective('immutable');
        // Le nom est l'empreinte du contenu : il fait un ETag fiable sans relire le fichier.
        $response->setEtag(substr($file, 0, 32));
        $response->setAutoLastModified();
        $response->isNotModified($request);

        return $response;
    }
}
