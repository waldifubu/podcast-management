<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A person of the regular team of a series, with the group and the role that the person has in this show
 * (a podcast:person tag of the feed channel). The same person can have several roles.
 */
#[ORM\Entity]
class SeriesPerson
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'people')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Series $series,

        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Person $person,

        /** A group of the Podcast Taxonomy Project, spelled as in PersonTaxonomy. */
        #[ORM\Column(name: 'person_group', length: 50)]
        public private(set) string $group,

        #[ORM\Column(length: 50)]
        public private(set) string $role,

        /** The place in the list, starting with 0. */
        #[ORM\Column]
        public private(set) int $position,
    ) {
        $this->id = Uuid::v7();
    }
}
