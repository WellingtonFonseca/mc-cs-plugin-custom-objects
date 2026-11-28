<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use MauticPlugin\CustomObjectsBundle\DTO\CustomObjectDefinitionImportResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the object page says after an import of a definition, as alerts (Bootstrap types: success, info, warning): the object was created or
 * received fields (success), nothing was added (info), a required field was added to an object that has items, or a kept field has another type in the file (warning).
 */
class CustomObjectDefinitionImportAlerts
{
    public const SESSION_KEY = 'custom_object_import_alerts';

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param bool $preview the check shown BEFORE the person confirms: the same facts, in the future tense, and a new object lists its fields
     *
     * @return array<int, array{type: string, message: string, items: array<int, string|array{name: string, lines: string[]}>}>
     */
    public function fromResult(CustomObjectDefinitionImportResult $result, bool $preview = false): array
    {
        $name   = (string) $result->getCustomObject()->getName();
        $suffix = $preview ? '.preview' : '';
        $alerts = [];

        if ($result->isCreated()) {
            $alerts[] = $this->alert('success', 'custom.object.import.done'.$suffix, ['%name%' => $name], $preview ? $result->getAddedAliases() : []);
        } elseif ([] === $result->getAddedAliases() && [] === $result->getOptionChanges()) {
            $alerts[] = $this->alert('info', 'custom.object.import.nothing'.$suffix, ['%name%' => $name]);
        } elseif ([] !== $result->getAddedAliases()) {
            $alerts[] = $this->alert('success', 'custom.object.import.added'.$suffix, ['%name%' => $name], $result->getAddedAliases());
        }

        // the options of the select and multiselect fields the object has: green added, yellow changed, red removed, by field
        if (!$result->isCreated() && [] !== $result->getOptionDelta()) {
            foreach (['added' => 'success', 'changed' => 'warning', 'removed' => 'danger'] as $kind => $type) {
                $groups = [];
                foreach ($result->getOptionDelta()[$kind] ?? [] as $alias => $lines) {
                    $groups[] = ['name' => (string) $alias, 'lines' => $lines];
                }
                if ([] !== $groups) {
                    $alerts[] = $this->alert($type, 'custom.object.import.option_'.$kind.$suffix, ['%name%' => $name], $groups);
                }
            }
        }

        $alerts = array_merge($alerts, $this->versionAlerts($result, $name, $suffix));

        // the warning of an irreversible rollback comes first, with its title
        if ($result->isForced()) {
            array_unshift($alerts, $this->alert('danger', 'custom.object.import.version_irreversible', [], [], $this->translator->trans('custom.object.import.version_irreversible.title')));
        }

        if (null !== $result->getCreatedCategory()) {
            $alerts[] = $this->alert('info', 'custom.object.import.category'.$suffix, ['%name%' => $result->getCreatedCategory()]);
        }

        if ([] !== $result->getRequiredWithItems()) {
            $alerts[] = $this->alert('warning', 'custom.object.import.required_with_items'.$suffix, ['%name%' => $name], $result->getRequiredWithItems());
        }

        if ([] !== $result->getTypeMismatches()) {
            $alerts[] = $this->alert('warning', 'custom.object.import.mismatch'.$suffix, [], $result->getTypeMismatches());
        }

        return $alerts;
    }

    /**
     * The version of the file against the one of the object here: a new object takes it, an existing one goes to it, an older file forced over
     * a newer object is a rollback (the import only adds fields, so it moves the number and the history, not the fields).
     *
     * @return array<int, array{type: string, message: string, items: array<int, string|array{name: string, lines: string[]}>}>
     */
    private function versionAlerts(CustomObjectDefinitionImportResult $result, string $name, string $suffix): array
    {
        $source = $result->getSourceVersion();
        if (null === $source) {
            return [];
        }

        $previous = $result->getPreviousVersion();
        $items    = [];
        if (null !== $previous) {
            $items[] = $this->translator->trans('custom.object.import.version_current', ['%version%' => (string) $previous]);
        }
        $items[] = $this->translator->trans('custom.object.import.version_clone', ['%version%' => (string) $source]);

        if (!$result->isForced()) {
            return [$this->alert('info', 'custom.object.import.version_title', ['%name%' => $name], $items)];
        }

        // an older version over a newer object: the number does not go back, the import is the next version (and the history says where it comes from)
        $items[] = $this->translator->trans('custom.object.import.version_result', ['%version%' => (string) ((int) $previous + 1)]);

        return [$this->alert('warning', 'custom.object.import.version_title', ['%name%' => $name], $items)];
    }

    /**
     * @param string[] $params
     * @param array<int, string|array{name: string, lines: string[]}> $items shown as a bulleted list under the message (a group: its name and its lines)
     *
     * @return array{type: string, message: string, items: array<int, string|array{name: string, lines: string[]}>, title?: string}
     */
    private function alert(string $type, string $id, array $params, array $items = [], ?string $title = null): array
    {
        return ['type' => $type, 'message' => $this->translator->trans($id, $params), 'items' => $items] + (null === $title ? [] : ['title' => $title]);
    }
}
