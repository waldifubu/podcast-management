import type { FieldErrorMap } from "./api";
import type { EpisodeListItem } from "./episode";
import type { CoverInfo } from "./media";
import type { PersonCredit } from "./person";

export type SeriesType = "episodic" | "serial";

export type PublicationStatus = "draft" | "published";

/** One Apple Podcasts category. "parent" is null for a top-level category. */
export interface CategoryOption {
    value: string;
    parent: string | null;
}

/** The values of the series form, as the server sends them for editing and expects them back. */
export interface SeriesFormValues {
    title: string;
    description: string;
    author: string;
    copyright: string;
    ownerName: string;
    ownerEmail: string;
    /** "" for none. */
    websiteUrl: string;
    /** "" for none. */
    preferredPath: string;
    language: string;
    type: SeriesType;
    category: string | null;
    explicit: boolean;
    complete: boolean;
    locked: boolean;
    blocked: boolean;
    /** Minutes, 1 to 10080. */
    ttl: number;
    /** An iCalendar RRULE such as "FREQ=WEEKLY", or "" for none. */
    frequency: string;
    /** ISO 8601 with time zone, or null for no date. */
    publishedAt: string | null;
    keywords: string[];
    /** The regular team of the show, each with the group and the role in this show. */
    people: PersonCredit[];
}

/** The JSON body of POST /api/series and PUT /api/series/{id}. */
export interface SeriesPayload extends SeriesFormValues {
    _token: string;
}

export type SeriesField = keyof SeriesFormValues;

export type SeriesFieldErrors = FieldErrorMap<SeriesField>;

/** The fields of the series form that have a help text. */
export type SeriesHelpField =
    | "title"
    | "description"
    | "author"
    | "owner"
    | "websiteUrl"
    | "preferredPath"
    | "people"
    | "language"
    | "explicit"
    | "complete"
    | "locked"
    | "blocked"
    | "ttl"
    | "frequency"
    | "publishedAt";

/** Explains one part of an RRULE, such as FREQ or BYDAY. */
export interface RruleRuleHelp {
    part: string;
    description: string;
}

/** A clickable example below the frequency field. */
export interface FrequencyExample {
    /** The RRULE, or null for the example that marks the show as complete. */
    rule: string | null;
    description: string;
}

/** One row of the series list on the home page. */
export interface SeriesListItem {
    id: string;
    slug: string;
    title: string;
    status: PublicationStatus;
    language: string;
    category: string | null;
    /** The top-level category when "category" is a subcategory. */
    parentCategory: string | null;
    episodeCount: number;
    /** ISO 8601. */
    createdAt: string;
}

export interface SeriesSavedResponse {
    id: string;
    slug: string;
}

/** The series with all its episodes, as GET /api/series/{id}/details returns it. */
export interface SeriesDetails {
    id: string;
    /** The cover of the podcast, or null. */
    cover: CoverInfo | null;
    slug: string;
    title: string;
    description: string;
    status: PublicationStatus;
    language: string;
    type: SeriesType;
    category: string | null;
    parentCategory: string | null;
    author: string | null;
    ownerName: string | null;
    ownerEmail: string;
    websiteUrl: string | null;
    /** The default upload folder of the series and its episodes, or null. */
    preferredPath: string | null;
    copyright: string | null;
    explicit: boolean;
    complete: boolean;
    locked: boolean;
    blocked: boolean;
    ttl: number;
    frequency: string | null;
    keywords: string[];
    /** The regular team of the show. */
    people: PersonCredit[];
    publishedAt: string | null;
    createdAt: string;
    updatedAt: string;
    /** Newest first. */
    episodes: EpisodeListItem[];
}
