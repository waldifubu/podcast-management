import type { ReactNode } from "react";
import type { HttpMethod } from "./api";
import type { CoverInfo } from "./media";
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

export interface CoverUploadCardProps {
    /** POST /api/episodes/{id}/cover or POST /api/series/{id}/cover. */
    uploadUrl: string;
    csrfToken: string;
    /** The current cover, or null. */
    cover: CoverInfo | null;
}
