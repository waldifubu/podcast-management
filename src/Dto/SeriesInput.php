<?php

namespace App\Dto;

use App\Enum\Category;
use App\Enum\SeriesType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The JSON payload of the "create series" form.
 */
final class SeriesInput
{
    /**
     * @param list<string>            $keywords
     * @param list<PersonCreditInput> $people
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public readonly string $title = '',

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 4000)]
        public readonly string $description = '',

        #[Assert\Length(max: 255)]
        public readonly ?string $author = null,

        #[Assert\Length(max: 255)]
        public readonly ?string $copyright = null,

        #[Assert\Length(max: 255)]
        public readonly ?string $ownerName = null,

        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public readonly string $ownerEmail = '',

        #[Assert\Url(requireTld: true)]
        #[Assert\Length(max: 255)]
        public readonly ?string $websiteUrl = null,

        #[Assert\Length(max: 100)]
        #[Assert\Regex(pattern: '#^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$#', message: 'Use lowercase letters, digits, "-" and "_", folders separated by single slashes.')]
        public readonly ?string $preferredPath = null,

        #[Assert\NotBlank]
        #[Assert\Locale]
        public readonly string $language = '',

        public readonly SeriesType $type = SeriesType::Episodic,

        public readonly ?Category $category = null,

        public readonly bool $explicit = false,

        public readonly bool $complete = false,

        public readonly bool $locked = true,

        public readonly bool $blocked = false,

        #[Assert\Range(min: 1, max: 10080)]
        public readonly int $ttl = 60,

        /** An iCalendar RRULE, such as "FREQ=WEEKLY;BYDAY=MO", or null. */
        #[Assert\Length(max: 100)]
        #[Assert\Regex('/^FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)(;[A-Z]+=[A-Z0-9+,\-]+)*$/', message: 'Use an RRULE such as FREQ=WEEKLY or FREQ=WEEKLY;BYDAY=MO,WE.')]
        public readonly ?string $frequency = null,

        /** An ISO 8601 date with time zone, such as "2026-12-05T20:30:00+01:00". */
        public readonly ?\DateTimeImmutable $publishedAt = null,

        #[Assert\Count(max: 20)]
        #[Assert\All([new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(max: 50)])]
        public readonly array $keywords = [],

        /** The regular team of the show. */
        #[Assert\Count(max: 50)]
        #[Assert\Valid]
        #[Assert\Unique(fields: ['personId', 'group', 'role'], message: 'This person is listed twice with the same role.')]
        public readonly array $people = [],
    ) {
    }
}
