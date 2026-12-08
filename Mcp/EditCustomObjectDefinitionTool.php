<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Mcp;

use MauticPlugin\CustomObjectsBundle\Controller\Api\CustomObjectEditApiController;
use Symfony\Component\HttpFoundation\Request;

/**
 * Wraps PATCH /api/customobjects/{objectAlias} and PATCH /api/customobjects/{objectAlias}/fields/{fieldAlias}
 * (Controller/Api/CustomObjectEditApiController.php), so the permission, the edit rules (CustomObjectDefinitionEditor) and the data-loss
 * refusals are the REST ones.
 */
class EditCustomObjectDefinitionTool extends AbstractCustomObjectsTool
{
    public function __construct(private CustomObjectEditApiController $controller)
    {
    }

    public function name(): string
    {
        return 'custom_objects_edit_definition';
    }

    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    public function description(): string
    {
        return 'WRITES. Edit an EXISTING Custom Object definition (never adds objects or fields: use custom_objects_apply_definition for that; the alias never changes). Without "field" it edits the OBJECT: "changes" may hold nameSingular, namePlural, description. With "field" (the field alias) it edits that FIELD: "changes" may hold label, required, defaultValue, options (the FULL new list of {label, value, order}; select, multiselect, radio_group, checkbox_group only) and type (only a change that loses no data; otherwise refused with the reason). Removing an option or changing a type that items already use is refused unless "confirmDataLoss" is true, which clears those values. With "dryRun" true (default) NOTHING is saved: it answers "changes" (from/to per property) and "affectedItems" (items whose data would be lost); pass dryRun false to save. The glossary description of a field is NOT edited here (use fields_set_description). To remove a field use custom_objects_delete_field. Use custom_objects_get_definition first to see the current definition.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'alias'           => ['type' => 'string', 'description' => 'Alias of the Custom Object.'],
                'field'           => ['type' => 'string', 'description' => 'Alias of a field of that object. Omit to edit the object itself.'],
                'changes'         => ['type' => 'object', 'description' => 'Object: nameSingular, namePlural, description. Field: label, required, defaultValue, options, type.'],
                'dryRun'          => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false saves directly, without a key.'],
                'confirmDataLoss' => ['type' => 'boolean', 'default' => false, 'description' => 'Field edits only: true allows an edit that clears values items already have (see affectedItems in the dry run).'],
            ],
            'required'             => ['alias', 'changes'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'alias'         => ['type' => 'string'],
                'field'         => ['type' => 'string', 'description' => 'Field edits only.'],
                'dryRun'        => ['type' => 'boolean'],
                'changed'       => ['type' => 'boolean', 'description' => 'true when something was saved.'],
                'changes'       => ['type' => 'object', 'description' => 'Per property: {from, to}.'],
                'affectedItems' => ['type' => 'integer', 'description' => 'Items whose data the edit would clear.'],
            ],
            'required' => ['alias', 'dryRun', 'changed', 'changes', 'affectedItems'],
        ];
    }

    public function call(array $args): array
    {
        if ($message = $this->unknownArguments($args, ['alias', 'field', 'changes', 'dryRun', 'confirmDataLoss'])) {
            return $this->error($message);
        }

        if (!isset($args['alias']) || !is_string($args['alias']) || '' === $args['alias']) {
            return $this->error('"alias" is required.');
        }
        if (isset($args['field']) && (!is_string($args['field']) || '' === $args['field'])) {
            return $this->error('"field" must be a field alias.');
        }
        if (!isset($args['changes']) || !is_array($args['changes']) || [] === $args['changes']) {
            return $this->error('"changes" is required and must be an object with at least one property.');
        }
        foreach (['dryRun' => true, 'confirmDataLoss' => false] as $flag => $default) {
            if (!is_bool($args[$flag] ?? $default)) {
                return $this->error(sprintf('"%s" must be a boolean.', $flag));
            }
        }

        foreach (['dryRun', 'confirmDataLoss'] as $flag) {
            if (array_key_exists($flag, $args['changes'])) {
                return $this->error(sprintf('"%s" is not a property to change: pass it at the top level, next to "changes".', $flag));
            }
        }

        $body = $args['changes'] + [
            'dryRun'          => $args['dryRun'] ?? true,
            'confirmDataLoss' => $args['confirmDataLoss'] ?? false,
        ];
        $request = new Request([], [], [], [], [], [], json_encode($body));

        $response = isset($args['field'])
            ? $this->controller->editFieldAction($request, $args['alias'], $args['field'])
            : $this->controller->editObjectAction($request, $args['alias']);

        $result = $this->fromApiResponse($response);
        if (!$result['isError'] && [] === ($result['structuredContent']['changes'] ?? null)) {
            // outputSchema says "changes" is an object: a no-op edit must give {} and not [].
            $content            = $result['structuredContent'];
            $content['changes'] = new \stdClass();

            return [
                'isError'           => false,
                'structuredContent' => $content,
                'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            ];
        }

        return $result;
    }
}
