<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Mcp;

use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectApiController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;

/**
 * Wraps GET /api/customobjects/{objectAlias}/history (Controller/Api/CustomObjectApiController.php::historyAction), so the permission
 * (same as view) and the answer are the REST ones.
 */
class GetCustomObjectHistoryTool extends AbstractCustomObjectsTool
{
    public function __construct(
        private CustomObjectApiController $controller,
        private CustomObjectPermissionProvider $permissionProvider,
    ) {
    }

    public function name(): string
    {
        return 'custom_objects_get_history';
    }

    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return ['readOnlyHint' => true];
    }

    public function description(): string
    {
        return 'Get the version history (History tab) of one Custom Object by alias: the current integer "version" and up to the 50 most recent recorded versions (not every version), newest first, each with its full definition (same JSON as custom_objects_get_definition), date and user. Writes only one thing: when the object has no history yet, it stores the current definition once as a version row (a one-time initial snapshot); it changes no object, field or item. Needs the same permission as viewing the object.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['alias' => ['type' => 'string', 'description' => 'Alias of the Custom Object.']],
            'required'             => ['alias'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'alias'   => ['type' => 'string'],
                'version' => ['type' => 'integer', 'description' => 'Current version of the object.'],
                'history' => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'version'    => ['type' => 'integer'],
                            'definition' => ['type' => 'object'],
                            'date'       => ['type' => ['string', 'null'], 'description' => 'ISO 8601.'],
                            'user'       => ['type' => ['string', 'null']],
                        ],
                    ],
                ],
            ],
            'required' => ['alias', 'version', 'history'],
        ];
    }

    public function call(array $args): array
    {
        if ($message = $this->unknownArguments($args, ['alias'])) {
            return $this->error($message);
        }

        if (!isset($args['alias']) || !is_string($args['alias']) || '' === trim($args['alias'])) {
            return $this->error('"alias" is required.');
        }

        try {
            // before the lookup: a caller without permission must not learn which aliases exist
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->error($e->getMessage());
        }

        return $this->fromApiResponse($this->controller->historyAction(trim($args['alias'])));
    }
}
