<?php

namespace App\Service;

use App\Entity\Cover;
use App\Entity\Episode;
use App\Entity\Series;

/**
 * The data that podcast directories (Apple Podcasts, Spotify) require. A series or an episode can be published
 * only when nothing is missing. Each problem is a message for the editor, keyed by the form field it belongs to.
 *
 * The publication date of an episode is not checked: Episode::publish() sets it to the current time when it is empty.
 */
final class PublicationChecker
{
    private const int MIN_COVER_SIZE = 1400;
    private const int MAX_COVER_SIZE = 3000;

    /**
     * @return array<string, string> the problems by field name; empty when the series can be published
     */
    public function seriesProblems(Series $series): array
    {
        $problems = [];
        if ('' === trim($series->description)) {
            $problems['description'] = 'Enter a description.';
        }
        if (null === $series->category) {
            $problems['category'] = 'Select a category. Apple Podcasts and Spotify do not accept a feed without one.';
        }
        if (null === $series->cover) {
            $problems['cover'] = 'Upload a cover. Apple Podcasts and Spotify need a square image of 1400 to 3000 pixels.';
        }
        if (null !== $series->cover && null !== ($problem = $this->coverSizeProblem($series->cover))) {
            $problems['cover'] = $problem;
        }
        if ('' === trim($series->ownerEmail)) {
            $problems['ownerEmail'] = 'Enter the owner email. Podcast directories send their verification code to it.';
        }

        return $problems;
    }

    /**
     * @return array<string, string> the problems by field name; empty when the episode can be published
     */
    public function episodeProblems(Episode $episode): array
    {
        $problems = [];
        if ('' === trim($episode->description)) {
            $problems['description'] = 'Enter a description. Spotify does not accept an episode without one.';
        }
        if (null === $episode->radioplay) {
            $problems['radioplay'] = 'Upload the radioplay (the audio file) first.';
        }
        if (null !== $episode->cover && null !== ($problem = $this->coverSizeProblem($episode->cover))) {
            $problems['cover'] = $problem;
        }

        return $problems;
    }

    /**
     * Apple Podcasts accepts a square image of 1400 to 3000 pixels. A cover without stored size is not checked.
     */
    private function coverSizeProblem(Cover $cover): ?string
    {
        if (null === $cover->width || null === $cover->height) {
            return null;
        }
        if ($cover->width !== $cover->height) {
            return \sprintf('The cover must be square, but it is %d x %d pixels. Upload a square image of 1400 to 3000 pixels.', $cover->width, $cover->height);
        }
        if ($cover->width < self::MIN_COVER_SIZE || $cover->width > self::MAX_COVER_SIZE) {
            return \sprintf('The cover is %d x %d pixels. Apple Podcasts needs 1400 to 3000 pixels.', $cover->width, $cover->height);
        }

        return null;
    }
}
