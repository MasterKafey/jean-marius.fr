<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\Admin;

use App\Contact\Application\ChangeContactMessageStatus;
use App\Contact\Application\ChangeContactMessageStatusHandler;
use App\Contact\Application\ContactMessageView;
use App\Contact\Application\CountUnreadContactMessages;
use App\Contact\Application\DeleteContactMessage;
use App\Contact\Application\DeleteContactMessageHandler;
use App\Contact\Application\GetContactMessage;
use App\Contact\Application\ListContactMessages;
use App\Contact\Infrastructure\Http\Admin\Schema\ChangeContactMessageStatusRequestSchema;
use App\Contact\Infrastructure\Http\Admin\Schema\ContactMessageViewSchema;
use App\Contact\Infrastructure\Http\Admin\Schema\UnreadContactMessagesCountSchema;
use App\Shared\Application\JsonType;
use App\Shared\Application\RequestShape;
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
 * Messages de contact : réservés au compte de Jean, l'agent reçoit 403 sur
 * chaque route (vérifié par l'application, avant toute recherche ou
 * validation). Chaque écriture et sa ligne d'audit tiennent dans une
 * transaction. Les erreurs du domaine (403, 404, 422) sont traduites par
 * JsonErrorListener.
 */
#[AsController]
final readonly class ContactMessagesController
{
    private const string FORBIDDEN = 'Action réservée au compte de Jean : l\'agent n\'a pas accès aux messages.';

    public function __construct(
        private CurrentActor $currentActor,
        private EntityManagerInterface $entityManager,
    ) {}

    #[Route('/api/admin/contact-messages', name: 'api_admin_contact_messages_list', methods: ['GET'])]
    #[OA\Get(operationId: 'listContactMessages', description: 'Sans filtre, les messages indésirables sont exclus.', summary: 'Messages de contact, non lus d\'abord puis du plus récent au plus ancien (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Messages'])]
    #[OA\Parameter(name: 'statut', description: 'Filtre facultatif : seulement les messages de ce statut (indesirable pour l\'onglet « Indésirables »).', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['non_lu', 'lu', 'traite', 'indesirable']))]
    #[OA\Response(response: 200, description: 'Liste des messages.', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: ContactMessageViewSchema::class))))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: self::FORBIDDEN, content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Statut inconnu (« Valeur invalide. » sur statut).', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function list(Request $request, ListContactMessages $listMessages): JsonResponse
    {
        return JsonResponses::ok($listMessages($this->currentActor->get(), $this->statusFilter($request)));
    }

    #[Route('/api/admin/contact-messages/unread-count', name: 'api_admin_contact_messages_unread_count', methods: ['GET'], priority: 1)]
    #[OA\Get(operationId: 'countUnreadContactMessages', summary: 'Nombre de messages non lus (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Messages'])]
    #[OA\Response(response: 200, description: 'Nombre de messages non lus.', content: new OA\JsonContent(ref: new Model(type: UnreadContactMessagesCountSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: self::FORBIDDEN, content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function unreadCount(CountUnreadContactMessages $countUnread): JsonResponse
    {
        return JsonResponses::ok(['count' => $countUnread($this->currentActor->get())]);
    }

    #[Route('/api/admin/contact-messages/{id}', name: 'api_admin_contact_messages_get', methods: ['GET'])]
    #[OA\Get(operationId: 'getContactMessage', description: 'Ouvrir un message ne change pas son statut.', summary: 'Un message de contact (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Messages'])]
    #[OA\Response(response: 200, description: 'Le message.', content: new OA\JsonContent(ref: new Model(type: ContactMessageViewSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: self::FORBIDDEN, content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Message introuvable (supprimé ou purgé).', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function get(string $id, GetContactMessage $getMessage): JsonResponse
    {
        return JsonResponses::ok($getMessage($id, $this->currentActor->get()));
    }

    #[Route('/api/admin/contact-messages/{id}/status', name: 'api_admin_contact_messages_status', methods: ['POST'])]
    #[OA\Post(operationId: 'changeContactMessageStatus', description: 'Les quatre statuts vont dans tous les sens (indesirable : « Marquer comme indésirable », retour en non_lu : « Ce n\'est pas du spam »). Sans effet (ni écriture ni audit) si le message a déjà ce statut. L\'audit ne garde que l\'identifiant et le statut.', summary: 'Change le statut d\'un message (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Messages'])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: ChangeContactMessageStatusRequestSchema::class)))]
    #[OA\Response(response: 200, description: 'Message avec son nouveau statut.', content: new OA\JsonContent(ref: new Model(type: ContactMessageViewSchema::class)))]
    #[OA\Response(response: 400, description: 'Corps JSON invalide.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: self::FORBIDDEN, content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Message introuvable (supprimé ou purgé).', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 422, description: 'Statut absent, inconnu ou mal typé, ou clé inconnue (« Valeur invalide. » sur status).', content: new OA\JsonContent(ref: new Model(type: ViolationsSchema::class)))]
    public function changeStatus(string $id, Request $request, ChangeContactMessageStatusHandler $handler): JsonResponse
    {
        $command = new ChangeContactMessageStatus($id, $this->status(JsonBody::decode($request)), $this->currentActor->get());

        return JsonResponses::ok($this->entityManager->wrapInTransaction(static fn(): ContactMessageView => $handler($command)));
    }

    #[Route('/api/admin/contact-messages/{id}', name: 'api_admin_contact_messages_delete', methods: ['DELETE'])]
    #[OA\Delete(operationId: 'deleteContactMessage', description: 'L\'audit ne garde que l\'identifiant et le dernier statut.', summary: 'Supprime un message (compte de Jean uniquement).', security: [['bearer' => []]], tags: ['Messages'])]
    #[OA\Response(response: 204, description: 'Message supprimé.')]
    #[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré.', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 403, description: self::FORBIDDEN, content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    #[OA\Response(response: 404, description: 'Message introuvable (supprimé ou purgé).', content: new OA\JsonContent(ref: new Model(type: ErrorSchema::class)))]
    public function delete(string $id, DeleteContactMessageHandler $handler): Response
    {
        $command = new DeleteContactMessage($id, $this->currentActor->get());
        $this->entityManager->wrapInTransaction(static function () use ($handler, $command): void {
            $handler($command);
        });

        return JsonResponses::noContent();
    }

    /**
     * Le filtre ?statut= : null s'il est absent ou vide. Une valeur qui n'est
     * pas une chaîne (statut[]=…) devient une chaîne vide, que l'application
     * refuse (422) après avoir vérifié le droit : l'agent reçoit toujours 403.
     */
    private function statusFilter(Request $request): ?string
    {
        $value = $request->query->all()['statut'] ?? null;
        if (null === $value || '' === $value) {
            return null;
        }

        return \is_string($value) ? $value : '';
    }

    /**
     * Le statut d'un corps {"status": string} ; tout autre corps donne un
     * statut vide, que le handler refuse (422) après avoir vérifié le droit :
     * l'agent reçoit toujours 403.
     *
     * @param array<array-key, mixed> $payload
     */
    private function status(array $payload): string
    {
        if ([] !== RequestShape::violations($payload, ['status' => JsonType::String], 'body')) {
            return '';
        }
        $status = $payload['status'] ?? '';

        return \is_string($status) ? $status : '';
    }
}
