<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Mcp;

use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectEditApiController;
use Symfony\Component\HttpFoundation\Request;

/**
 * Wraps DELETE /api/customobjects/{objectAlias}/fields/{fieldAlias} (Controller/Api/CustomObjectEditApiController.php::deleteFieldAction),
 * so the permission and the data-loss rule are the REST ones.
 */
class DeleteCustomFieldTool extends AbstractCustomObjectsTool
{
    public function __construct(private CustomObjectEditApiController $controller)
    {
    }

    public function name(): string
    {
        return 'custom_objects_delete_field';
    }

    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false];
    }

    public function description(): string
    {
        return 'DESTRUCTIVE. Permanently remove ONE field (its definition and the values every item has in it) from an existing Custom Object. Refused when the field is a unique identifier of the object. When items already have a value in the field it is also refused unless "confirmDataLoss" is true. With "dryRun" true (default) NOTHING is deleted: it answers "affectedItems" (items that have a value in the field and would lose it); pass dryRun false to delete. Use custom_objects_get_definition first to see the fields.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'alias'           => ['type' => 'string', 'description' => 'Alias of the Custom Object.'],
                'field'           => ['type' => 'string', 'description' => 'Alias of the field to remove.'],
                'dryRun'          => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false saves directly, without a key.'],
                'confirmDataLoss' => ['type' => 'boolean', 'default' => false, 'description' => 'true allows deleting a field that items already have values in.'],
            ],
            'required'             => ['alias', 'field'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'alias'         => ['type' => 'string'],
                'field'         => ['type' => 'string'],
                'dryRun'        => ['type' => 'boolean'],
                'changed'       => ['type' => 'boolean', 'description' => 'true when the field was deleted.'],
                'changes'       => ['type' => 'object'],
                'affectedItems' => ['type' => 'integer', 'description' => 'Items that have a value in the field.'],
            ],
            'required' => ['alias', 'field', 'dryRun', 'changed', 'affectedItems'],
        ];
    }

    public function call(array $args): array
    {
        if ($message = $this->unknownArguments($args, ['alias', 'field', 'dryRun', 'confirmDataLoss'])) {
            return $this->error($message);
        }

        foreach (['alias', 'field'] as $required) {
            if (!isset($args[$required]) || !is_string($args[$required]) || '' === $args[$required]) {
                return $this->error(sprintf('"%s" is required.', $required));
            }
        }
        foreach (['dryRun' => true, 'confirmDataLoss' => false] as $flag => $default) {
            if (!is_bool($args[$flag] ?? $default)) {
                return $this->error(sprintf('"%s" must be a boolean.', $flag));
            }
        }

        $query = [
            'dryRun'          => ($args['dryRun'] ?? true) ? '1' : '0',
            'confirmDataLoss' => ($args['confirmDataLoss'] ?? false) ? '1' : '0',
        ];

        return $this->fromApiResponse($this->controller->deleteFieldAction(new Request($query), $args['alias'], $args['field']));
    }
}
