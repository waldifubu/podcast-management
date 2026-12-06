/** A violation in the RFC 7807 response that Symfony returns for invalid request payloads. */
export interface Violation {
    propertyPath: string;
    title: string;
}

export interface ValidationProblem {
    title?: string;
    detail?: string;
    violations?: Violation[];
}

/** Server-side error messages per form field. */
export type FieldErrorMap<F extends string> = Partial<Record<F, string[]>>;

export type HttpMethod = "POST" | "PUT";
