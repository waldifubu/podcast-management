import { createContext, useContext } from "react";
import type { AppConfig, UserConfig } from "../types/app";

export const AppConfigContext = createContext<AppConfig | null>(null);

/** Returns the data of the page. Only components inside the app can use it. */
export const useAppConfig = (): AppConfig => {
    const config = useContext(AppConfigContext);
    if (config === null) {
        throw new Error("useAppConfig() needs the AppConfigContext provider of the app.");
    }
    return config;
};

/**
 * Like useAppConfig(), for pages that need a logged-in user. The server redirects anonymous visitors of these
 * pages to the login, so the user is always set there.
 */
export const useUserConfig = (): UserConfig => {
    const config = useAppConfig();
    if (config.user === null || config.csrfTokens === null) {
        throw new Error("This page needs a logged-in user.");
    }
    return config as UserConfig;
};
