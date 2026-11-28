<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Exception;

/**
 * An edit of an existing Custom Object or field is refused: every reason is in getErrors(), nothing was saved. A conflict (data would be
 * lost, the type change is not lossless) is told apart from a plain invalid request (unknown key, bad value).
 */
class DefinitionEditException extends \Exception
{
    /**
     * @param string[] $errors
     */
    public function __construct(private array $errors, private bool $conflict = false)
    {
        parent::__construct(implode("\n", $errors));
    }

    /**
     * @return string[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function isConflict(): bool
    {
        return $this->conflict;
    }
}
