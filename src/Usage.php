<?php

namespace PagedPdf;

/**
 * This month's usage for your key, from GET /v1/usage.
 */
final class Usage
{
    public function __construct(
        /** The month in UTC, such as "2026-12". */
        public readonly string $month,
        public readonly int $used,
        public readonly int $limit,
    ) {
    }

    public function remaining(): int
    {
        return max(0, $this->limit - $this->used);
    }
}
