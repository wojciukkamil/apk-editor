<?php

declare(strict_types=1);

namespace App\Apk\Model;

final readonly class Tariff
{
    /**
     * @param list<ApkVariant> $variants
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $variants,
    ) {
    }

    public function hasVariant(ApkVariant $variant): bool
    {
        return \in_array($variant, $this->variants, true);
    }
}
