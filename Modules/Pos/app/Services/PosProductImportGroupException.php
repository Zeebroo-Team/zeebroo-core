<?php

namespace Modules\Pos\Services;

/**
 * @internal Carries per-row messages of one variant group out of the import
 * transaction (throwing it rolls the whole group back).
 */
final class PosProductImportGroupException extends \RuntimeException
{
    /** @param array<int, string> $byRow CSV row index => message */
    public function __construct(public readonly array $byRow, ?string $message = null)
    {
        parent::__construct((string) $message);
    }
}
