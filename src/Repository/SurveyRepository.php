<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Survey;
use App\Enum\SourceType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Survey>
 */
final class SurveyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Survey::class);
    }

    /**
     * @return list<Survey>
     */
    public function findAllOrdered(): array
    {
        /** @var list<Survey> */
        return $this->createQueryBuilder('s')
            ->orderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Survey>
     */
    public function findByTariffAndSourceType(int $tariffId, SourceType $sourceType): array
    {
        /** @var list<Survey> */
        return $this->createQueryBuilder('s')
            ->andWhere('s.tariffId = :tariffId')
            ->andWhere('s.sourceType = :sourceType')
            ->setParameter('tariffId', $tariffId)
            ->setParameter('sourceType', $sourceType)
            ->orderBy('s.status', 'DESC')
            ->addOrderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns the preferred (active first, then latest) survey per "tariffId:SOURCE_TYPE" key.
     *
     * @return array<string, Survey>
     */
    public function findPrimaryByTariffAndSourceType(): array
    {
        /** @var list<Survey> $surveys */
        $surveys = $this->createQueryBuilder('s')
            ->orderBy('s.status', 'DESC')
            ->addOrderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($surveys as $survey) {
            $key = $survey->getTariffId().':'.$survey->getSourceType()->name;
            $map[$key] ??= $survey;
        }

        return $map;
    }
}
