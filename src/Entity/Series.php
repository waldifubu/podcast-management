<?php

namespace App\Entity;

use App\Enum\Category;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Repository\SeriesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A podcast series, published as one RSS feed. A series has no owner: every logged-in user can edit it.
 */
#[ORM\Entity(repositoryClass: SeriesRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['slug'], message: 'Another series already uses this slug.')]
class Series
{
    /** The feed URL contains the id, not the slug, so podcast apps keep their subscription when the slug changes. */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /** A readable identifier for page URLs. It can change at any time. */
    #[ORM\Column(length: 190, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 190)]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Use only lowercase letters, digits and single hyphens.')]
    public string $slug;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $title {
        set => trim($value);
    }

    #[ORM\Column(type: Types::TEXT)]
    public string $description = '';

    /** Language of the content as a BCP 47 tag, such as "en" or "de-DE". */
    #[ORM\Column(length: 35)]
    #[Assert\NotBlank]
    #[Assert\Locale]
    public string $language;

    #[ORM\Column(length: 20, enumType: PublicationStatus::class)]
    public private(set) PublicationStatus $status = PublicationStatus::Draft;

    /** Time of the first publication. It stays set when the series goes back to draft. */
    #[ORM\Column(type: DatePointType::NAME, nullable: true)]
    public private(set) ?DatePoint $publishedAt = null;

    #[ORM\Column]
    public bool $explicit = false;

    /** True when no more episodes will follow (itunes:complete). */
    #[ORM\Column]
    public bool $complete = false;

    #[ORM\Column(length: 20, enumType: SeriesType::class)]
    public SeriesType $type = SeriesType::Episodic;

    #[ORM\Column(length: 50, nullable: true, enumType: Category::class)]
    public ?Category $category = null;

    #[ORM\OneToOne(cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Assert\Valid]
    public ?Cover $cover = null;

    /**
     * @var Collection<int, Episode>
     */
    #[ORM\OneToMany(targetEntity: Episode::class, mappedBy: 'series', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['publishedAt' => 'DESC'])]
    public private(set) Collection $episodes;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $updatedAt;

    public function __construct(string $slug, string $title, string $language)
    {
        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->title = $title;
        $this->language = $language;
        $this->episodes = new ArrayCollection();
        $this->createdAt = new DatePoint();
        $this->updatedAt = $this->createdAt;
    }

    /**
     * Called by the Episode constructor, which keeps both sides of the association in sync.
     */
    public function addEpisode(Episode $episode): void
    {
        if ($episode->series !== $this) {
            throw new \InvalidArgumentException('The episode belongs to another series.');
        }
        if (!$this->episodes->contains($episode)) {
            $this->episodes->add($episode);
        }
    }

    public function removeEpisode(Episode $episode): void
    {
        $this->episodes->removeElement($episode);
    }

    public function publish(): void
    {
        $this->status = PublicationStatus::Published;
        $this->publishedAt ??= new DatePoint();
    }

    public function unpublish(): void
    {
        $this->status = PublicationStatus::Draft;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new DatePoint();
    }
}
