<?php

namespace App\Dto;

use App\Person\PersonTaxonomy;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One person of a series or an episode with the group and the role in that show or episode.
 */
final class PersonCreditInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $personId = '',

        public readonly string $group = PersonTaxonomy::DEFAULT_GROUP,

        public readonly string $role = PersonTaxonomy::DEFAULT_ROLE,
    ) {
    }

    #[Assert\Callback]
    public function validateTaxonomy(ExecutionContextInterface $context): void
    {
        if (null === PersonTaxonomy::group($this->group)) {
            $context->buildViolation('Choose a group of the Podcast Taxonomy Project.')->atPath('group')->addViolation();

            return;
        }
        if (null === PersonTaxonomy::role($this->group, $this->role)) {
            $context->buildViolation('This role does not belong to the group.')->atPath('role')->addViolation();
        }
    }
}
