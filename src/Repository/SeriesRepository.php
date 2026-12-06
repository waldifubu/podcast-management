<?php

namespace App\Repository;

use App\Entity\Series;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Series>
 */
class SeriesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Series::class);
    }

    /**
     * Returns all series, newest first, with the number of episodes of each, in one query.
     *
     * @return list<array{series: Series, episodeCount: int}>
     */
    public function findAllWithEpisodeCount(): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('s AS series', 'COUNT(e.id) AS episodeCount')
            ->leftJoin('s.episodes', 'e')
            ->groupBy('s.id')
            ->orderBy('s.createdAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): array => ['series' => $row['series'], 'episodeCount' => (int) $row['episodeCount']],
            $rows,
        );
    }
}
