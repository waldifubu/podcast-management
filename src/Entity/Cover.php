<?php

namespace App\Entity;

use App\Entity\Embeddable\MediaFile;
use App\Repository\CoverRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The cover image of a series or an episode.
 */
#[ORM\Entity(repositoryClass: CoverRepository::class)]
class Cover
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Embedded(columnPrefix: 'file_')]
    #[Assert\Valid]
    public MediaFile $file;

    /** Width in pixels. Null until the image is analyzed. */
    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    public ?int $width = null;

    /** Height in pixels. Null until the image is analyzed. */
    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    public ?int $height = null;

    #[ORM\Column(type: DatePointType::NAME)]
    public private(set) DatePoint $createdAt;

    public function __construct(MediaFile $file, ?int $width = null, ?int $height = null)
    {
        $this->id = Uuid::v7();
        $this->file = $file;
        $this->width = $width;
        $this->height = $height;
        $this->createdAt = new DatePoint();
    }
}
