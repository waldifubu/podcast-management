import type { ComponentType } from "react";

// Props that the Symfony controllers pass to the React pages through data-props.

export interface LoginPageProps {
    csrfToken: string;
    lastUsername: string;
    error: string | null;
    loginUrl: string;
    registerUrl: string;
}

export type RegistrationField = "form" | "email" | "password" | "passwordConfirmation";

export interface RegisterPageProps {
    csrfToken: string;
    email: string;
    errors: Partial<Record<RegistrationField, string[]>>;
    registerUrl: string;
    loginUrl: string;
}

export interface HomePageProps {
    email: string;
    homeUrl: string;
    logoutUrl: string;
    logoutCsrfToken: string;
}

// Maps the data-page value of templates/react_page.html.twig to a page component.
// "any" because each page has its own props type, which the page component checks.
export type PageRegistry = Record<string, ComponentType<any>>;
