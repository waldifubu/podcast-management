import type { PersonCredit, PersonFormValues, PersonGroupOption } from "./person";
import type { ReactNode } from "react";
import type { HttpMethod } from "./api";
import type { CoverInfo, RadioplayInfo } from "./media";
import type { EpisodeFormValues, EpisodeSeriesSummary, EpisodeType, MediaLink } from "./episode";
import type { CategoryOption, PublicationStatus, SeriesFormValues, SeriesType } from "./series";

export interface AuthLayoutProps {
    title: string;
    children: ReactNode;
    footer?: ReactNode;
}

export interface FieldErrorsProps {
    errors?: string[];
}

export interface InfoTooltipProps {
    id: string;
    text: string;
}

export interface YesNoToggleProps {
    name: string;
    value: boolean;
    onChange: (value: boolean) => void;
}

export interface KeywordInputProps {
    id: string;
    keywords: string[];
    onChange: (keywords: string[]) => void;
    isInvalid?: boolean;
}

export interface LoadingCardProps {
    text: string;
}

export interface LoadFailedAlertProps {
    /** "Podcast" or "Episode". */
    subject: string;
    notFound: boolean;
    /** The route of the back button. */
    backTo: string;
    backLabel: string;
}

export interface SeriesFormProps {
    mode: "create" | "edit";
    submitUrl: string;
    submitMethod: HttpMethod;
    csrfToken: string;
    categories: CategoryOption[];
    types: SeriesType[];
    /** The route of the Cancel button. */
    cancelTo: string;
    /** Called after the server saved the series. */
    onSaved: (seriesId: string) => void;
    /** The loaded values in edit mode, null for the defaults of a new series. */
    initialValues: SeriesFormValues | null;
}

export interface StatusBadgeProps {
    status: PublicationStatus;
}

export interface EpisodeFormProps {
    mode: "create" | "edit";
    series: EpisodeSeriesSummary;
    submitUrl: string;
    submitMethod: HttpMethod;
    csrfToken: string;
    episodeTypes: EpisodeType[];
    /** Called after the server saved the episode. */
    onSaved: () => void;
    /** The loaded values in edit mode, the defaults in create mode. */
    initialValues: EpisodeFormValues;
}

export interface MediaCellProps {
    /** Describes the file for screen readers, such as "Audio". */
    label: string;
    file: MediaLink | null;
}

export interface LinkButtonProps {
    /** The route to open. */
    to: string;
    /** A Bootstrap button variant, such as "primary" or "outline-secondary". */
    variant?: string;
    size?: "sm" | "lg";
    className?: string;
    children: ReactNode;
}

/** What differs between the uploads of a cover and of a radioplay. */
export interface MediaUploadRules {
    /** "Cover" or "Radioplay": used in messages and on the button. */
    subject: string;
    /** The label of the file field when there is no file yet. */
    fileLabel: string;
    hint: string;
    /** The accept attribute of the file field. */
    accept: string;
    pathPlaceholder: string;
    /** Returns the error message for a file that the server would reject, or null. */
    checkFile: (file: File) => string | null;
}

export interface MediaUploadFormProps<T> {
    uploadUrl: string;
    csrfToken: string;
    rules: MediaUploadRules;
    /** The preferred path of the series. The path field starts with it. */
    defaultPath?: string | null;
    /** True when the episode already has a file: the file field then says "Replace with". */
    hasCurrent: boolean;
    onUploaded: (uploaded: T) => void;
}

export interface RadioplayUploadCardProps {
    /** POST /api/episodes/{id}/radioplay. */
    uploadUrl: string;
    csrfToken: string;
    /** The current radioplay, or null. */
    radioplay: RadioplayInfo | null;
    /** The preferred path of the series. The path field starts with it. */
    defaultPath?: string | null;
}

export interface CoverUploadCardProps {
    /** Who the cover belongs to, for the texts: "episode" (default) or "podcast". */
    subject?: "episode" | "podcast";
    /** Shows the card as an accordion that starts closed. Default: always open. */
    collapsible?: boolean;
    /** POST /api/episodes/{id}/cover or POST /api/series/{id}/cover. */
    uploadUrl: string;
    csrfToken: string;
    /** The current cover, or null. */
    cover: CoverInfo | null;
    /** The preferred path of the series. The path field starts with it. */
    defaultPath?: string | null;
}

export interface PersonAvatarProps {
    /** The URL of the picture, or null for the placeholder. */
    img: string | null | undefined;
    /** Width and height in pixels. */
    size?: number;
}

export interface PersonCreditsEditorProps {
    id: string;
    credits: PersonCredit[];
    onChange: (credits: PersonCredit[]) => void;
    /** People that are shown but cannot be changed here, such as the team of the podcast in the episode form. */
    inherited?: PersonCredit[];
    inheritedLabel?: string;
    addLabel: string;
    /** Shown when "credits" is empty. */
    emptyText: string;
    /** The server-side errors of the field. */
    errors?: string[];
}

export interface PersonFormProps {
    mode: "create" | "edit";
    submitUrl: string;
    submitMethod: "POST" | "PUT";
    csrfToken: string;
    groups: PersonGroupOption[];
    cancelTo: string;
    onSaved: () => void;
    initialValues: PersonFormValues;
}
