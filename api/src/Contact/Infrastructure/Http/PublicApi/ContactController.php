<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use App\Contact\Application\SubmitContactMessage;
use App\Contact\Application\SubmitContactMessageHandler;
use App\Contact\Infrastructure\Http\PublicApi\Schema\ContactFormTokenSchema;
use App\Contact\Infrastructure\Http\PublicApi\Schema\ContactRateLimitedSchema;
use App\Contact\Infrastructure\Http\PublicApi\Schema\ContactReceivedSchema;
use App\Contact\Infrastructure\Http\PublicApi\Schema\ContactSubmissionSchema;
use App\Shared\Infrastructure\Http\JsonBody;
use App\Shared\Infrastructure\Http\JsonResponses;
use App\Shared\Infrastructure\Http\Schema\ErrorSchema;
use App\Shared\Infrastructure\Http\Schema\ViolationsSchema;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page contact, routes publiques (hors du pare-feu de l'admin), appelées de
 * serveur à serveur par la Server Action du front. Ordre de traitement :
 * champ piège et jeton (échec : 202 silencieux, identique à un envoi reçu),
 * limite de débit (429), validation (422, traduite par JsonErrorListener),
 * enregistrement, puis notification, sauf pour un message mis en
 * quarantaine (même réponse 202, statut indésirable, aucun e-mail).
 */
#[AsController]
final readonly class ContactController
{
    public const string TOO_MANY_MESSAGES = 'Trop de messages envoyés. Réessayez dans une heure.';

    public function __construct(
        private FormToken $formToken,
        private ClientIp $clientIp,
        private ContactThrottle $throttle,
    ) {}

    #[Route('/api/contact/form-token', name: 'api_contact_form_token', methods: ['GET'])]
    #[OA\Get(operationId: 'getContactFormToken', description: 'À demander à l\'affichage du formulaire et à renvoyer avec l\'envoi.', summary: 'Jeton du formulaire de contact.', tags: ['Contact'])]
    #[OA\Response(response: 200, description: 'Jeton émis.', content: new OA\JsonContent(ref: new Model(type: ContactFormTokenSchema::class)))]
    public function formToken(): JsonResponse
    {
        return JsonResponses::ok(['token' => $this->formToken->issue()]);
    }

    #[Route('/api/contact', name: 'api_contact_submit', methods: ['POST'])]
    #[OA\Post(operationId: 'submitContactMessage', description: 'Un envoi dont le champ piège est rempli ou dont le jeton est absent, invalide, trop récent ou expiré reçoit la même réponse 202 qu\'un envoi reçu, sans rien enregistrer ni envoyer, et ne consomme pas le quota.', summary: 'Envoie un message à Jean.', tags: ['Contact'])]
    #[OA\Parameter(name: 'X-Client-Ip', description: 'IP du visiteur, transmise par la Server Action du front. Prise en compte pour la limite de débit seulement avec X-Contact-Proxy-Key valide.', in: 'header', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'X-Contact-Proxy-Key', description: 'Secret partagé (CONTACT_PROXY_SECRET) qui rend X-Client-Ip digne de confiance.', in: 'header', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ContactSubmissionSchema::class)))]
    #[OA\Response(response: 202, description: 'Envoi reçu (ou écarté sans le dire).', content: new OA\JsonContent(ref: new Model(type: ContactReceivedSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON illisible.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Champs invalides.', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    #[OA\Response(
        response: 429,
        description: self::TOO_MANY_MESSAGES,
        headers: [new OA\Header(header: 'Retry-After', description: 'Secondes avant un nouvel envoi.', schema: new OA\Schema(type: 'integer', minimum: 1))],
        content: new OA\JsonContent(ref: new Model(type: ContactRateLimitedSchema::class)),
    )]
    public function submit(Request $request, SubmitContactMessageHandler $handler): JsonResponse
    {
        $payload = JsonBody::decode($request);
        if ($this->honeypotFilled($payload) || !$this->tokenValid($payload)) {
            return $this->received();
        }

        $limit = $this->throttle->consume($this->clientIp->of($request));
        if (!$limit->isAccepted()) {
            // Heure murale et non le service d'horloge : le limiteur de Symfony
            // calcule getRetryAfter() avec microtime(), hors de toute horloge injectée.
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            return JsonResponses::error('too_many_messages', Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $retryAfter], self::TOO_MANY_MESSAGES);
        }

        // Preuve ALTCHA : vérifiée à la tâche suivante ; d'ici là, toujours valide.
        $handler(new SubmitContactMessage($payload, proofValid: true));

        return $this->received();
    }

    private function received(): JsonResponse
    {
        return JsonResponses::ok(['status' => 'received'], Response::HTTP_ACCEPTED);
    }

    /**
     * Rempli : toute valeur autre qu'absente, nulle ou une chaîne blanche.
     *
     * @param array<array-key, mixed> $payload
     */
    private function honeypotFilled(array $payload): bool
    {
        $website = $payload['website'] ?? null;

        return null !== $website && (!\is_string($website) || '' !== trim($website));
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function tokenValid(array $payload): bool
    {
        $token = $payload['token'] ?? null;

        return \is_string($token) && $this->formToken->isValid($token);
    }
}
