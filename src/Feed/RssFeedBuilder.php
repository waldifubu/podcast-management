<?php

namespace App\Feed;

use App\Entity\Cover;
use App\Entity\Episode;
use App\Entity\Series;
use App\Enum\EpisodeType;
use App\Enum\PublicationStatus;
use App\Enum\SeriesType;
use App\Service\MediaUrlResolver;
use Symfony\Component\Clock\DatePoint;

/**
 * Builds the RSS 2.0 podcast feed of a series with DOMDocument, so every text is escaped by the XML library.
 * The structure follows krone3.rss in the project root: channel data, then one item per episode.
 *
 * Only episodes with a radioplay are listed, because an item without an enclosure is useless in a podcast app.
 */
final readonly class RssFeedBuilder
{
    private const string NS_ITUNES = 'http://www.itunes.com/dtds/podcast-1.0.dtd';
    private const string NS_PODCAST = 'https://podcastindex.org/namespace/1.0';
    private const string NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const string NS_ATOM = 'http://www.w3.org/2005/Atom';
    private const string NS_GOOGLEPLAY = 'http://www.google.com/schemas/play-podcasts/1.0';

    public function __construct(
        private MediaUrlResolver $mediaUrls,
    ) {
    }

    /**
     * @param string $feedUrl     the absolute URL of the feed (atom:link rel="self")
     * @param string $siteUrl     the absolute URL of the page of the series, the channel link when the series has no website
     * @param string $baseUrl     scheme and host, put before relative media URLs such as /api/file/{uuid}
     * @param bool   $onlyPublished the public feed lists published episodes only. The download for editors lists drafts too.
     */
    public function build(Series $series, string $feedUrl, string $siteUrl, string $baseUrl, bool $onlyPublished = false): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $rss = $document->createElement('rss');
        $rss->setAttribute('version', '2.0');
        foreach (['itunes' => self::NS_ITUNES, 'podcast' => self::NS_PODCAST, 'content' => self::NS_CONTENT, 'atom' => self::NS_ATOM, 'googleplay' => self::NS_GOOGLEPLAY] as $prefix => $uri) {
            $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:'.$prefix, $uri);
        }
        $document->appendChild($rss);
        $channel = $this->add($document, $rss, 'channel');

        $episodes = array_values(array_filter(
            $series->episodesByNumber(),
            static fn (Episode $episode): bool => null !== $episode->radioplay && (!$onlyPublished || PublicationStatus::Published === $episode->status),
        ));

        $link = $this->add($document, $channel, 'atom:link', namespace: self::NS_ATOM);
        $link->setAttribute('href', $feedUrl);
        $link->setAttribute('rel', 'self');
        $link->setAttribute('type', 'application/rss+xml');
        $siteUrl = $series->websiteUrl ?? $siteUrl;
        $this->add($document, $channel, 'link', $siteUrl);
        $this->add($document, $channel, 'title', $series->title);

        $coverUrl = $this->coverUrl($series->cover, $baseUrl);
        if (null !== $coverUrl) {
            $image = $this->add($document, $channel, 'image');
            $this->add($document, $image, 'url', $coverUrl);
            $this->add($document, $image, 'title', $series->title);
            $this->add($document, $image, 'link', $siteUrl);
        }

        $this->add($document, $channel, 'description', $series->description);
        $this->add($document, $channel, 'itunes:summary', $series->description, self::NS_ITUNES);
        $this->add($document, $channel, 'language', $series->language);
        if (null !== $series->copyright) {
            $this->add($document, $channel, 'copyright', $series->copyright);
        }
        $this->add($document, $channel, 'lastBuildDate', $this->date($this->lastChange($series, $episodes)));
        if (null !== $series->publishedAt) {
            $this->add($document, $channel, 'pubDate', $this->date($series->publishedAt));
        }
        $this->add($document, $channel, 'generator', 'Podcast Management');
        $this->add($document, $channel, 'ttl', (string) $series->ttl);

        if (null !== $series->author) {
            $this->add($document, $channel, 'itunes:author', $series->author, self::NS_ITUNES);
        }
        $owner = $this->add($document, $channel, 'itunes:owner', namespace: self::NS_ITUNES);
        if (null !== $series->ownerName) {
            $this->add($document, $owner, 'itunes:name', $series->ownerName, self::NS_ITUNES);
        }
        $this->add($document, $owner, 'itunes:email', $series->ownerEmail, self::NS_ITUNES);
        $this->add($document, $channel, 'itunes:explicit', $this->bool($series->explicit), self::NS_ITUNES);
        if ([] !== $series->keywords) {
            $this->add($document, $channel, 'itunes:keywords', implode(', ', $series->keywords), self::NS_ITUNES);
        }
        if (null !== $coverUrl) {
            $this->add($document, $channel, 'itunes:image', namespace: self::NS_ITUNES)->setAttribute('href', $coverUrl);
        }
        $this->add($document, $channel, 'itunes:type', $series->type === SeriesType::Serial ? 'serial' : 'episodic', self::NS_ITUNES);
        if ($series->blocked) {
            $this->add($document, $channel, 'itunes:block', 'Yes', self::NS_ITUNES);
        }
        if ($series->complete) {
            $this->add($document, $channel, 'itunes:complete', 'Yes', self::NS_ITUNES);
        }
        if (null !== $series->category) {
            $parent = $series->category->parent();
            $top = $this->add($document, $channel, 'itunes:category', namespace: self::NS_ITUNES);
            $top->setAttribute('text', ($parent ?? $series->category)->value);
            if (null !== $parent) {
                $this->add($document, $top, 'itunes:category', namespace: self::NS_ITUNES)->setAttribute('text', $series->category->value);
            }
        }
        $this->add($document, $channel, 'podcast:locked', $series->locked ? 'yes' : 'no', self::NS_PODCAST);
        // The Podcasting 2.0 guid should be a UUID v5 of the public feed URL. The id of the series is stable until that URL exists.
        $this->add($document, $channel, 'podcast:guid', $series->id->toRfc4122(), self::NS_PODCAST);
        if (null !== $series->frequency) {
            $frequency = $this->add($document, $channel, 'podcast:updateFrequency', ucfirst(strtolower(explode(';', substr($series->frequency, 5))[0])), self::NS_PODCAST);
            $frequency->setAttribute('rrule', $series->frequency);
        }
        $this->addPeople($document, $channel, $series->people);

        foreach ($episodes as $episode) {
            $this->addItem($document, $channel, $episode, $baseUrl);
        }

        return (string) $document->saveXML();
    }

    private function addItem(\DOMDocument $document, \DOMElement $channel, Episode $episode, string $baseUrl): void
    {
        $radioplay = $episode->radioplay;
        \assert(null !== $radioplay);
        $item = $this->add($document, $channel, 'item');

        $this->add($document, $item, 'title', $episode->title);
        $this->add($document, $item, 'itunes:title', $episode->title, self::NS_ITUNES);
        $this->add($document, $item, 'description', $episode->description);
        $this->add($document, $item, 'itunes:summary', $episode->description, self::NS_ITUNES);
        if ('' !== $episode->content) {
            $encoded = $document->createElementNS(self::NS_CONTENT, 'content:encoded');
            // "]]>" would end a CDATA section, so the text is split between "]]" and ">" into two sections.
            $parts = explode(']]>', $this->clean($episode->content));
            foreach ($parts as $index => $part) {
                $encoded->appendChild($document->createCDATASection(($index > 0 ? '>' : '').$part.($index < \count($parts) - 1 ? ']]' : '')));
            }
            $item->appendChild($encoded);
        }
        $guid = $this->add($document, $item, 'guid', $episode->guid->toRfc4122());
        $guid->setAttribute('isPermaLink', 'false');

        $author = $episode->author ?? $episode->series->author;
        if (null !== $author) {
            $this->add($document, $item, 'itunes:author', $author, self::NS_ITUNES);
        }

        $url = $this->mediaUrls->publicUrl($radioplay);
        if (null !== $url) {
            $enclosure = $this->add($document, $item, 'enclosure');
            $enclosure->setAttribute('url', $this->absolute($url, $baseUrl));
            $enclosure->setAttribute('length', (string) $radioplay->file->sizeInBytes);
            $enclosure->setAttribute('type', $radioplay->file->mimeType);
        }

        $coverUrl = $this->coverUrl($episode->cover, $baseUrl);
        if (null !== $coverUrl) {
            $this->add($document, $item, 'itunes:image', namespace: self::NS_ITUNES)->setAttribute('href', $coverUrl);
        }
        if (null !== $episode->publishedAt) {
            $this->add($document, $item, 'pubDate', $this->date($episode->publishedAt));
        }
        if (null !== $radioplay->durationInSeconds) {
            $this->add($document, $item, 'itunes:duration', (string) $radioplay->durationInSeconds, self::NS_ITUNES);
        }
        if ([] !== $episode->keywords) {
            $this->add($document, $item, 'itunes:keywords', implode(', ', $episode->keywords), self::NS_ITUNES);
        }
        $this->add($document, $item, 'itunes:episodeType', match ($episode->episodeType) {
            EpisodeType::Full => 'full',
            EpisodeType::Trailer => 'trailer',
            EpisodeType::Bonus => 'bonus',
        }, self::NS_ITUNES);
        $this->add($document, $item, 'itunes:explicit', $this->bool($episode->explicit), self::NS_ITUNES);
        if (null !== $episode->seasonNumber) {
            $this->add($document, $item, 'itunes:season', (string) $episode->seasonNumber, self::NS_ITUNES);
            $season = $this->add($document, $item, 'podcast:season', (string) $episode->seasonNumber, self::NS_PODCAST);
            if (null !== $episode->seasonName) {
                $season->setAttribute('name', $episode->seasonName);
            }
        }
        if (null !== $episode->episodeNumber) {
            $number = rtrim(rtrim(number_format($episode->episodeNumber, 2, '.', ''), '0'), '.');
            // Apple accepts whole numbers only. Podcasting 2.0 allows decimals such as 30.1 for the parts of an episode.
            if (floor($episode->episodeNumber) === $episode->episodeNumber) {
                $this->add($document, $item, 'itunes:episode', $number, self::NS_ITUNES);
            }
            $this->add($document, $item, 'podcast:episode', $number, self::NS_PODCAST);
        }
        // The people of an item replace the people of the channel (Podcasting 2.0), so an item with guests lists the team of the series again.
        // An item without guests lists nobody: apps then show the people of the channel.
        if (!$episode->guests->isEmpty()) {
            $this->addPeople($document, $item, [...$episode->series->people, ...$episode->guests]);
        }
    }

    /**
     * @param iterable<SeriesPerson|EpisodePerson> $credits
     */
    private function addPeople(\DOMDocument $document, \DOMElement $parent, iterable $credits): void
    {
        foreach ($credits as $credit) {
            $person = $this->add($document, $parent, 'podcast:person', $credit->person->name, self::NS_PODCAST);
            $person->setAttribute('role', strtolower($credit->role));
            $person->setAttribute('group', strtolower($credit->group));
            if (null !== $credit->person->img) {
                $person->setAttribute('img', $credit->person->img);
            }
            if (null !== $credit->person->href) {
                $person->setAttribute('href', $credit->person->href);
            }
        }
    }

    /**
     * Creates an element and appends it. Text goes through createTextNode(), which escapes it.
     */
    private function add(\DOMDocument $document, \DOMNode $parent, string $name, ?string $text = null, ?string $namespace = null): \DOMElement
    {
        $element = null === $namespace ? $document->createElement($name) : $document->createElementNS($namespace, $name);
        if (null !== $text) {
            $element->appendChild($document->createTextNode($this->clean($text)));
        }
        $parent->appendChild($element);

        return $element;
    }

    /**
     * Removes the control characters that XML 1.0 does not allow, such as a form feed from pasted text.
     */
    private function clean(string $text): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
    }

    private function coverUrl(?Cover $cover, string $baseUrl): ?string
    {
        $url = null === $cover ? null : $this->mediaUrls->publicUrl($cover);

        return null === $url ? null : $this->absolute($url, $baseUrl);
    }

    private function absolute(string $url, string $baseUrl): string
    {
        return str_starts_with($url, '/') ? rtrim($baseUrl, '/').$url : $url;
    }

    private function bool(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    private function date(DatePoint $date): string
    {
        return $date->format(\DATE_RFC2822);
    }

    /**
     * @param list<Episode> $episodes
     */
    private function lastChange(Series $series, array $episodes): DatePoint
    {
        $last = $series->updatedAt;
        foreach ($episodes as $episode) {
            $last = max($last, $episode->updatedAt);
        }

        return $last;
    }
}
