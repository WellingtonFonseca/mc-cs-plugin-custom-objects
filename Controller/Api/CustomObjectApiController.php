<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\Api;

use Mautic\LeadBundle\Entity\LeadList;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionAlreadyExistsException;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionImportException;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\InUseException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionExporter;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionImporter;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectVersionManager;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Custom Object TYPE over the REST API: POST /api/customobjects, GET and DELETE /api/customobjects/{alias}.
 * The rules, the answers and the traps are in wiki/custom-objects-api.md.
 */
class CustomObjectApiController extends AbstractController
{
    public function __construct(
        private CustomObjectDefinitionImporter $importer,
        private CustomObjectDefinitionExporter $exporter,
        private CustomObjectModel $customObjectModel,
        private CustomItemModel $customItemModel,
        private CustomObjectPermissionProvider $permissionProvider,
        private CustomObjectVersionManager $versionManager,
        private ?ConfirmationService $confirmations = null,
    ) {
    }

    public function createAction(Request $request): JsonResponse
    {
        try {
            $this->permissionProvider->canCreate();
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        }

        try {
            // create-only: an alias that exists is refused by the importer before it saves anything (it would add the missing fields)
            $result = $this->importer->import((string) $request->getContent(), true, true);
        } catch (DefinitionAlreadyExistsException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_CONFLICT);
        } catch (DefinitionImportException $e) {
            return new JsonResponse(
                ['errors' => array_map(static fn (string $message): array => ['message' => $message], $e->getErrors())],
                Response::HTTP_BAD_REQUEST
            );
        }

        $customObject = $result->getCustomObject();

        return new JsonResponse([
            'id'           => $customObject->getId(),
            'alias'        => $customObject->getAlias(),
            'customFields' => array_values(array_map(
                static fn (CustomField $field): array => ['id' => $field->getId(), 'alias' => $field->getAlias(), 'type' => $field->getType()],
                $customObject->getCustomFields()->toArray()
            )),
        ], Response::HTTP_CREATED);
    }

    /**
     * Same as the MCP custom_objects_apply_definition: adds the missing fields to an existing object (creates it when the alias is new).
     * dryRun defaults to true and saves nothing.
     */
    public function applyDefinitionAction(Request $request, string $objectAlias): JsonResponse
    {
        $definition = json_decode((string) $request->getContent(), true);
        if (!is_array($definition)) {
            return $this->errorResponse('The body must be the definition JSON object.', Response::HTTP_BAD_REQUEST);
        }
        $definition['alias'] ??= $objectAlias;
        if ($definition['alias'] !== $objectAlias) {
            return $this->errorResponse(sprintf('The alias in the body ("%s") differs from the one in the URL ("%s").', is_scalar($definition['alias']) ? $definition['alias'] : '?', $objectAlias), Response::HTTP_BAD_REQUEST);
        }

        $dryRun = $request->query->get('dryRun');
        $dryRun = (null === $dryRun || '' === $dryRun) ? true : filter_var($dryRun, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (null === $dryRun) {
            return $this->errorResponse('"dryRun" must be a boolean.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->permissionProvider->canViewAtAll();
            try {
                $this->customObjectModel->fetchEntityByAlias($objectAlias);
            } catch (NotFoundException) {
                // a new alias creates the object; an existing one is checked for edit by the importer
                $this->permissionProvider->canCreate();
            }

            $result = $this->importer->import((string) json_encode($definition), !$dryRun, false);
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        } catch (DefinitionAlreadyExistsException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_CONFLICT);
        } catch (DefinitionImportException $e) {
            return new JsonResponse(
                ['errors' => array_map(static fn (string $message): array => ['message' => $message], $e->getErrors())],
                Response::HTTP_BAD_REQUEST
            );
        }

        return new JsonResponse($this->withKey($request, [
            'dryRun'            => $dryRun,
            'alias'             => (string) $result->getCustomObject()->getAlias(),
            'created'           => $result->isCreated(),
            'addedFields'       => array_values($result->getAddedAliases()),
            'typeMismatches'    => $result->getTypeMismatches(),
            'requiredWithItems' => $result->getRequiredWithItems(),
            'createdCategory'   => $result->getCreatedCategory(),
        ], 'custom_objects_apply_definition', ['definition' => $definition], $dryRun));
    }

    public function viewAction(string $objectAlias): JsonResponse
    {
        try {
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
            $this->permissionProvider->canView($customObject);
        } catch (NotFoundException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new JsonResponse($this->definitionWithIds($customObject));
    }

    /**
     * GET /api/customobjects/{objectAlias}/history: every version of the object, newest first, each with its definition (same permission as view).
     */
    public function historyAction(string $objectAlias): JsonResponse
    {
        try {
            // before the lookup: 403 before 404, so a caller without permission cannot probe aliases
            $this->permissionProvider->canViewAtAll();
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
            $this->permissionProvider->canView($customObject);
        } catch (NotFoundException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new JsonResponse([
            'alias'   => $customObject->getAlias(),
            'version' => $customObject->getVersion(),
            'history' => array_map(static fn (array $row): array => [
                'version'    => $row['version'],
                'definition' => json_decode($row['json'], true),
                'date'       => $row['date']?->format(DATE_ATOM),
                'user'       => $row['user'],
            ], $this->versionManager->history($customObject)),
        ]);
    }

    public function deleteAction(Request $request, string $objectAlias): JsonResponse
    {
        try {
            // before the lookup: "alreadyGone" must not tell a caller without permission which aliases exist
            $this->permissionProvider->canViewAtAll();
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        } catch (NotFoundException) {
            return new JsonResponse(['alias' => $objectAlias, 'deleted' => false, 'alreadyGone' => true]);
        }

        try {
            $this->permissionProvider->canDelete($customObject);
            $child = $customObject->getRelationshipObject();
            if ($child instanceof CustomObject) {
                // the database deletes the child (master_object ON DELETE CASCADE) without the segment check below: the caller deletes it first
                return $this->errorResponse(
                    sprintf('Custom Object "%s" has the child object "%s": delete the child first. Nothing was deleted.', $objectAlias, (string) $child->getAlias()),
                    Response::HTTP_CONFLICT
                );
            }
            $this->customObjectModel->checkIfTheCustomObjectIsUsedInSegmentFilters($customObject);
        } catch (ForbiddenException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_FORBIDDEN);
        } catch (InUseException $e) {
            return $this->inUseResponse($objectAlias, $e);
        }

        // explicit ?dryRun=1 only: every checks above ran, nothing is deleted
        if (filter_var($request->query->get('dryRun', false), FILTER_VALIDATE_BOOLEAN)) {
            return new JsonResponse($this->withKey($request, [
                'alias'       => $objectAlias,
                'dryRun'      => true,
                'deleted'     => false,
                'itemCount'   => $this->customItemModel->getRepository()->getItemCount((int) $customObject->getId()),
                'wouldDelete' => true,
            ], 'custom_objects_delete_object', ['alias' => $objectAlias], true));
        }

        $this->customObjectModel->delete($customObject);

        return new JsonResponse(['alias' => $objectAlias, 'deleted' => true, 'alreadyGone' => false]);
    }

    /**
     * The Clone tab JSON plus what a caller needs to point at the rows: the id of the object and of each field, and isPublished.
     *
     * @return mixed[]
     */
    private function definitionWithIds(CustomObject $customObject): array
    {
        $definition = $this->exporter->toArray($customObject);
        $idsByAlias = [];
        foreach ($customObject->getCustomFields() as $field) {
            $idsByAlias[$field->getAlias()] = $field->getId();
        }

        foreach ($definition['customFields'] as $index => $field) {
            $definition['customFields'][$index] = ['id' => $idsByAlias[$field['alias']] ?? null] + $field;
        }

        return ['id' => $customObject->getId(), 'isPublished' => (bool) $customObject->getIsPublished()] + $definition;
    }

    private function inUseResponse(string $objectAlias, InUseException $exception): JsonResponse
    {
        $segments = array_values(array_map(
            static fn (LeadList $segment): array => ['id' => $segment->getId(), 'name' => $segment->getName()],
            $exception->getSegmentList()
        ));
        $names = implode(', ', array_map(static fn (array $segment): string => sprintf('"%s" (%d)', $segment['name'], $segment['id']), $segments));

        return new JsonResponse([
            'errors'   => [['message' => sprintf('Custom Object "%s" is used by the filters of these segments: %s. Nothing was deleted.', $objectAlias, $names)]],
            'segments' => $segments,
        ], Response::HTTP_CONFLICT);
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['message' => $message]]], $status);
    }

    /**
     * A dryRun report of a real REST request gets the "confirmation" block, when the MCP bundle is installed. A call from an MCP tool (no route on
     * the request) gets its key from the MCP server instead.
     *
     * @param array<string, mixed> $report
     * @param array<string, mixed> $args   the arguments of the equivalent MCP tool, without dryRun
     *
     * @return array<string, mixed>
     */
    private function withKey(Request $request, array $report, string $tool, array $args, bool $dryRun): array
    {
        if (!$dryRun || null === $this->confirmations || !$request->attributes->has('_route')) {
            return $report;
        }

        return $this->confirmations->withKey($report, $tool, $args, true);
    }
}
