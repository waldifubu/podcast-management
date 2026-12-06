import { useEffect, useRef, useState } from "react";
import axios from "axios";
import { http } from "./http";
import type { ResourceState } from "../types/app";

/**
 * Loads JSON from the API when the URL changes. A request for an old URL is cancelled.
 * A changed `reloadKey` loads the same URL again and keeps showing the old data meanwhile.
 */
export const useApiResource = <T>(url: string | null, reloadKey = 0): ResourceState<T> => {
    const [state, setState] = useState<ResourceState<T>>({ status: "loading" });
    const loadedUrl = useRef<string | null>(null);

    useEffect(() => {
        if (url === null) {
            return;
        }
        if (loadedUrl.current !== url) {
            setState({ status: "loading" });
        }
        loadedUrl.current = url;
        const controller = new AbortController();
        http.get<T>(url, { signal: controller.signal })
            .then((response) => setState({ status: "loaded", data: response.data }))
            .catch((error: unknown) => {
                if (!axios.isCancel(error)) {
                    setState({ status: "failed", notFound: axios.isAxiosError(error) && error.response?.status === 404 });
                }
            });
        return () => controller.abort();
    }, [url, reloadKey]);

    return state;
};
