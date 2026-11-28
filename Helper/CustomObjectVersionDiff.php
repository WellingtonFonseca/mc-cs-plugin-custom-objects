<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What changed between two definitions of the History tab (the arrays of CustomObjectDefinitionExporter::toArray), as alerts in the shape of
 * the import alerts ({type, message, items}): one alert per KIND of change, green for what was added (a field, an option of a select or
 * multiselect), yellow for what was changed, red for what was removed. Each item is a group (the field, or the object) with one line per
 * change. Fields are compared by their alias, options by their value.
 */
class CustomObjectVersionDiff
{
    private const IGNORED = ['objectVersion', 'customFields'];

    private const TYPES = ['added' => 'success', 'changed' => 'warning', 'removed' => 'danger'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param mixed[] $old
     * @param mixed[] $new
     *
     * @return array<int, array{type: string, message: string, items: array<int, array{name: string, lines: string[]}>}>
     */
    public function diff(array $old, array $new): array
    {
        /** @var array<string, array<string, string[]>> $found kind => group => lines */
        $found = ['added' => [], 'changed' => [], 'removed' => []];

        $objectGroup = $this->translator->trans('custom.object.history.object');
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (!in_array($key, self::IGNORED, true) && ($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $found['changed'][$objectGroup][] = sprintf('%s: %s → %s', $key, $this->show($old[$key] ?? null), $this->show($new[$key] ?? null));
            }
        }

        $oldFields = $this->byAlias($old);
        $newFields = $this->byAlias($new);
        $fieldsGroup = $this->translator->trans('custom.object.history.fields');

        foreach (array_diff_key($newFields, $oldFields) as $alias => $field) {
            $found['added'][$fieldsGroup][] = $this->name($field, (string) $alias);
        }
        foreach (array_diff_key($oldFields, $newFields) as $alias => $field) {
            $found['removed'][$fieldsGroup][] = $this->name($field, (string) $alias);
        }
        foreach (array_intersect_key($newFields, $oldFields) as $alias => $field) {
            $this->fieldChanges($found, $this->name($field, (string) $alias), $oldFields[$alias], $field);
        }

        $alerts = [];
        foreach (self::TYPES as $kind => $type) {
            if ([] === $found[$kind]) {
                continue;
            }
            $items = [];
            foreach ($found[$kind] as $name => $lines) {
                $items[] = ['name' => (string) $name, 'lines' => $lines];
            }
            $alerts[] = ['type' => $type, 'message' => $this->translator->trans('custom.object.history.'.$kind), 'items' => $items];
        }

        return [] === $alerts ? [['type' => 'info', 'message' => $this->translator->trans('custom.object.history.none'), 'items' => []]] : $alerts;
    }

    /**
     * @param array<string, array<string, string[]>> $found
     * @param mixed[]                                $before
     * @param mixed[]                                $after
     */
    private function fieldChanges(array &$found, string $group, array $before, array $after): void
    {
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $was = $before[$key] ?? null;
            $is  = $after[$key] ?? null;
            if ($was === $is) {
                continue;
            }

            if ('options' === $key) {
                $this->optionChanges($found, $group, (array) $was, (array) $is);
            } elseif ('params' === $key) {
                foreach (array_unique(array_merge(array_keys((array) $was), array_keys((array) $is))) as $param) {
                    if ((((array) $was)[$param] ?? null) !== (((array) $is)[$param] ?? null)) {
                        $found['changed'][$group][] = sprintf('params.%s: %s → %s', $param, $this->show(((array) $was)[$param] ?? null), $this->show(((array) $is)[$param] ?? null));
                    }
                }
            } else {
                $found['changed'][$group][] = sprintf('%s: %s → %s', $key, $this->show($was), $this->show($is));
            }
        }
    }

    /**
     * An option added is green, one removed is red, one with another label is yellow (so is a new order of the same options).
     *
     * @param array<string, array<string, string[]>> $found
     * @param mixed[]                                $before
     * @param mixed[]                                $after
     */
    private function optionChanges(array &$found, string $group, array $before, array $after): void
    {
        $old = [];
        foreach ($before as $option) {
            $old[(string) ($option['value'] ?? '')] = $option;
        }
        $new = [];
        foreach ($after as $option) {
            $new[(string) ($option['value'] ?? '')] = $option;
        }

        $option = $this->translator->trans('custom.object.history.option');
        foreach (array_diff_key($new, $old) as $added) {
            $found['added'][$group][] = sprintf('%s "%s"', $option, (string) ($added['label'] ?? ''));
        }
        foreach (array_diff_key($old, $new) as $removed) {
            $found['removed'][$group][] = sprintf('%s "%s"', $option, (string) ($removed['label'] ?? ''));
        }

        $relabeled = false;
        foreach (array_intersect_key($new, $old) as $value => $kept) {
            if (($old[$value]['label'] ?? null) !== ($kept['label'] ?? null)) {
                $relabeled                  = true;
                $found['changed'][$group][] = sprintf('%s: %s → %s', $option, $this->show($old[$value]['label'] ?? null), $this->show($kept['label'] ?? null));
            }
        }

        $keptBefore = array_values(array_intersect(array_keys($old), array_keys($new)));
        $keptAfter  = array_values(array_intersect(array_keys($new), array_keys($old)));
        if (!$relabeled && $keptBefore !== $keptAfter) {
            $found['changed'][$group][] = $this->translator->trans('custom.object.history.options_reordered');
        }
    }

    /**
     * @param mixed[] $definition
     *
     * @return array<string, mixed[]>
     */
    private function byAlias(array $definition): array
    {
        $fields = [];
        foreach ((array) ($definition['customFields'] ?? []) as $field) {
            if (is_array($field) && isset($field['alias'])) {
                $fields[(string) $field['alias']] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param mixed[] $field
     */
    private function name(array $field, string $alias): string
    {
        $label = (string) ($field['label'] ?? $alias);

        return $label === $alias ? $label : $label.' ('.$alias.')';
    }

    /**
     * @param mixed $value
     */
    private function show($value): string
    {
        return is_scalar($value) || null === $value ? (string) json_encode($value, JSON_UNESCAPED_UNICODE) : '…';
    }
}
