<?php

namespace App\Person;

/**
 * The groups and roles of the Podcast Taxonomy Project, for the group and role attributes of podcast:person.
 * Source: https://github.com/Podcastindex-org/podcast-namespace/blob/main/taxonomy.json
 */
final class PersonTaxonomy
{
    public const string DEFAULT_GROUP = 'Cast';
    public const string DEFAULT_ROLE = 'Host';

    /** @var array<string, list<string>> the roles by group */
    public const array GROUPS = [
        'Creative Direction' => ['Director', 'Assistant Director', 'Executive Producer', 'Senior Producer', 'Producer', 'Associate Producer', 'Development Producer', 'Creative Director'],
        'Cast' => ['Host', 'Co-Host', 'Guest Host', 'Guest', 'Voice Actor', 'Narrator', 'Announcer', 'Reporter'],
        'Writing' => ['Author', 'Editorial Director', 'Co-Writer', 'Writer', 'Songwriter', 'Guest Writer', 'Story Editor', 'Managing Editor', 'Script Editor', 'Script Coordinator', 'Researcher', 'Editor', 'Fact Checker', 'Translator', 'Transcriber', 'Logger'],
        'Audio Production' => ['Studio Coordinator', 'Technical Director', 'Technical Manager', 'Audio Engineer', 'Remote Recording Engineer', 'Post Production Engineer'],
        'Audio Post-Production' => ['Audio Editor', 'Sound Designer', 'Foley Artist', 'Composer', 'Theme Music', 'Music Production', 'Music Contributor'],
        'Administration' => ['Production Coordinator', 'Booking Coordinator', 'Production Assistant', 'Content Manager', 'Marketing Manager', 'Sales Representative', 'Sales Manager'],
        'Visuals' => ['Graphic Designer', 'Cover Art Designer'],
        'Community' => ['Social Media Manager'],
        'Misc.' => ['Consultant', 'Intern'],
        'Video Production' => ['Camera Operator', 'Lighting Designer', 'Camera Grip', 'Assistant Camera'],
        'Video Post-Production' => ['Editor', 'Assistant Editor'],
    ];

    /**
     * @return list<string>
     */
    public static function groups(): array
    {
        return array_keys(self::GROUPS);
    }

    /**
     * Returns the group name as the taxonomy writes it, or null for an unknown group. The comparison ignores the case.
     */
    public static function group(string $group): ?string
    {
        foreach (array_keys(self::GROUPS) as $name) {
            if (0 === strcasecmp($name, $group)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Returns the role name as the taxonomy writes it, or null when the group has no such role.
     */
    public static function role(string $group, string $role): ?string
    {
        foreach (self::GROUPS[self::group($group) ?? ''] ?? [] as $name) {
            if (0 === strcasecmp($name, $role)) {
                return $name;
            }
        }

        return null;
    }
}
