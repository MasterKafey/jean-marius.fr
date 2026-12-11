<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Http;

use App\Media\Application\ImageSanitizer;
use App\Media\Application\InvalidUpload;
use App\Media\Application\UploadedMedia;
use App\Media\Application\UploadMedia;
use App\Media\Application\UploadMediaHandler;
use App\Media\Infrastructure\Http\Schema\MediaViewSchema;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\ViolationsSchema;
use App\Shared\Infrastructure\Security\CurrentActor;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class UploadMediaController
{
    public function __construct(
        private UploadMediaHandler $handler,
        private ImageSanitizer $sanitizer,
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private LoggerInterface $logger,
    ) {}

    #[Route('/api/admin/media', name: 'api_admin_media_upload', methods: ['POST'])]
    #[OA\Post(operationId: 'uploadMedia', description: 'Le type est déterminé depuis le contenu du fichier, jamais depuis son nom ni son Content-Type. Le même fichier envoyé deux fois renvoie le même média (200).', summary: 'Téléverse une image de couverture (JPEG, PNG ou WebP, 5 Mo au plus).', security: [['bearer' => []]], tags: ['Médias'])]
    #[OA\RequestBody(
        required: true,
        content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(
                required: ['file'],
                properties: [new OA\Property(property: 'file', description: 'L\'image : JPEG, PNG ou WebP, 5 Mo au plus, 8000 px et 24 mégapixels au plus. Elle est réencodée : ses métadonnées (EXIF, GPS…) ne sont jamais publiées.', type: 'string', format: 'binary')],
            ),
        ),
    )]
    #[OA\Response(response: 201, description: 'Image enregistrée.', content: new OA\JsonContent(ref: new Model(type: MediaViewSchema::class)))]
    #[OA\Response(response: 200, description: 'Ce fichier avait déjà été envoyé : média existant.', content: new OA\JsonContent(ref: new Model(type: MediaViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: 'Accès refusé.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Fichier refusé. Champ possible : file.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function __invoke(Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            // Au-delà de post_max_size, PHP jette tout le corps : seul Content-Length révèle la taille.
            $declared = (int) $request->headers->get('Content-Length');

            return $this->refused($declared > UploadMediaHandler::MAX_BYTES ? InvalidUpload::tooLarge() : InvalidUpload::missing());
        }
        $error = $file->getError();
        if (\in_array($error, [\UPLOAD_ERR_NO_TMP_DIR, \UPLOAD_ERR_CANT_WRITE, \UPLOAD_ERR_EXTENSION], true)) {
            // Panne du serveur, pas une saisie à corriger : 500 et trace dans le journal.
            $message = \sprintf('Envoi impossible côté serveur (erreur PHP %d).', $error);
            $this->logger->critical($message);

            // Comme toute panne : le gestionnaire par défaut fabrique le 500 (voir JsonErrorListener).
            throw new \RuntimeException($message);
        }
        if (\UPLOAD_ERR_OK !== $error) {
            $tooLarge = \in_array($error, [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true);

            return $this->refused($tooLarge ? InvalidUpload::tooLarge() : InvalidUpload::missing());
        }

        $command = new UploadMedia($file->getPathname(), $this->currentActor->get());

        try {
            // Ligne du média et ligne d'audit (écouteur synchrone) : une seule transaction.
            $view = $this->entityManager->wrapInTransaction(fn(): UploadedMedia => ($this->handler)($command));
        } catch (InvalidUpload $e) {
            return $this->refused($e);
        } catch (UniqueConstraintViolationException $e) {
            // Même fichier envoyé en même temps : l'autre requête a enregistré le média entre la
            // recherche par empreinte et l'insertion. wrapInTransaction a fermé l'EntityManager :
            // on relit la ligne gagnante par DBAL.
            $view = $this->existing($file->getPathname()) ?? throw $e;
        }

        return $this->noStore(new JsonResponse(
            ['id' => $view->id, 'url' => $view->url, 'width' => $view->width, 'height' => $view->height],
            $view->created ? Response::HTTP_CREATED : Response::HTTP_OK,
        ));
    }

    private function existing(string $path): ?UploadedMedia
    {
        // L'empreinte est celle de l'image réencodée (ce qui est servi), pas celle du fichier reçu.
        $mimeType = new \finfo(\FILEINFO_MIME_TYPE)->file($path);
        try {
            $sha256 = hash('sha256', $this->sanitizer->sanitize($path, (string) $mimeType)->bytes);
        } catch (InvalidUpload) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT id, file, width, height FROM media WHERE sha256 = ?', [$sha256]);
        if (false === $row || !\is_string($row['id']) || !\is_string($row['file']) || !\is_int($row['width']) || !\is_int($row['height'])) {
            return null;
        }

        return new UploadedMedia($row['id'], $row['file'], '/media/' . $row['file'], $row['width'], $row['height'], false);
    }

    private function refused(InvalidUpload $reason): JsonResponse
    {
        return $this->noStore(new JsonResponse(
            ['violations' => [['field' => 'file', 'message' => $reason->getMessage()]]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        ));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
