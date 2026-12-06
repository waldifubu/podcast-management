import type { PersonGroupOption } from "./person";
import type { EpisodeType } from "./episode";
import type { CategoryOption, SeriesType } from "./series";

/** The logged-in user and the logout form, for the navigation bar. */
export interface CurrentUser {
    email: string;
    logoutUrl: string;
    logoutCsrfToken: string;
}

export interface CsrfTokens {
    series: string;
    episode: string;
    media: string;
    person: string;
}

export type RegistrationField = "form" | "email" | "password" | "passwordConfirmation";

/**
 * What the login and registration forms need from the server: their CSRF tokens, and the result of the last post,
 * which shows the error and the entered values again.
 */
export interface AuthConfig {
    loginCsrfToken: string;
    registerCsrfToken: string;
    lastUsername: string;
    loginError: string | null;
    registerEmail: string;
    registerErrors: Partial<Record<RegistrationField, string[]>>;
}

/**
 * The data that the server puts into the page (data-props of templates/spa.html.twig). It does not change while
 * the app runs. "user" and "csrfTokens" are null for anonymous visitors, who can see only the login and registration.
 */
export interface AppConfig {
    user: CurrentUser | null;
    csrfTokens: CsrfTokens | null;
    auth: AuthConfig;
    categories: CategoryOption[];
    personGroups: PersonGroupOption[];
    seriesTypes: SeriesType[];
    episodeTypes: EpisodeType[];
}

/** The config for pages that need a logged-in user. */
export type UserConfig = AppConfig & { user: CurrentUser; csrfTokens: CsrfTokens };

/** The state of data that a page loads from the API. */
export type ResourceState<T> = { status: "loading" } | { status: "loaded"; data: T } | { status: "failed"; notFound: boolean };
