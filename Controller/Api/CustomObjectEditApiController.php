<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\Api;

use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionEditException;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionEditor;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Edit an existing Custom Object over the REST API: PATCH /api/customobjects/{alias} (names, description),
 * PATCH and DELETE /api/customobjects/{alias}/fields/{fieldAlias}. Every call is a dry run (diff, affected item count) unless dryRun=false;
 * data that would be lost needs confirmDataLoss=true as well. The edit rules are in CustomObjectDefinitionEditor.
 */
class CustomObjectEditApiController extends AbstractController
{
    public function __construct(
        private CustomObjectDefinitionEditor $editor,
        private CustomObjectModel $customObjectModel,
        private CustomObjectPermissionProvider $permissionProvider,
        private ?ConfirmationService $confirmations = null,
    ) {
    }

    public function editObjectAction(Request $request, string $objectAlias): JsonResponse
    {
        return $this->handle($request, $objectAlias, null, fn (CustomObject $object, array $body, bool $dryRun, ?CustomField $field, bool $confirmDataLoss): array => $this->editor->editObject($object, $body, $dryRun));
    }

    public function editFieldAction(Request $request, string $objectAlias, string $fieldAlias): JsonResponse
    {
        return $this->handle($request, $objectAlias, $fieldAlias, fn (CustomObject $object, array $body, bool $dryRun, ?CustomField $field, bool $confirmDataLoss): array => $this->editor->editField(
            $object,
            $field,
            $body,
            $dryRun,
            $confirmDataLoss
        ));
    }

    public function deleteFieldAction(Request $request, string $objectAlias, string $fieldAlias): JsonResponse
    {
        return $this->handle($request, $objectAlias, $fieldAlias, fn (CustomObject $object, array $body, bool $dryRun, ?CustomField $field, bool $confirmDataLoss): array => $this->editor->deleteField(
            $object,
            $field,
            $dryRun,
            $confirmDataLoss
        ), false);
    }

    private function handle(Request $request, string $objectAlias, ?string $fieldAlias, callable $edit, bool $hasBody = true): JsonResponse
    {
        $body = [];
        if ($hasBody) {
            $body = json_decode((string) $request->getContent(), true);
            if (!is_array($body)) {
                return $this->errorResponse('The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
            }
        }

        try {
            // before the lookup: a 404 must not tell a caller without permission which aliases exist
            $this->permissionProvider->canViewAtAll();
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
            $this->permissionProvider->canEdit($customObject);
            $field = null;
            if (null !== $fieldAlias) {
                $field = $this->findField($customObject, $fieldAlias);
            }
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        } catch (NotFoundException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $dryRun = $this->flag($request, $body, 'dryRun', true);
        $confirmDataLoss = $this->flag($request, $body, 'confirmDataLoss', false);
        unset($body['dryRun'], $body['confirmDataLoss']);

        try {
            $report = $edit($customObject, $body, $dryRun, $field, $confirmDataLoss);
            if ($dryRun && null !== $this->confirmations && $request->attributes->has('_route')) {
                // the key stores the arguments of the equivalent MCP tool; a call from an MCP tool (no route) gets its key from the MCP server
                $report = $this->confirmations->withKey($report, $hasBody ? 'custom_objects_edit_definition' : 'custom_objects_delete_field', $this->keyArgs($objectAlias, $fieldAlias, $body, $confirmDataLoss, $hasBody), true);
            }

            return new JsonResponse($report);
        } catch (DefinitionEditException $e) {
            return new JsonResponse(
                ['errors' => array_map(static fn (string $message): array => ['message' => $message], $e->getErrors())],
                $e->isConflict() ? Response::HTTP_CONFLICT : Response::HTTP_BAD_REQUEST
            );
        }
    }

    /**
     * The arguments of the equivalent MCP tool (custom_objects_edit_definition / custom_objects_delete_field), without dryRun.
     *
     * @param mixed[] $body
     *
     * @return mixed[]
     */
    private function keyArgs(string $objectAlias, ?string $fieldAlias, array $body, bool $confirmDataLoss, bool $hasBody): array
    {
        $args = ['alias' => $objectAlias, 'confirmDataLoss' => $confirmDataLoss];
        if (null !== $fieldAlias) {
            $args['field'] = $fieldAlias;
        }
        if ($hasBody) {
            $args['changes'] = $body;
        }

        return $args;
    }

    /**
     * @throws NotFoundException
     */
    private function findField(CustomObject $customObject, string $fieldAlias): CustomField
    {
        foreach ($customObject->getCustomFields() as $field) {
            if ($field->getAlias() === $fieldAlias) {
                return $field;
            }
        }

        throw new NotFoundException(sprintf('Custom Object "%s" has no field "%s".', (string) $customObject->getAlias(), $fieldAlias));
    }

    /**
     * A flag comes from the body or the query string; the body wins.
     *
     * @param mixed[] $body
     */
    private function flag(Request $request, array $body, string $name, bool $default): bool
    {
        $value = $body[$name] ?? $request->query->get($name, $default);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['message' => $message]]], $status);
    }
}
