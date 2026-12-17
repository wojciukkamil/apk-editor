<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Apk;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Apk>
 */
final class ApkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Apk::class);
    }

    /**
     * @return list<Apk>
     */
    public function findAllOrdered(): array
    {
        /** @var list<Apk> */
        return $this->createQueryBuilder('apk')
            ->orderBy('apk.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
