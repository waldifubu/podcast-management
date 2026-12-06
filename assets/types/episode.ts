import type { FieldErrorMap } from "./api";
import type { CoverInfo, RadioplayInfo } from "./media";
import type { PersonCredit } from "./person";
import type { PublicationStatus, SeriesType } from "./series";

export type EpisodeType = "full" | "trailer" | "bonus";

/** The values of the episode form, in the order of the form of the old project. */
export interface EpisodeFormValues {
    /** Null when the field is empty. */
    episodeNumber: number | null;
    /** Null when the show has no seasons. */
    seasonNumber: number | null;
    /** The title of the season, or "". */
    seasonName: string;
    explicit: boolean;
    title: string;
    /** Plain text. */
    description: string;
    /** The description with HTML. */
    content: string;
    /** A date such as "2026-12-05", or null when the field is empty. */
    publishedAt: string | null;
    keywords: string[];
    episodeType: EpisodeType;
    author: string;
    /** The people of this episode besides the team of the podcast, such as guests. */
    guests: PersonCredit[];
}

/** The JSON body of POST /api/series/{id}/episodes. */
export interface EpisodePayload extends EpisodeFormValues {
    _token: string;
}

export type EpisodeField = keyof EpisodeFormValues;

export type EpisodeFieldErrors = FieldErrorMap<EpisodeField>;

/** The series that the new episode belongs to. */
export interface EpisodeSeriesSummary {
    title: string;
    type: SeriesType;
    explicit: boolean;
    /** The author of the series, or "". The form uses it as the default author of the episode. */
    author: string;
    episodeCount: number;
    /** The team of the podcast. Its people take part in every episode. */
    people: PersonCredit[];
    /** The route of the detail page of the series. */
    detailPath: string;
}

/** The response of GET /api/episodes/{id}. */
export interface EpisodeResource {
    seriesId: string;
    values: EpisodeFormValues;
    /** The current episode cover, or null. */
    cover: CoverInfo | null;
    /** The current radioplay, or null. */
    radioplay: RadioplayInfo | null;
}

export interface EpisodeSavedResponse {
    id: string;
    guid: string;
}

/** A stored media file. "url" is null while the media storage has no public URL (MEDIA_BASE_URL). */
export interface MediaLink {
    filename: string;
    url: string | null;
    /** Playing time of an audio file, null for images. */
    durationInSeconds?: number | null;
}

/** One row of the episode list on the detail page of a series. */
export interface EpisodeListItem {
    id: string;
    seasonNumber: number | null;
    episodeNumber: number | null;
    title: string;
    episodeType: EpisodeType;
    explicit: boolean;
    status: PublicationStatus;
    /** The audio file (radioplay), or null when it was not uploaded yet. */
    audio: MediaLink | null;
    /** The episode cover, or null when the episode has none. */
    image: MediaLink | null;
    /** ISO 8601, or null. */
    publishedAt: string | null;
    /** ISO 8601. */
    createdAt: string;
}
