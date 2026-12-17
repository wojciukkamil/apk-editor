<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AnswerSequence;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AnswerSequence>
 */
final class AnswerSequenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnswerSequence::class);
    }

    /**
     * @return list<AnswerSequence>
     */
    public function findAllOrdered(): array
    {
        /** @var list<AnswerSequence> */
        return $this->createQueryBuilder('aseq')
            ->addSelect('a', 'q', 'asf', 's')
            ->join('aseq.answer', 'a')
            ->join('a.question', 'q')
            ->join('aseq.answerSequenceFunction', 'asf')
            ->join('asf.survey', 's')
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('q.position', 'ASC')
            ->addOrderBy('a.position', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
