<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What changed between two definitions of the History tab (the arrays of CustomObjectDefinitionExporter::toArray), as alerts in the shape of
 * the import alerts ({type, message, items}, drawn by _import_alert.html.twig). Compared by the alias of the field.
 */
class CustomObjectVersionDiff
{
    private const IGNORED = ['objectVersion', 'customFields'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param mixed[] $old
     * @param mixed[] $new
     *
     * @return array<int, array{type: string, message: string, items: array<int, string|array{name: string, lines: string[]}>}>
     */
    public function diff(array $old, array $new): array
    {
        $alerts = [];

        $object = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (!in_array($key, self::IGNORED, true) && ($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $object[] = sprintf('%s: %s → %s', $key, $this->show($old[$key] ?? null), $this->show($new[$key] ?? null));
            }
        }
        if ([] !== $object) {
            $alerts[] = $this->alert('info', 'object', $object);
        }

        $oldFields = $this->byAlias($old);
        $newFields = $this->byAlias($new);

        $added = array_map(static fn (array $field): string => ($field['label'] ?? $field['alias']).' ('.$field['alias'].')', array_diff_key($newFields, $oldFields));
        if ([] !== $added) {
            $alerts[] = $this->alert('success', 'added', array_values($added));
        }

        $removed = array_map(static fn (array $field): string => ($field['label'] ?? $field['alias']).' ('.$field['alias'].')', array_diff_key($oldFields, $newFields));
        if ([] !== $removed) {
            $alerts[] = $this->alert('danger', 'removed', array_values($removed));
        }

        $changed = [];
        foreach (array_intersect_key($newFields, $oldFields) as $alias => $field) {
            $name  = (string) ($field['label'] ?? $alias);
            $lines = [];
            foreach (array_unique(array_merge(array_keys($oldFields[$alias]), array_keys($field))) as $key) {
                $before = $oldFields[$alias][$key] ?? null;
                $after  = $field[$key] ?? null;
                if ($before === $after) {
                    continue;
                }
                if ('options' === $key) {
                    foreach ($this->optionChanges((array) $before, (array) $after) as $line) {
                        $lines[] = $line;
                    }
                } elseif ('params' === $key) {
                    foreach (array_unique(array_merge(array_keys((array) $before), array_keys((array) $after))) as $param) {
                        if ((((array) $before)[$param] ?? null) !== (((array) $after)[$param] ?? null)) {
                            $lines[] = sprintf('params.%s: %s → %s', $param, $this->show(((array) $before)[$param] ?? null), $this->show(((array) $after)[$param] ?? null));
                        }
                    }
                } else {
                    $lines[] = sprintf('%s: %s → %s', $key, $this->show($before), $this->show($after));
                }
            }
            if ([] !== $lines) {
                $changed[] = ['name' => $name === $alias ? $name : $name.' ('.$alias.')', 'lines' => $lines];
            }
        }
        if ([] !== $changed) {
            $alerts[] = $this->alert('warning', 'changed', $changed);
        }

        return [] === $alerts ? [$this->alert('info', 'none', [])] : $alerts;
    }

    /**
     * @param mixed[] $before
     * @param mixed[] $after
     *
     * @return string[]
     */
    private function optionChanges(array $before, array $after): array
    {
        $old = [];
        foreach ($before as $option) {
            $old[(string) ($option['value'] ?? '')] = $option;
        }
        $new = [];
        foreach ($after as $option) {
            $new[(string) ($option['value'] ?? '')] = $option;
        }

        $lines = [];
        foreach (array_diff_key($new, $old) as $option) {
            $lines[] = $this->translator->trans('custom.object.history.option_added', ['%option%' => '"'.($option['label'] ?? '').'"']);
        }
        foreach (array_diff_key($old, $new) as $option) {
            $lines[] = $this->translator->trans('custom.object.history.option_removed', ['%option%' => '"'.($option['label'] ?? '').'"']);
        }
        foreach (array_intersect_key($new, $old) as $value => $option) {
            if (($old[$value]['label'] ?? null) !== ($option['label'] ?? null)) {
                $lines[] = sprintf('%s: %s → %s', $this->translator->trans('custom.object.history.option'), $this->show($old[$value]['label'] ?? null), $this->show($option['label'] ?? null));
            }
        }
        if ([] === $lines && array_keys($old) !== array_keys($new)) {
            $lines[] = $this->translator->trans('custom.object.history.options_reordered');
        }

        return $lines;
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
     * @param mixed $value
     */
    private function show($value): string
    {
        return is_scalar($value) || null === $value ? (string) json_encode($value, JSON_UNESCAPED_UNICODE) : '…';
    }

    /**
     * @param array<int, string|array{name: string, lines: string[]}> $items
     *
     * @return array{type: string, message: string, items: array<int, string|array{name: string, lines: string[]}>}
     */
    private function alert(string $type, string $id, array $items): array
    {
        return ['type' => $type, 'message' => $this->translator->trans('custom.object.history.'.$id), 'items' => $items];
    }
}
