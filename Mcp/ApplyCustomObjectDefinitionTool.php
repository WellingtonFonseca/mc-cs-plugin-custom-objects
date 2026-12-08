<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Mcp;

use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\DefinitionImportException;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\CustomObjectDefinitionImporter;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;

/**
 * Add-only: a new alias creates the object, an existing one receives the fields it does not have. Nothing is ever changed or deleted.
 */
class ApplyCustomObjectDefinitionTool extends AbstractCustomObjectsTool
{
    public function __construct(
        private CustomObjectDefinitionImporter $importer,
        private CustomObjectModel $customObjectModel,
        private CustomObjectPermissionProvider $permissionProvider,
        private ?FieldDescriptionStore $descriptions = null,
    ) {
    }

    public function name(): string
    {
        return 'custom_objects_apply_definition';
    }

    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function description(): string
    {
        return 'Apply a Custom Object definition (the output of custom_objects_get_definition of another instance). Add-only: creates the object when the alias is new, or adds the fields it lacks; never changes or deletes anything. Each NEW field needs a non-empty "description" (what the field and its values mean, at most 1000 characters, longer is refused; saved with the field in the glossary): a new field without one is listed in missingDescription (dryRun) and a real apply is REFUSED AS A WHOLE (nothing is created or added) unless "descriptions" {fieldAlias: text} covers every one of them. On a field that already exists the only thing written is its description, copied from the definition ONLY when the target has none (descriptionCopied[]); a different existing description is never overwritten (descriptionKept[]). With "dryRun" true (default) nothing is saved and the report says what would happen; pass false to apply.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'definition' => ['type' => 'object', 'description' => 'The definition JSON (Clone tab format).'],
                'descriptions' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Optional {fieldAlias: text}: the description of NEW fields whose definition has none (up to 1000 characters each). Needed for every field listed in missingDescription before a real apply.'],
                'dryRun'     => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false saves directly, without a key.'],
            ],
            'required'             => ['definition'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'dryRun'            => ['type' => 'boolean'],
                'alias'             => ['type' => 'string'],
                'created'           => ['type' => 'boolean', 'description' => 'The object is (dryRun: would be) created.'],
                'addedFields'       => ['type' => 'array', 'items' => ['type' => 'string']],
                'typeMismatches'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Fields that exist with another type; left unchanged.'],
                'requiredWithItems' => ['type' => 'array', 'items' => ['type' => 'string']],
                'createdCategory'   => ['type' => ['string', 'null']],
                'blockedBy'         => ['type' => 'array', 'description' => 'dryRun only: [{code,message}] when new fields lack a description; the apply would be refused, so no confirmation is offered.'],
                'missingDescription' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'New fields without a description (dryRun lists them; a real apply with any of them is refused).'],
                'descriptionCopied' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Existing fields whose empty description is (dryRun: would be) filled from the definition.'],
                'descriptionKept'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Existing fields that already have a different description: kept, never overwritten.'],
            ],
            'required' => ['dryRun', 'alias', 'created', 'addedFields', 'typeMismatches'],
        ];
    }

    public function call(array $args): array
    {
        if ($message = $this->unknownArguments($args, ['definition', 'descriptions', 'dryRun'])) {
            return $this->error($message);
        }

        $definition = $args['definition'] ?? null;
        if (is_string($definition)) {
            $definition = json_decode($definition, true);
        }
        if (!is_array($definition) || !isset($definition['alias']) || !is_string($definition['alias'])) {
            return $this->error('"definition" must be the definition JSON object, with an "alias".');
        }

        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }

        $overrides = $args['descriptions'] ?? [];
        if (!is_array($overrides) || array_filter($overrides, static fn ($text): bool => !is_string($text))) {
            return $this->error('"descriptions" must be an object {fieldAlias: text}.');
        }

        $blockedBy = [];
        try {
            $this->permissionProvider->canViewAtAll();
            $existing = null;
            try {
                $existing = $this->customObjectModel->fetchEntityByAlias($definition['alias']);
            } catch (NotFoundException) {
                // a new alias creates the object; an existing one is checked for edit by the importer
                $this->permissionProvider->canCreate();
            }

            $json = (string) json_encode($definition);
            // the check always runs first: it says which fields are new, so the whole apply can be refused before anything is saved
            $result = $this->importer->import($json, false, false);
            $report = $this->describe($definition, $overrides, $existing, $result->getAddedAliases());
            $tooLong = [];
            foreach ($report['newTexts'] + $report['copyTexts'] as $alias => $text) {
                if (mb_strlen($text) > 1000) {
                    $tooLong[] = (string) $alias;
                }
            }
            if ([] !== $tooLong) {
                return $this->error('Nothing was applied: a field description is at most 1000 characters. Too long for: '.implode(', ', $tooLong).'.');
            }
            if ($dryRun && [] !== $report['missingDescription']) {
                // no confirmation key is offered: a confirmed apply would be refused for the same fields
                $blockedBy = [['code' => 'missing_description', 'message' => 'Every new field needs a description. Missing for: '.implode(', ', $report['missingDescription']).'.']];
            }
            if (!$dryRun) {
                if ([] !== $report['missingDescription']) {
                    return $this->error('Nothing was applied: every new field needs a description. Missing for: '.implode(', ', $report['missingDescription']).'. Pass "descriptions" {fieldAlias: text} for all of them.');
                }
                foreach ($report['newTexts'] as $alias => $text) {
                    $this->descriptions?->stage('custom_object', $definition['alias'], (string) $alias, $text);
                }
                $result = $this->importer->import($json, true, false);
                $objectAlias = (string) $result->getCustomObject()->getAlias();
                foreach (array_keys($report['newTexts']) as $alias) {
                    // normally written by the post-save of the object; this covers a save that fired no event
                    $this->descriptions?->persistStaged('custom_object', $objectAlias, (string) $alias);
                }
                foreach ($report['copyTexts'] as $alias => $text) {
                    $this->descriptions?->upsert('custom_object', $objectAlias, (string) $alias, $text);
                }
            }
        } catch (ForbiddenException $e) {
            return $this->error($e->getMessage());
        } catch (DefinitionImportException $e) {
            return $this->error(implode("\n", $e->getErrors()));
        }

        return $this->ok(($blockedBy ? ['blockedBy' => $blockedBy] : []) + [
            'dryRun'            => $dryRun,
            'alias'             => (string) $result->getCustomObject()->getAlias(),
            'created'           => $result->isCreated(),
            'addedFields'       => array_values($result->getAddedAliases()),
            'typeMismatches'    => $result->getTypeMismatches(),
            'requiredWithItems' => $result->getRequiredWithItems(),
            'createdCategory'   => $result->getCreatedCategory(),
        ] + (null === $this->descriptions ? [] : [
            'missingDescription' => $report['missingDescription'],
            'descriptionCopied'  => array_keys($report['copyTexts']),
            'descriptionKept'    => $report['kept'],
        ]));
    }

    /**
     * What happens to the descriptions: the text of each NEW field (definition first, then "descriptions"), the new ones left without,
     * and, for fields the object already has with the same type, the texts to copy into an empty description and those kept.
     *
     * @param array<string, mixed>  $definition
     * @param array<string, string> $overrides
     * @param string[]              $added      aliases the import adds
     *
     * @return array{newTexts: array<string, string>, missingDescription: string[], copyTexts: array<string, string>, kept: string[]}
     */
    private function describe(array $definition, array $overrides, ?CustomObject $existing, array $added): array
    {
        $report = ['newTexts' => [], 'missingDescription' => [], 'copyTexts' => [], 'kept' => []];
        if (null === $this->descriptions) {
            return $report;
        }

        $current = [];
        foreach ($existing?->getCustomFields() ?? [] as $field) {
            $current[(string) $field->getAlias()] = $field->getType();
        }
        $stored = null === $existing ? [] : $this->descriptions->getMany('custom_object', (string) $existing->getAlias());

        foreach (is_array($definition['customFields'] ?? null) ? $definition['customFields'] : [] as $raw) {
            if (!is_array($raw) || !is_string($raw['alias'] ?? null)) {
                continue;
            }
            $alias = $raw['alias'];
            $text  = trim(is_string($raw['description'] ?? null) ? $raw['description'] : '');
            if (in_array($alias, $added, true)) {
                $text = '' !== $text ? $text : trim($overrides[$alias] ?? '');
                if ('' === $text) {
                    $report['missingDescription'][] = $alias;
                } else {
                    $report['newTexts'][$alias] = $text;
                }
            } elseif ('' !== $text && isset($current[$alias]) && $current[$alias] === ($raw['type'] ?? null)) {
                $have = trim($stored[$alias] ?? '');
                if ('' === $have) {
                    $report['copyTexts'][$alias] = $text;
                } elseif ($have !== $text) {
                    $report['kept'][] = $alias;
                }
            }
        }

        return $report;
    }
}
