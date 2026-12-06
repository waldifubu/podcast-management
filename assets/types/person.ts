import type { FieldErrorMap } from "./api";

/** A person of podcast:person, as GET /api/persons returns it. */
export interface Person {
    id: string;
    name: string;
    /** A group of the Podcast Taxonomy Project, such as "Cast". */
    group: string;
    /** A role of that group, such as "Host". */
    role: string;
    href: string | null;
    img: string | null;
}

/** The values of the person form. href and img are "" when empty. */
export interface PersonFormValues {
    name: string;
    group: string;
    role: string;
    href: string;
    img: string;
}

/** The JSON body of POST /api/persons and PUT /api/persons/{id}. */
export interface PersonPayload extends PersonFormValues {
    _token: string;
}

export type PersonField = keyof PersonFormValues;

export type PersonFieldErrors = FieldErrorMap<PersonField>;

/**
 * A person of a podcast or an episode with the group and the role in that show. The same person can appear
 * several times with different roles. "name" comes from the server and is ignored when saving.
 */
export interface PersonCredit {
    personId: string;
    name?: string;
    /** The picture of the person, or null. Sent by the server only. */
    img?: string | null;
    /** A page about the person, or null. Sent by the server only. */
    href?: string | null;
    group: string;
    role: string;
}

/** A group of the Podcast Taxonomy Project with its roles. */
export interface PersonGroupOption {
    group: string;
    roles: string[];
}
