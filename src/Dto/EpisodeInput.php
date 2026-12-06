<?php

namespace App\Dto;

use App\Enum\EpisodeType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The JSON payload of the "add episode" form. The fields follow the form of the old project.
 */
final class EpisodeInput
{
    /**
     * @param list<string>            $keywords
     * @param list<PersonCreditInput> $guests   the people of this episode besides the team of the series
     */
    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThan(100000)]
        public readonly ?float $episodeNumber = null,

        #[Assert\Positive]
        #[Assert\LessThan(1000)]
        public readonly ?int $seasonNumber = null,

        #[Assert\Length(max: 255)]
        public readonly ?string $seasonName = null,

        public readonly bool $explicit = false,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public readonly string $title = '',

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 4000)]
        public readonly string $description = '',

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 100000)]
        public readonly string $content = '',

        /** A date such as "2026-12-05" or an ISO 8601 date with time. */
        #[Assert\NotNull(message: 'Please enter the publication date.')]
        public readonly ?\DateTimeImmutable $publishedAt = null,

        #[Assert\Count(max: 20)]
        #[Assert\All([new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(max: 50)])]
        public readonly array $keywords = [],

        public readonly EpisodeType $episodeType = EpisodeType::Full,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public readonly string $author = '',

        #[Assert\Count(max: 50)]
        #[Assert\Valid]
        #[Assert\Unique(fields: ['personId', 'group', 'role'], message: 'This person is listed twice with the same role.')]
        public readonly array $guests = [],
    ) {
    }
}
