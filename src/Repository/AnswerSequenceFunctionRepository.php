<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AnswerSequenceFunction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AnswerSequenceFunction>
 */
final class AnswerSequenceFunctionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnswerSequenceFunction::class);
    }

    /**
     * @return list<AnswerSequenceFunction>
     */
    public function findAllOrdered(): array
    {
        /** @var list<AnswerSequenceFunction> */
        return $this->createQueryBuilder('asf')
            ->addSelect('s')
            ->join('asf.survey', 's')
            ->orderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
