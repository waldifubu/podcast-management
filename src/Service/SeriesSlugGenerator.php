<?php

namespace App\Service;

use App\Repository\SeriesRepository;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Builds a unique slug from a series title, such as "night-stories" or "night-stories-2".
 */
final readonly class SeriesSlugGenerator
{
    private const int MAX_LENGTH = 180;

    public function __construct(
        private SluggerInterface $slugger,
        private SeriesRepository $seriesRepository,
    ) {
    }

    public function generate(string $title): string
    {
        $base = substr($this->slugger->slug($title)->lower()->toString(), 0, self::MAX_LENGTH);
        $base = trim($base, '-');
        if ('' === $base) {
            $base = 'series';
        }

        $slug = $base;
        for ($suffix = 2; null !== $this->seriesRepository->findOneBy(['slug' => $slug]); ++$suffix) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
