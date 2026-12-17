<?php

declare(strict_types=1);

namespace App\Apk;

use App\Apk\Model\ApkVariant;
use App\Apk\Model\Tariff;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class TariffProvider
{
    /** @var array<int, Tariff> */
    private array $tariffs;

    /**
     * @param list<string> $defaultVariants
     * @param array<int|string, array{name: string, variants?: list<string>, extra_variants?: list<string>}> $tariffsConfig
     */
    public function __construct(
        #[Autowire('%apk.default_variants%')]
        array $defaultVariants,
        #[Autowire('%apk.tariffs%')]
        array $tariffsConfig,
    ) {
        $tariffs = [];

        foreach ($tariffsConfig as $id => $config) {
            $tariffId = (int) $id;
            $rawVariants = $config['variants'] ?? [
                ...$defaultVariants,
                ...($config['extra_variants'] ?? []),
            ];

            $variants = [];
            foreach (array_unique($rawVariants) as $variantCode) {
                $variants[] = ApkVariant::from($variantCode);
            }

            $tariffs[$tariffId] = new Tariff(
                id: $tariffId,
                name: $config['name'],
                variants: $variants,
            );
        }

        $this->tariffs = $tariffs;
    }

    /**
     * @return list<Tariff>
     */
    public function all(): array
    {
        return array_values($this->tariffs);
    }

    public function find(int $id): ?Tariff
    {
        return $this->tariffs[$id] ?? null;
    }

    public function get(int $id): Tariff
    {
        return $this->tariffs[$id] ?? throw new \InvalidArgumentException(\sprintf('Unknown tariff ID "%d".', $id));
    }
}
