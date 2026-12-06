import { useEffect, useState } from "react";
import axios from "axios";
import { http } from "./http";
import type { ResourceState } from "../types/app";

/**
 * Loads JSON from the API when the URL changes. A request for an old URL is cancelled.
 */
export const useApiResource = <T>(url: string | null): ResourceState<T> => {
    const [state, setState] = useState<ResourceState<T>>({ status: "loading" });

    useEffect(() => {
        if (url === null) {
            return;
        }
        setState({ status: "loading" });
        const controller = new AbortController();
        http.get<T>(url, { signal: controller.signal })
            .then((response) => setState({ status: "loaded", data: response.data }))
            .catch((error: unknown) => {
                if (!axios.isCancel(error)) {
                    setState({ status: "failed", notFound: axios.isAxiosError(error) && error.response?.status === 404 });
                }
            });
        return () => controller.abort();
    }, [url]);

    return state;
};
