<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Response;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Response>
 */
final class ResponseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Response::class);
    }

    /**
     * @return list<Response>
     */
    public function findAllOrdered(): array
    {
        /** @var list<Response> */
        return $this->createQueryBuilder('r')
            ->addSelect('apk', 'a', 'q')
            ->join('r.apk', 'apk')
            ->join('r.answer', 'a')
            ->join('a.question', 'q')
            ->orderBy('apk.createdAt', 'DESC')
            ->addOrderBy('q.position', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
