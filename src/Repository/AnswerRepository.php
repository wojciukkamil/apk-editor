<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Answer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Answer>
 */
final class AnswerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Answer::class);
    }

    /**
     * @return list<Answer>
     */
    public function findAllOrdered(): array
    {
        /** @var list<Answer> */
        return $this->createQueryBuilder('a')
            ->addSelect('q', 's', 'nq')
            ->join('a.question', 'q')
            ->join('q.survey', 's')
            ->leftJoin('a.nextQuestion', 'nq')
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('q.position', 'ASC')
            ->addOrderBy('a.position', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
